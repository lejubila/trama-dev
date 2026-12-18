<?php

declare(strict_types=1);

namespace App\Http\Resources;

use App\Models\EquipmentTemplate;
use App\Models\EquipmentTemplateInterface;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin EquipmentTemplate
 */
class EquipmentTemplateResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'type' => 'equipment_template',
            'attributes' => [
                'name' => $this->name,
                'scope' => $this->isGlobal() ? 'global' : 'tenant',
                'kind' => $this->type->value,
                'vendor' => $this->vendor,
                'model' => $this->model,
                'description' => $this->description,
                'u_height' => $this->position_u_height,
                'mounted' => (bool) $this->mounted,
                'custom_fields' => (object) ($this->custom_fields ?? []),
                'uuid' => $this->uuid,
                'revision' => $this->revision,
                'interfaces_count' => $this->whenCounted('interfaces'),
                'updated_at' => $this->updated_at?->toIso8601String(),
            ],
            'relationships' => [
                'interfaces' => $this->whenLoaded('interfaces', fn () => $this->interfaces->map(fn (EquipmentTemplateInterface $i): array => [
                    'name' => $i->name,
                    'type' => $i->type->value,
                    'index' => $i->index,
                    'media' => $i->media->value,
                    'speed_mbps' => $i->speed_mbps,
                    'connector' => $i->connector,
                    'vlan_mode' => $i->vlan_mode?->value,
                    'vlan_default' => $i->vlan_default,
                    'vlans_allowed' => $i->vlans_allowed,
                    'poe' => $i->poe->value,
                    'description' => $i->description,
                    'backed_by' => $i->backed_by_template_interface_id !== null
                        ? $this->interfaces->firstWhere('id', $i->backed_by_template_interface_id)?->name
                        : null,
                ])->all()),
            ],
            'links' => [
                'self' => route('api.v1.equipment-templates.show', ['equipment_template' => $this->id]),
            ],
        ];
    }
}
