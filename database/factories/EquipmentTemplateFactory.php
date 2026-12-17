<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Enums\EquipmentType;
use App\Models\EquipmentTemplate;
use App\Models\EquipmentTemplateInterface;
use App\Models\Tenant;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * Global by default (tenant_id NULL); use ->forTenant() for a tenant one.
 *
 * @extends Factory<EquipmentTemplate>
 */
class EquipmentTemplateFactory extends Factory
{
    protected $model = EquipmentTemplate::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'uuid' => (string) Str::uuid(),
            'tenant_id' => null,
            'name' => 'Template '.$this->faker->unique()->bothify('??-####'),
            'type' => EquipmentType::Switch,
            'vendor' => $this->faker->randomElement(['Cisco', 'HPE Aruba', 'MikroTik', 'Ubiquiti']),
            'model' => $this->faker->bothify('Model-####'),
            'description' => null,
            'position_u_height' => 1,
            'mounted' => true,
            'custom_fields' => [],
            'icon_path' => null,
            'revision' => 1,
            'source' => EquipmentTemplate::SOURCE_LOCAL,
        ];
    }

    public function forTenant(Tenant|int $tenant): self
    {
        return $this->state([
            'tenant_id' => $tenant instanceof Tenant ? $tenant->getKey() : $tenant,
        ]);
    }

    public function patchPanel(): self
    {
        return $this->state([
            'type' => EquipmentType::PatchPanel,
            'vendor' => null,
            'model' => null,
        ]);
    }

    /**
     * Adds $count ethernet ports named "<prefix>1".."<prefix>N".
     */
    public function withPorts(int $count, string $prefix = 'Gi0/'): self
    {
        return $this->afterCreating(function (EquipmentTemplate $template) use ($count, $prefix): void {
            for ($i = 1; $i <= $count; $i++) {
                EquipmentTemplateInterface::factory()->create([
                    'equipment_template_id' => $template->getKey(),
                    'name' => $prefix.$i,
                    'index' => $i,
                ]);
            }
        });
    }
}
