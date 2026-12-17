<?php

declare(strict_types=1);

namespace App\Actions\Templates;

use App\Models\EquipmentTemplate;
use App\Models\EquipmentTemplateInterface;
use App\Services\Templates\TemplateIconStore;
use App\Services\Templates\TemplateNaming;
use Illuminate\Support\Facades\DB;

/**
 * Copies a template into a scope: the same one (duplicate), a tenant
 * (customise a global) or the globals (share a tenant one). The copy is a
 * new template in its own right: new uuid, revision 1, its own icon file.
 */
class CopyEquipmentTemplate
{
    public function __construct(
        private readonly TemplateNaming $naming,
        private readonly TemplateIconStore $icons,
    ) {}

    public function execute(EquipmentTemplate $source, ?int $targetTenantId, ?int $createdBy = null, ?string $name = null): EquipmentTemplate
    {
        return DB::transaction(function () use ($source, $targetTenantId, $createdBy, $name): EquipmentTemplate {
            $copy = EquipmentTemplate::create([
                'tenant_id' => $targetTenantId,
                'name' => $this->naming->available($name ?? $source->name, $targetTenantId),
                'type' => $source->type,
                'vendor' => $source->vendor,
                'model' => $source->model,
                'description' => $source->description,
                'position_u_height' => $source->position_u_height,
                'mounted' => $source->mounted,
                'custom_fields' => $source->custom_fields ?? [],
                'icon_path' => $this->icons->copy($source->icon_path),
                'revision' => 1,
                'source' => EquipmentTemplate::SOURCE_LOCAL,
                'created_by' => $createdBy,
            ]);

            $originals = $source->interfaces()->get();
            /** @var array<int, EquipmentTemplateInterface> $copies */
            $copies = [];
            foreach ($originals as $original) {
                $row = $original->replicate(['backed_by_template_interface_id']);
                $row->equipment_template_id = $copy->getKey();
                $row->save();
                $copies[$original->getKey()] = $row;
            }
            foreach ($originals as $original) {
                $backing = $original->backed_by_template_interface_id;
                if ($backing !== null && isset($copies[$backing])) {
                    $copies[$original->getKey()]->update(['backed_by_template_interface_id' => $copies[$backing]->getKey()]);
                }
            }

            return $copy;
        });
    }
}
