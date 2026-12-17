<?php

declare(strict_types=1);

namespace App\Services\Templates\Package;

use App\Actions\Templates\SaveEquipmentTemplate;
use App\Enums\EquipmentType;
use App\Models\EquipmentTemplate;
use App\Services\Templates\TemplateIconStore;
use App\Services\Templates\TemplateNaming;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Throwable;

/**
 * Compares a package with a target scope (globals, or one tenant) and
 * imports the templates the user chose, in one transaction.
 *
 * A template is matched by uuid within the target scope:
 *  - new        no template with that uuid               → import / skip
 *  - update     package revision is newer                → overwrite / copy / skip
 *  - unchanged  same content already there                → skip
 *  - conflict   name taken by another template, or the
 *               local one is newer or diverged            → copy / overwrite / skip
 */
class TemplatePackageImporter
{
    public const NEW = 'new';

    public const UPDATE = 'update';

    public const UNCHANGED = 'unchanged';

    public const CONFLICT = 'conflict';

    public const IMPORT = 'import';

    public const OVERWRITE = 'overwrite';

    public const COPY = 'copy';

    public const SKIP = 'skip';

    public function __construct(
        private readonly TemplateNaming $naming,
        private readonly TemplateIconStore $icons,
        private readonly TemplatePackageExporter $exporter,
        private readonly SaveEquipmentTemplate $save,
    ) {}

    /**
     * @return list<array{
     *   uuid: string, name: string, type: string, vendor: string|null, model: string|null,
     *   interfaces: int, status: string, reason: string|null,
     *   package_revision: int, local_revision: int|null,
     *   actions: list<string>, default: string
     * }>
     */
    public function preview(TemplatePackage $package, ?int $tenantId): array
    {
        return array_map(fn (array $entry): array => $this->assess($entry, $tenantId), $package->templates);
    }

    /**
     * @param  array<string, string>  $choices  uuid => action; missing = the default
     * @return array{created: int, updated: int, copied: int, skipped: int}
     */
    public function import(TemplatePackage $package, ?int $tenantId, array $choices, ?int $userId): array
    {
        $summary = ['created' => 0, 'updated' => 0, 'copied' => 0, 'skipped' => 0];
        $written = [];

        try {
            DB::transaction(function () use ($package, $tenantId, $choices, $userId, &$summary, &$written): void {
                foreach ($package->templates as $entry) {
                    // Re-assessed here, not trusted from the preview: the
                    // target may have changed in the meantime.
                    $assessment = $this->assess($entry, $tenantId);
                    $action = $choices[$entry['uuid']] ?? $assessment['default'];
                    if (! in_array($action, $assessment['actions'], true)) {
                        $action = self::SKIP;
                    }

                    $icon = $package->icons[$entry['uuid']] ?? null;
                    if ($action === self::IMPORT) {
                        $this->create($entry, $tenantId, $userId, $icon, $written, keepIdentity: true);
                        $summary['created']++;
                    } elseif ($action === self::COPY) {
                        $this->create($entry, $tenantId, $userId, $icon, $written, keepIdentity: false);
                        $summary['copied']++;
                    } elseif ($action === self::OVERWRITE) {
                        $this->overwrite($entry, $tenantId, $icon, $written);
                        $summary['updated']++;
                    } else {
                        $summary['skipped']++;
                    }
                }
            });
        } catch (Throwable $e) {
            foreach ($written as $path) {
                $this->icons->delete($path);
            }

            throw $e;
        }

        return $summary;
    }

    /**
     * @param  array<string, mixed>  $entry
     * @return array{
     *   uuid: string, name: string, type: string, vendor: string|null, model: string|null,
     *   interfaces: int, status: string, reason: string|null,
     *   package_revision: int, local_revision: int|null,
     *   actions: list<string>, default: string
     * }
     */
    private function assess(array $entry, ?int $tenantId): array
    {
        $local = $this->inScope($tenantId)->where('uuid', $entry['uuid'])->first();
        $nameTakenByOther = $this->naming->isTaken($entry['name'], $tenantId, $local?->getKey());

        [$status, $reason, $actions, $default] = match (true) {
            $local === null && $nameTakenByOther => [self::CONFLICT, 'name_taken', [self::COPY, self::SKIP], self::SKIP],
            $local === null => [self::NEW, null, [self::IMPORT, self::SKIP], self::IMPORT],
            $this->sameContent($entry, $local) => [self::UNCHANGED, null, [self::SKIP, self::COPY], self::SKIP],
            $nameTakenByOther => [self::CONFLICT, 'name_taken', [self::COPY, self::SKIP], self::SKIP],
            (int) $entry['revision'] > $local->revision => [self::UPDATE, null, [self::OVERWRITE, self::COPY, self::SKIP], self::OVERWRITE],
            default => [self::CONFLICT, 'local_newer', [self::SKIP, self::OVERWRITE, self::COPY], self::SKIP],
        };

        return [
            'uuid' => $entry['uuid'],
            'name' => $entry['name'],
            'type' => $entry['type'],
            'vendor' => $entry['vendor'],
            'model' => $entry['model'],
            'interfaces' => count($entry['interfaces']),
            'status' => $status,
            'reason' => $reason,
            'package_revision' => (int) $entry['revision'],
            'local_revision' => $local?->revision,
            'actions' => $actions,
            'default' => $default,
        ];
    }

    /**
     * @param  array<string, mixed>  $entry
     * @param  array{ext: string, bytes: string}|null  $icon
     * @param  list<string>  $written
     */
    private function create(array $entry, ?int $tenantId, ?int $userId, ?array $icon, array &$written, bool $keepIdentity): void
    {
        $attributes = $this->attributes($entry) + [
            'tenant_id' => $tenantId,
            'uuid' => $keepIdentity ? $entry['uuid'] : (string) Str::uuid(),
            'revision' => $keepIdentity ? (int) $entry['revision'] : 1,
            'source' => EquipmentTemplate::SOURCE_IMPORTED,
            'created_by' => $userId,
            'icon_path' => $this->storeIcon($icon, $written),
        ];
        if (! $keepIdentity) {
            $attributes['name'] = $this->naming->available($entry['name'], $tenantId);
        }

        $this->save->execute(null, $attributes, $this->rows($entry));
    }

    /**
     * Makes the local template equal to the package entry, revision included.
     *
     * @param  array<string, mixed>  $entry
     * @param  array{ext: string, bytes: string}|null  $icon
     * @param  list<string>  $written
     */
    private function overwrite(array $entry, ?int $tenantId, ?array $icon, array &$written): void
    {
        $local = $this->inScope($tenantId)->where('uuid', $entry['uuid'])->firstOrFail();
        $previousIcon = $local->icon_path;

        $attributes = $this->attributes($entry) + [
            'icon_path' => $this->storeIcon($icon, $written),
            'source' => EquipmentTemplate::SOURCE_IMPORTED,
        ];

        // Existing rows are matched by name so their ids (and audit trail)
        // survive; the rest is created or deleted by the save.
        $ids = $local->interfaces()->pluck('id', 'name');
        $rows = array_map(function (array $row) use ($ids): array {
            $row['id'] = $ids[$row['name']] ?? null;

            return $row;
        }, $this->rows($entry));

        $this->save->execute($local, $attributes, $rows);

        // The package says which revision this is; the save's own bump is
        // replaced without firing events again.
        EquipmentTemplate::query()->whereKey($local->getKey())->update(['revision' => (int) $entry['revision']]);

        if ($previousIcon !== null && $previousIcon !== $attributes['icon_path']) {
            DB::afterCommit(fn () => $this->icons->delete($previousIcon));
        }
    }

    /**
     * @param  array<string, mixed>  $entry
     * @return array<string, mixed>
     */
    private function attributes(array $entry): array
    {
        return [
            'name' => $entry['name'],
            'type' => EquipmentType::from($entry['type']),
            'vendor' => $entry['vendor'],
            'model' => $entry['model'],
            'description' => $entry['description'],
            'position_u_height' => (int) $entry['position_u_height'],
            'mounted' => (bool) $entry['mounted'],
            'custom_fields' => $entry['custom_fields'],
        ];
    }

    /**
     * Package interfaces as SaveEquipmentTemplate rows: the name doubles as
     * the row key, so `backed_by` (a name) resolves directly.
     *
     * @param  array<string, mixed>  $entry
     * @return list<array<string, mixed>>
     */
    private function rows(array $entry): array
    {
        return array_map(fn (array $if): array => [
            'id' => null,
            'key' => $if['name'],
            'name' => $if['name'],
            'type' => $if['type'],
            'media' => $if['media'],
            'connector' => $if['connector'],
            'speed_mbps' => $if['speed_mbps'],
            'poe' => $if['poe'],
            'vlan_mode' => $if['vlan_mode'],
            'vlan_default' => $if['vlan_default'],
            'vlans_allowed' => $if['vlans_allowed'],
            'description' => $if['description'],
            'backed_by_key' => $if['backed_by'],
        ], $entry['interfaces']);
    }

    /**
     * @param  array{ext: string, bytes: string}|null  $icon
     * @param  list<string>  $written
     */
    private function storeIcon(?array $icon, array &$written): ?string
    {
        if ($icon === null) {
            return null;
        }

        $path = TemplateIconStore::DIR.'/'.Str::random(40).'.'.$icon['ext'];
        Storage::disk('public')->put($path, $icon['bytes']);
        $written[] = $path;

        return $path;
    }

    /**
     * @param  array<string, mixed>  $entry
     */
    private function sameContent(array $entry, EquipmentTemplate $local): bool
    {
        // Key order differs between a decoded manifest and describe():
        // compare canonical, key-sorted forms.
        $strip = function (array $data): array {
            unset($data['uuid'], $data['revision'], $data['icon']);
            $data['custom_fields'] = (array) $data['custom_fields'];
            ksort($data['custom_fields']);
            ksort($data);

            return $data;
        };

        $incoming = $strip($entry);
        // Normalise the incoming rows the same way a save would, so a package
        // that differs only in values the app ignores still counts as equal.
        $type = EquipmentType::from($entry['type']);
        $incoming['interfaces'] = array_map(function (array $if) use ($type): array {
            $norm = $this->save->normalize(['key' => $if['name']] + $if, $type);

            return [
                'name' => $norm['name'],
                'type' => $norm['type']->value,
                'speed_mbps' => $norm['speed_mbps'],
                'media' => $norm['media']->value,
                'connector' => $norm['connector'],
                'poe' => $norm['poe']->value,
                'vlan_mode' => $norm['vlan_mode']->value,
                'vlan_default' => $norm['vlan_default'],
                'vlans_allowed' => $norm['vlans_allowed'],
                'description' => $norm['description'],
                'backed_by' => $if['backed_by'],
            ];
        }, $entry['interfaces']);

        return json_encode($incoming) === json_encode($strip($this->exporter->describe($local)));
    }

    /**
     * @return Builder<EquipmentTemplate>
     */
    private function inScope(?int $tenantId)
    {
        return EquipmentTemplate::query()->when(
            $tenantId === null,
            fn ($q) => $q->whereNull('tenant_id'),
            fn ($q) => $q->where('tenant_id', $tenantId),
        );
    }
}
