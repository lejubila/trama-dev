<?php

declare(strict_types=1);

namespace App\Actions\Templates;

use App\Actions\Interfaces\CreateKeystonePair;
use App\Enums\EquipmentType;
use App\Enums\InterfaceStatus;
use App\Models\Equipment;
use App\Models\EquipmentTemplate;
use App\Models\EquipmentTemplateInterface;
use App\Models\NetworkInterface;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * Creates a device from a template: the device row (form values win over the
 * template), its interfaces and the icon, in one transaction.
 *
 * It's a copy: the device remembers its template in `template_id` but later
 * changes to the template never reach it.
 */
class CreateEquipmentFromTemplate
{
    public function __construct(
        private readonly CreateKeystonePair $keystones,
    ) {}

    /**
     * @param  array<string, mixed>  $payload  equipment columns from the form
     * @param  bool  $copyIcon  false when the form uploads its own icon
     */
    public function execute(EquipmentTemplate $template, array $payload, bool $copyIcon = true): Equipment
    {
        return DB::transaction(function () use ($template, $payload, $copyIcon): Equipment {
            $formFields = is_array($payload['custom_fields'] ?? null) ? $payload['custom_fields'] : [];

            $equipment = Equipment::create([
                ...$payload,
                'template_id' => $template->getKey(),
                'custom_fields' => array_merge($template->custom_fields ?? [], $formFields),
            ]);

            if ($copyIcon && $template->icon_path !== null) {
                $equipment->update(['icon_path' => $this->copyIcon($template->icon_path, (int) $equipment->tenant_id)]);
            }

            $this->createInterfaces($template, $equipment);

            return $equipment;
        });
    }

    private function createInterfaces(EquipmentTemplate $template, Equipment $equipment): void
    {
        $passthrough = in_array($equipment->type, [EquipmentType::PatchPanel, EquipmentType::WallOutlet], true);
        $rows = $template->interfaces()->get();

        /** @var array<int, NetworkInterface> $created template row id => interface */
        $created = [];
        foreach ($rows as $row) {
            if ($row->isKeystone() && $passthrough) {
                [$front] = $this->keystones->execute($equipment, [
                    'name' => $row->name,
                    'index' => $row->index,
                    'media' => $row->media,
                    'connector' => $row->connector,
                    'description' => $row->description,
                ]);
                $created[$row->getKey()] = $front;

                continue;
            }

            $created[$row->getKey()] = NetworkInterface::create($this->attributes($row, $equipment));
        }

        foreach ($rows as $row) {
            $backing = $row->backed_by_template_interface_id;
            if ($backing !== null && isset($created[$backing])) {
                $created[$row->getKey()]->update(['backed_by_interface_id' => $created[$backing]->getKey()]);
            }
        }
    }

    /**
     * @return array<string, mixed>
     */
    private function attributes(EquipmentTemplateInterface $row, Equipment $equipment): array
    {
        return [
            'equipment_id' => $equipment->getKey(),
            'name' => $row->name,
            'type' => $row->type,
            'index' => $row->index,
            'speed_mbps' => $row->speed_mbps,
            'media' => $row->media,
            'connector' => $row->connector,
            'vlan_mode' => $row->vlan_mode,
            'vlan_default' => $row->vlan_default,
            'vlans_allowed' => $row->vlans_allowed,
            'poe' => $row->poe,
            'description' => $row->description,
            'status' => InterfaceStatus::Unknown,
        ];
    }

    /**
     * The device gets its own copy, in the tenant's folder: deleting the
     * template (and its icon) must not leave the device without one.
     */
    private function copyIcon(string $source, int $tenantId): ?string
    {
        $disk = Storage::disk('public');
        if (! $disk->exists($source)) {
            return null;
        }

        $ext = pathinfo($source, PATHINFO_EXTENSION);
        $path = "icons/{$tenantId}/equipment/".Str::random(40).($ext !== '' ? ".{$ext}" : '');
        $disk->copy($source, $path);

        return $path;
    }
}
