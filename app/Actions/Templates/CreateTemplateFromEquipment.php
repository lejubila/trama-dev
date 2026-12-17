<?php

declare(strict_types=1);

namespace App\Actions\Templates;

use App\Enums\InterfaceSide;
use App\Models\Equipment;
use App\Models\EquipmentTemplate;
use App\Models\EquipmentTemplateInterface;
use App\Models\NetworkInterface;
use App\Services\Templates\TemplateIconStore;
use Illuminate\Support\Facades\DB;

/**
 * "Salva come template": turns an existing device into a template.
 *
 * Only what describes the MODEL travels: type, vendor, model, rack height,
 * custom fields, icon and the interfaces with their VLAN settings. What
 * identifies the physical unit (serial, asset tag, firmware, IP, MAC) and
 * where it sits (rack, position) stays behind. A keystone pair becomes one
 * row (the rear half is recreated when the template is used).
 */
class CreateTemplateFromEquipment
{
    public function __construct(
        private readonly TemplateIconStore $icons,
    ) {}

    public function execute(Equipment $equipment, string $name, ?int $targetTenantId, ?int $createdBy = null): EquipmentTemplate
    {
        return DB::transaction(function () use ($equipment, $name, $targetTenantId, $createdBy): EquipmentTemplate {
            $template = EquipmentTemplate::create([
                'tenant_id' => $targetTenantId,
                'name' => $name,
                'type' => $equipment->type,
                'vendor' => $equipment->vendor,
                'model' => $equipment->model,
                'description' => $equipment->description,
                'position_u_height' => max(1, (int) ($equipment->position_u_height ?? 1)),
                'mounted' => (bool) $equipment->mounted,
                'custom_fields' => is_array($equipment->custom_fields) ? $equipment->custom_fields : [],
                'icon_path' => $this->icons->copy($equipment->icon_path),
                'revision' => 1,
                'source' => EquipmentTemplate::SOURCE_LOCAL,
                'created_by' => $createdBy,
            ]);

            $interfaces = $equipment->interfaces()
                ->where(fn ($q) => $q->whereNull('side')->orWhere('side', InterfaceSide::Front->value))
                ->orderBy('index')
                ->orderBy('name')
                ->get();

            /** @var array<int, EquipmentTemplateInterface> $rows device interface id => template row */
            $rows = [];
            $position = 0;
            foreach ($interfaces as $if) {
                $rows[$if->getKey()] = EquipmentTemplateInterface::create([
                    'equipment_template_id' => $template->getKey(),
                    'name' => $if->name,
                    'type' => $if->type,
                    'index' => ++$position,
                    'speed_mbps' => $if->speed_mbps,
                    'media' => $if->media,
                    'connector' => $if->connector,
                    'vlan_mode' => $if->vlan_mode,
                    'vlan_default' => $if->vlan_default,
                    'vlans_allowed' => $if->vlans_allowed,
                    'poe' => $if->poe,
                    'description' => $if->description,
                ]);
            }

            // Backing inside the device survives; backing on another device
            // (a vNIC on the hypervisor's NIC) can't be part of a model.
            /** @var NetworkInterface $if */
            foreach ($interfaces as $if) {
                $backing = $if->backed_by_interface_id;
                if ($backing !== null && isset($rows[$backing])) {
                    $rows[$if->getKey()]->update(['backed_by_template_interface_id' => $rows[$backing]->getKey()]);
                }
            }

            return $template;
        });
    }
}
