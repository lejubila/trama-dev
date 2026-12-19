<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\EquipmentType;
use App\Models\Concerns\TenantAuditable;
use App\Services\Templates\TemplateIconStore;
use App\Support\Tenancy\TenantContext;
use Database\Factories\EquipmentTemplateFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;
use OwenIt\Auditing\Contracts\Auditable as AuditableContract;

/**
 * Reusable model of a device (data + interfaces) used to create equipment.
 *
 * Deliberately NOT BelongsToTenant: its global scope would hide the global
 * templates (tenant_id NULL), exactly like DeviceIcon. Queries must go
 * through visibleTo() so a tenant sees globals + its own templates and never
 * another tenant's.
 *
 * @property int $id
 * @property string $uuid
 * @property int|null $tenant_id
 * @property string $name
 * @property EquipmentType $type
 * @property string|null $vendor
 * @property string|null $model
 * @property string|null $description
 * @property int $position_u_height
 * @property bool $mounted
 * @property array<string, mixed>|null $custom_fields
 * @property string|null $icon_path
 * @property int $revision
 * @property string $source
 * @property int|null $created_by
 */
class EquipmentTemplate extends Model implements AuditableContract
{
    /** @use HasFactory<EquipmentTemplateFactory> */
    use HasFactory, TenantAuditable;

    public const SOURCE_LOCAL = 'local';

    public const SOURCE_IMPORTED = 'imported';

    protected $fillable = [
        'uuid',
        'tenant_id',
        'name',
        'type',
        'vendor',
        'model',
        'description',
        'position_u_height',
        'mounted',
        'custom_fields',
        'icon_path',
        'revision',
        'source',
        'created_by',
    ];

    protected function casts(): array
    {
        return [
            'type' => EquipmentType::class,
            'mounted' => 'boolean',
            'custom_fields' => 'array',
            'position_u_height' => 'integer',
            'revision' => 'integer',
        ];
    }

    protected static function booted(): void
    {
        static::creating(function (EquipmentTemplate $template): void {
            if (blank($template->uuid)) {
                $template->uuid = (string) Str::uuid();
            }
        });

        // Every template owns its icon file (copies duplicate it).
        static::deleted(function (EquipmentTemplate $template): void {
            app(TemplateIconStore::class)->delete($template->icon_path);
        });

        // Any change to the template's own data is a new revision, so an
        // import can tell an updated package from a stale one.
        static::updating(function (EquipmentTemplate $template): void {
            $meaningful = array_diff(array_keys($template->getDirty()), ['revision', 'updated_at']);
            if ($meaningful !== [] && ! $template->isDirty('revision')) {
                $template->revision = (int) $template->getOriginal('revision') + 1;
            }
        });
    }

    /**
     * Global templates plus those of the given tenant (default: the active
     * one). With no tenant, only the globals.
     *
     * @param  Builder<EquipmentTemplate>  $query
     * @return Builder<EquipmentTemplate>
     */
    public function scopeVisibleTo(Builder $query, ?int $tenantId = null): Builder
    {
        $tenantId ??= TenantContext::id();

        return $query->where(function (Builder $q) use ($tenantId): void {
            $q->whereNull('tenant_id');
            if ($tenantId !== null) {
                $q->orWhere('tenant_id', $tenantId);
            }
        });
    }

    /**
     * Every word must appear in the name, the vendor or the model, in any
     * order: "fortinet 60f" finds "Fortinet FortiGate 60F".
     * With $withType a word may also be (part of) the name of the device type.
     *
     * @param  Builder<EquipmentTemplate>  $query
     * @return Builder<EquipmentTemplate>
     */
    public function scopeSearch(Builder $query, string $text, bool $withType = false): Builder
    {
        foreach (preg_split('/\s+/', trim($text), -1, PREG_SPLIT_NO_EMPTY) ?: [] as $word) {
            $needle = '%'.addcslashes($word, '%_\\').'%';
            // Shorter words are found in too many type names to be useful.
            $types = $withType && mb_strlen($word) >= 3
                ? array_filter(EquipmentType::cases(), fn (EquipmentType $type): bool => mb_stripos($type->label(), $word) !== false)
                : [];
            $query->where(function (Builder $q) use ($needle, $types): void {
                $q->where('name', 'ilike', $needle)
                    ->orWhere('vendor', 'ilike', $needle)
                    ->orWhere('model', 'ilike', $needle)
                    ->when($types !== [], fn (Builder $qq) => $qq->orWhereIn('type', $types));
            });
        }

        return $query;
    }

    public function isGlobal(): bool
    {
        return $this->tenant_id === null;
    }

    /**
     * A change to the interfaces is a change to the template, but it doesn't
     * dirty the template row. Whoever edits the interfaces calls this once
     * per save (not per row, or a fresh 48-port template would start at
     * revision 49). A plain query keeps it out of the `updating` hook.
     */
    public function bumpRevision(): void
    {
        static::query()->whereKey($this->getKey())->increment('revision');
        $this->revision = (int) static::query()->whereKey($this->getKey())->value('revision');
    }

    /**
     * @return BelongsTo<Tenant, $this>
     */
    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /**
     * @return HasMany<EquipmentTemplateInterface, $this>
     */
    public function interfaces(): HasMany
    {
        return $this->hasMany(EquipmentTemplateInterface::class)
            ->orderBy('index')
            ->orderBy('id');
    }

    /**
     * Devices created from this template. Unscoped on purpose: a global
     * template is used by many tenants; callers scope as needed.
     *
     * @return HasMany<Equipment, $this>
     */
    public function equipment(): HasMany
    {
        return $this->hasMany(Equipment::class, 'template_id');
    }
}
