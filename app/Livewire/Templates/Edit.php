<?php

declare(strict_types=1);

namespace App\Livewire\Templates;

use App\Actions\Templates\SaveEquipmentTemplate;
use App\Enums\EquipmentType;
use App\Enums\InterfaceMedia;
use App\Enums\InterfacePoe;
use App\Enums\InterfaceType;
use App\Enums\InterfaceVlanMode;
use App\Models\EquipmentTemplate;
use App\Models\EquipmentTemplateInterface;
use App\Models\Tenant;
use App\Services\Templates\TemplateIconStore;
use App\Services\Templates\TemplateNaming;
use App\Support\BulkNames;
use App\Support\InterfaceConnectors;
use App\Support\VlanList;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use InvalidArgumentException;
use Livewire\Attributes\Layout;
use Livewire\Component;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;
use Livewire\WithFileUploads;

/**
 * Create / edit page of a template. The interface list is edited in memory
 * and saved in one go by SaveEquipmentTemplate.
 */
#[Layout('layouts.app')]
class Edit extends Component
{
    use WithFileUploads;

    public const MAX_ROWS = 512;

    public ?int $templateId = null;

    /** Target scope of a NEW template; an existing one keeps its own. */
    public string $scope = Index::SCOPE_GLOBAL;

    public string $name = '';

    public string $type = 'switch';

    public string $vendor = '';

    public string $model = '';

    public string $description = '';

    public int $uHeight = 1;

    public bool $mounted = true;

    /** @var TemporaryUploadedFile|null */
    public $iconUpload = null;

    public ?string $existingIconPath = null;

    public bool $removeIcon = false;

    /**
     * @var list<array<string, mixed>>
     */
    public array $rows = [];

    public string $bulkPattern = '';

    public int $bulkStart = 1;

    public int $bulkQuantity = 24;

    public function mount(?EquipmentTemplate $template = null): void
    {
        if ($template !== null && $template->exists) {
            $this->authorize('update', $template);
            $this->load($template);

            return;
        }

        $this->authorize('create', EquipmentTemplate::class);
        $this->scope = request()->query('scope') === Index::SCOPE_TENANT ? Index::SCOPE_TENANT : Index::SCOPE_GLOBAL;
        abort_if($this->scope === Index::SCOPE_TENANT && $this->currentTenantId() === null, 422, __('templates.no_tenant'));
    }

    private function load(EquipmentTemplate $template): void
    {
        $this->templateId = $template->getKey();
        $this->scope = $template->isGlobal() ? Index::SCOPE_GLOBAL : Index::SCOPE_TENANT;
        $this->name = $template->name;
        $this->type = $template->type->value;
        $this->vendor = (string) ($template->vendor ?? '');
        $this->model = (string) ($template->model ?? '');
        $this->description = (string) ($template->description ?? '');
        $this->uHeight = $template->position_u_height;
        $this->mounted = $template->mounted;
        $this->existingIconPath = $template->icon_path;

        $this->rows = $template->interfaces()->get()
            ->map(fn (EquipmentTemplateInterface $if): array => [
                'id' => $if->getKey(),
                'key' => 'r'.$if->getKey(),
                'name' => $if->name,
                'type' => $if->type->value,
                'media' => $if->media->value,
                'connector' => (string) ($if->connector ?? ''),
                'speed_mbps' => $if->speed_mbps,
                'poe' => $if->poe->value,
                'vlan_mode' => $if->vlan_mode?->value ?? InterfaceVlanMode::None->value,
                'vlan_default' => $if->vlan_default,
                'vlans_allowed_text' => VlanList::format($if->vlans_allowed),
                'description' => (string) ($if->description ?? ''),
                'backed_by_key' => $if->backed_by_template_interface_id !== null ? 'r'.$if->backed_by_template_interface_id : null,
            ])
            ->values()
            ->all();
    }

    public function isPassthrough(): bool
    {
        return in_array(EquipmentType::tryFrom($this->type), [EquipmentType::PatchPanel, EquipmentType::WallOutlet], true);
    }

    /**
     * Defaults for a new row, following the device type: a patch panel gets
     * keystone ports, everything else copper ethernet.
     *
     * @return array<string, mixed>
     */
    private function blankRow(string $name = ''): array
    {
        $passthrough = $this->isPassthrough();

        return [
            'id' => null,
            'key' => 'n'.Str::random(10),
            'name' => $name,
            'type' => $passthrough ? InterfaceType::Keystone->value : InterfaceType::Ethernet->value,
            'media' => InterfaceMedia::Copper->value,
            'connector' => 'rj45',
            'speed_mbps' => $passthrough ? null : 1000,
            'poe' => InterfacePoe::None->value,
            'vlan_mode' => $passthrough ? InterfaceVlanMode::None->value : InterfaceVlanMode::Access->value,
            'vlan_default' => $passthrough ? null : 1,
            'vlans_allowed_text' => '',
            'description' => '',
            'backed_by_key' => null,
        ];
    }

    public function addRow(): void
    {
        if (count($this->rows) >= self::MAX_ROWS) {
            $this->addError('rows', __('templates.err_too_many_rows', ['max' => self::MAX_ROWS]));

            return;
        }
        $this->rows[] = $this->blankRow();
    }

    /**
     * Adds N rows named from a pattern ("Gi0/%" → Gi0/1…), copying the
     * settings of the last row so a block of identical ports is one click.
     */
    public function addBulk(): void
    {
        $this->resetErrorBag('bulkPattern');
        if (trim($this->bulkPattern) === '') {
            $this->addError('bulkPattern', __('templates.err_bulk_pattern'));

            return;
        }

        $names = BulkNames::generate(trim($this->bulkPattern), $this->bulkStart, $this->bulkQuantity);
        $existing = array_map(fn (array $r): string => trim((string) $r['name']), $this->rows);
        $clash = array_values(array_intersect($names, $existing));
        if ($clash !== []) {
            $this->addError('bulkPattern', __('equipment.err_bulk_conflict', ['names' => implode(', ', array_slice($clash, 0, 5))]));

            return;
        }
        if (count($this->rows) + count($names) > self::MAX_ROWS) {
            $this->addError('bulkPattern', __('templates.err_too_many_rows', ['max' => self::MAX_ROWS]));

            return;
        }

        $model = $this->rows !== [] ? end($this->rows) : $this->blankRow();
        foreach ($names as $name) {
            $this->rows[] = array_merge($model, [
                'id' => null,
                'key' => 'n'.Str::random(10),
                'name' => $name,
                'description' => '',
                'backed_by_key' => null,
            ]);
        }
    }

    public function removeRow(int $i): void
    {
        $removed = $this->rows[$i]['key'] ?? null;
        unset($this->rows[$i]);
        $this->rows = array_values($this->rows);

        foreach ($this->rows as $j => $row) {
            if ($row['backed_by_key'] === $removed) {
                $this->rows[$j]['backed_by_key'] = null;
            }
        }
    }

    public function moveRow(int $i, int $direction): void
    {
        $j = $i + ($direction < 0 ? -1 : 1);
        if (! isset($this->rows[$i], $this->rows[$j])) {
            return;
        }
        [$this->rows[$i], $this->rows[$j]] = [$this->rows[$j], $this->rows[$i]];
    }

    /**
     * @return array<string, mixed>
     */
    protected function rules(): array
    {
        return [
            'name' => 'required|string|max:120',
            'type' => ['required', Rule::enum(EquipmentType::class)],
            'vendor' => 'nullable|string|max:80',
            'model' => 'nullable|string|max:80',
            'description' => 'nullable|string|max:5000',
            'uHeight' => 'required|integer|min:1|max:60',
            'mounted' => 'boolean',
            'iconUpload' => 'nullable|image|max:5120',
            'rows' => 'array|max:'.self::MAX_ROWS,
            'rows.*.name' => 'required|string|max:80|distinct',
            'rows.*.type' => ['required', Rule::enum(InterfaceType::class)],
            'rows.*.media' => ['required', Rule::enum(InterfaceMedia::class)],
            'rows.*.connector' => 'nullable|string|max:20',
            'rows.*.speed_mbps' => 'nullable|integer|min:0|max:10000000',
            'rows.*.poe' => ['required', Rule::enum(InterfacePoe::class)],
            'rows.*.vlan_mode' => ['required', Rule::enum(InterfaceVlanMode::class)],
            'rows.*.vlan_default' => 'nullable|integer|min:1|max:4094',
            'rows.*.description' => 'nullable|string|max:255',
        ];
    }

    /**
     * @return array<string, string>
     */
    protected function validationAttributes(): array
    {
        return [
            'rows.*.name' => __('templates.col_if_name'),
            'rows.*.vlan_default' => __('templates.col_vlan_default'),
        ];
    }

    public function save(): void
    {
        $template = $this->templateId !== null
            ? EquipmentTemplate::query()->visibleTo($this->currentTenantId())->findOrFail($this->templateId)
            : null;
        $template !== null
            ? $this->authorize('update', $template)
            : $this->authorize('create', EquipmentTemplate::class);

        // Empty numeric inputs arrive as "" from the browser.
        foreach ($this->rows as $i => $row) {
            foreach (['speed_mbps', 'vlan_default'] as $field) {
                if ($row[$field] === '') {
                    $this->rows[$i][$field] = null;
                }
            }
        }

        $this->validate();

        $tenantId = $template !== null
            ? $template->tenant_id
            : ($this->scope === Index::SCOPE_TENANT ? $this->currentTenantId() : null);
        if ($template === null && $this->scope === Index::SCOPE_TENANT && $tenantId === null) {
            $this->addError('name', __('templates.no_tenant'));

            return;
        }
        if (app(TemplateNaming::class)->isTaken(trim($this->name), $tenantId, $template?->getKey())) {
            $this->addError('name', __('templates.err_name_taken'));

            return;
        }

        $rows = [];
        foreach ($this->rows as $i => $row) {
            try {
                $vlans = VlanList::parse((string) $row['vlans_allowed_text']);
            } catch (InvalidArgumentException $e) {
                $this->addError("rows.{$i}.vlans_allowed_text", $e->getMessage());

                return;
            }
            $rows[] = [
                'id' => $row['id'] !== null ? (int) $row['id'] : null,
                'key' => (string) $row['key'],
                'name' => (string) $row['name'],
                'type' => (string) $row['type'],
                'media' => (string) $row['media'],
                'connector' => (string) $row['connector'],
                'speed_mbps' => $row['speed_mbps'] !== null ? (int) $row['speed_mbps'] : null,
                'poe' => (string) $row['poe'],
                'vlan_mode' => (string) $row['vlan_mode'],
                'vlan_default' => $row['vlan_default'] !== null ? (int) $row['vlan_default'] : null,
                'vlans_allowed' => $vlans,
                'description' => (string) $row['description'],
                'backed_by_key' => $row['backed_by_key'] ?: null,
            ];
        }

        $attributes = [
            'name' => trim($this->name),
            'type' => EquipmentType::from($this->type),
            'vendor' => trim($this->vendor) !== '' ? trim($this->vendor) : null,
            'model' => trim($this->model) !== '' ? trim($this->model) : null,
            'description' => trim($this->description) !== '' ? trim($this->description) : null,
            'position_u_height' => $this->uHeight,
            'mounted' => $this->mounted,
        ];

        $icons = app(TemplateIconStore::class);
        if ($this->iconUpload instanceof TemporaryUploadedFile) {
            $attributes['icon_path'] = $icons->store($this->iconUpload, $template?->icon_path);
        } elseif ($this->removeIcon && $template?->icon_path !== null) {
            $icons->delete($template->icon_path);
            $attributes['icon_path'] = null;
        }

        if ($template === null) {
            $attributes += [
                'tenant_id' => $tenantId,
                'created_by' => auth()->id(),
                'source' => EquipmentTemplate::SOURCE_LOCAL,
            ];
        }

        $saved = app(SaveEquipmentTemplate::class)->execute($template, $attributes, $rows);

        $this->dispatch('toast', type: 'success', message: __('templates.toast_saved', ['name' => $saved->name]));
        $this->redirectRoute('templates.index', ['scope' => $this->scope], navigate: true);
    }

    private function currentTenantId(): ?int
    {
        $id = auth()->user()?->current_tenant_id;

        return $id !== null ? (int) $id : null;
    }

    public function render(): View
    {
        $tenantId = $this->currentTenantId();

        return view('livewire.templates.edit', [
            'types' => EquipmentType::cases(),
            'ifTypes' => InterfaceType::cases(),
            'medias' => InterfaceMedia::cases(),
            'poes' => InterfacePoe::cases(),
            'vlanModes' => InterfaceVlanMode::cases(),
            'connectors' => InterfaceConnectors::options(array_column($this->rows, 'connector')),
            'passthrough' => $this->isPassthrough(),
            'tenant' => $this->scope === Index::SCOPE_TENANT && $tenantId !== null ? Tenant::query()->find($tenantId) : null,
            'bulkPreview' => trim($this->bulkPattern) !== ''
                ? BulkNames::generate(trim($this->bulkPattern), $this->bulkStart, min($this->bulkQuantity, 3))
                : [],
        ]);
    }
}
