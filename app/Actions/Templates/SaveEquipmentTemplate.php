<?php

declare(strict_types=1);

namespace App\Actions\Templates;

use App\Enums\EquipmentType;
use App\Enums\InterfaceMedia;
use App\Enums\InterfacePoe;
use App\Enums\InterfaceType;
use App\Enums\InterfaceVlanMode;
use App\Models\EquipmentTemplate;
use App\Models\EquipmentTemplateInterface;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * Creates or updates a template together with its whole interface list, in
 * one transaction. The editor sends the full list every time: rows without
 * an id are new, existing rows missing from the list are deleted.
 *
 * Rows reference each other (VLAN sub-interface → carrier port) through a
 * client-side `key`, since new rows have no id yet.
 *
 * @phpstan-type Row array{
 *   id?: int|null,
 *   key: string,
 *   name: string,
 *   type: string,
 *   media?: string|null,
 *   connector?: string|null,
 *   speed_mbps?: int|null,
 *   poe?: string|null,
 *   vlan_mode?: string|null,
 *   vlan_default?: int|null,
 *   vlans_allowed?: list<int>|null,
 *   description?: string|null,
 *   backed_by_key?: string|null,
 * }
 */
class SaveEquipmentTemplate
{
    /**
     * @param  array<string, mixed>  $attributes  template columns (name, type, vendor…)
     * @param  list<Row>  $rows
     */
    public function execute(?EquipmentTemplate $template, array $attributes, array $rows): EquipmentTemplate
    {
        $names = array_map(fn (array $r): string => trim($r['name']), $rows);
        if (count($names) !== count(array_unique($names))) {
            throw new InvalidArgumentException('Interface names must be unique within a template.');
        }

        return DB::transaction(function () use ($template, $attributes, $rows): EquipmentTemplate {
            if ($template === null) {
                $template = EquipmentTemplate::create($attributes);
                $isNew = true;
                $revisionBefore = (int) $template->revision;
            } else {
                $revisionBefore = (int) $template->revision;
                $template->update($attributes);
                $isNew = false;
            }
            $before = $isNew ? '' : $this->signature($template);

            $type = $template->type;
            $existing = $isNew ? new Collection : $template->interfaces()->get()->keyBy('id');
            /** @var array<string, EquipmentTemplateInterface> $byKey */
            $byKey = [];

            // Delete removed rows first (one by one, so they reach the audit
            // log): a remaining row may take over the name of a removed one.
            $incomingIds = array_values(array_filter(array_map(fn (array $r) => $r['id'] ?? null, $rows)));
            foreach ($existing as $id => $if) {
                if (! in_array($id, $incomingIds, true)) {
                    $if->delete();
                    $existing->forget($id);
                }
            }

            // Renamed rows get a placeholder name first, otherwise swapping
            // two names (p1 <-> p2) would hit the unique (template, name)
            // index halfway. Bypassing events is fine: the models keep the
            // original name, so the audit still records old -> new.
            foreach ($rows as $row) {
                $if = isset($row['id']) ? $existing->get($row['id']) : null;
                if ($if !== null && $if->name !== trim($row['name'])) {
                    EquipmentTemplateInterface::query()->whereKey($if->getKey())->update(['name' => '__rename_'.$if->getKey()]);
                }
            }

            $data = [];
            foreach ($rows as $position => $row) {
                $data[$position] = $this->normalize($row, $type) + [
                    'equipment_template_id' => $template->getKey(),
                    'index' => $position + 1,
                    'backed_by_template_interface_id' => null,
                ];
            }

            $created = $isNew ? $this->insertTogether($template, $data) : null;
            foreach ($rows as $position => $row) {
                if ($created !== null) {
                    $byKey[$row['key']] = $created[$data[$position]['name']];

                    continue;
                }

                $id = $row['id'] ?? null;
                $if = $id !== null ? $existing->get($id) : null;
                if ($if !== null) {
                    $if->fill($data[$position])->save();
                } else {
                    $if = EquipmentTemplateInterface::create($data[$position]);
                }
                $byKey[$row['key']] = $if;
            }

            // Second pass: references can be resolved once every row has an id.
            foreach ($rows as $row) {
                $if = $byKey[$row['key']];
                $target = $row['backed_by_key'] ?? null;
                $backing = $if->type === InterfaceType::Virtual && $target !== null && isset($byKey[$target])
                    && $byKey[$target]->getKey() !== $if->getKey()
                    ? $byKey[$target]->getKey()
                    : null;
                if ($if->backed_by_template_interface_id !== $backing) {
                    $if->update(['backed_by_template_interface_id' => $backing]);
                }
            }

            // One bump per save: skip it if updating the template's own data
            // already raised the revision.
            if (! $isNew && $this->signature($template) !== $before && (int) $template->revision === $revisionBefore) {
                $template->bumpRevision();
            }

            return $template->refresh();
        });
    }

    /**
     * Inserts the interfaces of a new template with one query. Only possible
     * when nothing is audited (console imports: the bundled catalogue has
     * 50,000 of them), since a bulk insert fires no model events.
     *
     * @param  array<int, array<string, mixed>>  $data
     * @return Collection<string, EquipmentTemplateInterface>|null by name; null if it must be done one by one
     */
    private function insertTogether(EquipmentTemplate $template, array $data): ?Collection
    {
        if (EquipmentTemplateInterface::isAuditingEnabled() && ! EquipmentTemplateInterface::isAuditingDisabled()) {
            return null;
        }

        $now = now();
        EquipmentTemplateInterface::query()->insert(array_map(
            fn (array $row): array => (new EquipmentTemplateInterface)->fill($row)->getAttributes() + ['created_at' => $now, 'updated_at' => $now],
            $data,
        ));

        return $template->interfaces()->get()->keyBy('name');
    }

    /**
     * Applies the same rules as the device interface form: passive ports
     * (patch panels, wall outlets) have no VLAN/PoE/speed, keystone ports
     * are copper or fiber only, and VLAN fields follow the VLAN mode.
     *
     * @param  Row  $row
     * @return array<string, mixed>
     */
    public function normalize(array $row, EquipmentType $equipmentType): array
    {
        $type = InterfaceType::from($row['type']);
        $media = InterfaceMedia::tryFrom((string) ($row['media'] ?? '')) ?? InterfaceMedia::Copper;
        $vlanMode = InterfaceVlanMode::tryFrom((string) ($row['vlan_mode'] ?? '')) ?? InterfaceVlanMode::Access;
        $passthrough = in_array($equipmentType, [EquipmentType::PatchPanel, EquipmentType::WallOutlet], true);

        if ($type === InterfaceType::Keystone && $media !== InterfaceMedia::Fiber) {
            $media = InterfaceMedia::Copper;
        }
        if ($passthrough) {
            $vlanMode = InterfaceVlanMode::None;
        }

        $noVlan = in_array($vlanMode, [InterfaceVlanMode::None, InterfaceVlanMode::Transparent], true);
        $noAllowed = $noVlan || $vlanMode === InterfaceVlanMode::Access;
        $connector = trim((string) ($row['connector'] ?? ''));
        $description = trim((string) ($row['description'] ?? ''));

        return [
            'name' => trim($row['name']),
            'type' => $type,
            'media' => $media,
            'connector' => $connector !== '' ? $connector : null,
            'speed_mbps' => $passthrough ? null : ($row['speed_mbps'] ?? null),
            'poe' => $passthrough ? InterfacePoe::None : (InterfacePoe::tryFrom((string) ($row['poe'] ?? '')) ?? InterfacePoe::None),
            'vlan_mode' => $vlanMode,
            'vlan_default' => $noVlan ? null : ($row['vlan_default'] ?? null),
            'vlans_allowed' => $noAllowed ? null : ($row['vlans_allowed'] ?? null),
            'description' => $description !== '' ? $description : null,
        ];
    }

    /**
     * Content of the interface list, to tell whether a save changed it.
     */
    private function signature(EquipmentTemplate $template): string
    {
        $rows = $template->interfaces()->get()->map(fn (EquipmentTemplateInterface $if): array => [
            $if->name, $if->type->value, $if->index, $if->speed_mbps, $if->media->value, $if->connector,
            $if->vlan_mode?->value, $if->vlan_default, $if->vlans_allowed, $if->poe->value, $if->description,
            $if->backedBy?->name,
        ])->all();

        return md5((string) json_encode($rows));
    }
}
