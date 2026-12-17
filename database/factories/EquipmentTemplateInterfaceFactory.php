<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Enums\InterfaceMedia;
use App\Enums\InterfacePoe;
use App\Enums\InterfaceType;
use App\Enums\InterfaceVlanMode;
use App\Models\EquipmentTemplate;
use App\Models\EquipmentTemplateInterface;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<EquipmentTemplateInterface>
 */
class EquipmentTemplateInterfaceFactory extends Factory
{
    protected $model = EquipmentTemplateInterface::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'equipment_template_id' => EquipmentTemplate::factory(),
            'name' => 'Gi0/'.$this->faker->unique()->numberBetween(1, 9999),
            'type' => InterfaceType::Ethernet,
            'index' => 0,
            'speed_mbps' => 1000,
            'media' => InterfaceMedia::Copper,
            'connector' => 'rj45',
            'vlan_mode' => InterfaceVlanMode::Access,
            'vlan_default' => 1,
            'vlans_allowed' => null,
            'poe' => InterfacePoe::None,
            'description' => null,
        ];
    }

    public function keystone(InterfaceMedia $media = InterfaceMedia::Copper): self
    {
        return $this->state([
            'type' => InterfaceType::Keystone,
            'media' => $media,
            'connector' => $media === InterfaceMedia::Fiber ? 'lc' : 'rj45',
            'speed_mbps' => null,
            'vlan_mode' => InterfaceVlanMode::None,
            'vlan_default' => null,
        ]);
    }

    public function fiber(): self
    {
        return $this->state([
            'type' => InterfaceType::Fiber,
            'media' => InterfaceMedia::Fiber,
            'connector' => 'sfp+',
            'speed_mbps' => 10000,
        ]);
    }
}
