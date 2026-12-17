<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\InterfaceMedia;
use App\Enums\InterfacePoe;
use App\Enums\InterfaceType;
use App\Enums\InterfaceVlanMode;
use App\Models\Concerns\TenantAuditable;
use Database\Factories\EquipmentTemplateInterfaceFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use OwenIt\Auditing\Contracts\Auditable as AuditableContract;

/**
 * One interface of an EquipmentTemplate. A `keystone` row stands for a whole
 * patch-panel port: its front/rear halves are created when the template is
 * instantiated, so the template itself stays one row per port.
 *
 * @property int $id
 * @property int $equipment_template_id
 * @property string $name
 * @property InterfaceType $type
 * @property int $index
 * @property int|null $speed_mbps
 * @property InterfaceMedia $media
 * @property string|null $connector
 * @property InterfaceVlanMode|null $vlan_mode
 * @property int|null $vlan_default
 * @property list<int>|null $vlans_allowed
 * @property InterfacePoe $poe
 * @property string|null $description
 * @property int|null $backed_by_template_interface_id
 */
class EquipmentTemplateInterface extends Model implements AuditableContract
{
    /** @use HasFactory<EquipmentTemplateInterfaceFactory> */
    use HasFactory, TenantAuditable;

    protected $fillable = [
        'equipment_template_id',
        'name',
        'type',
        'index',
        'speed_mbps',
        'media',
        'connector',
        'vlan_mode',
        'vlan_default',
        'vlans_allowed',
        'poe',
        'description',
        'backed_by_template_interface_id',
    ];

    protected function casts(): array
    {
        return [
            'type' => InterfaceType::class,
            'media' => InterfaceMedia::class,
            'vlan_mode' => InterfaceVlanMode::class,
            'poe' => InterfacePoe::class,
            'index' => 'integer',
            'speed_mbps' => 'integer',
            'vlan_default' => 'integer',
            'vlans_allowed' => 'array',
        ];
    }

    public function isKeystone(): bool
    {
        return $this->type === InterfaceType::Keystone;
    }

    /**
     * @return BelongsTo<EquipmentTemplate, $this>
     */
    public function template(): BelongsTo
    {
        return $this->belongsTo(EquipmentTemplate::class, 'equipment_template_id');
    }

    /**
     * @return BelongsTo<EquipmentTemplateInterface, $this>
     */
    public function backedBy(): BelongsTo
    {
        return $this->belongsTo(self::class, 'backed_by_template_interface_id');
    }
}
