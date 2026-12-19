<?php

declare(strict_types=1);

namespace App\Livewire\Equipment\Concerns;

use App\Enums\EquipmentType;
use App\Models\EquipmentTemplate;
use App\Support\Tenancy\TenantContext;

/**
 * "Da template" field of the create forms (equipment list and rack slot).
 * Picking a template pre-fills the form; the interfaces are created on save
 * by CreateEquipmentFromTemplate. Requires EditsEquipmentDetails and a
 * `positionUHeight` property on the component.
 */
trait UsesEquipmentTemplate
{
    public ?int $templateId = null;

    /** Text typed in the picker: with the bundled catalogue there are thousands of templates. */
    public string $templateSearch = '';

    public string $templateType = '';

    protected function resetTemplate(): void
    {
        $this->templateId = null;
        $this->templateSearch = '';
        $this->templateType = '';
    }

    /**
     * Pre-fills type, vendor, model and rack height from the template. The
     * device name stays the user's: it identifies the unit, not the model.
     */
    public function updatedTemplateId(mixed $value): void
    {
        $this->templateId = $value !== null && $value !== '' ? (int) $value : null;
        $template = $this->selectedTemplate();
        if ($template === null) {
            return;
        }

        $this->templateSearch = '';
        $this->templateType = '';
        $this->type = $template->type->value;
        $this->vendor = (string) ($template->vendor ?? '');
        $this->modelName = (string) ($template->model ?? '');
        $this->positionUHeight = $template->position_u_height;
        $this->afterTemplateApplied($template);
    }

    /**
     * Hook for component-specific fields (e.g. `mounted` on the list form).
     */
    protected function afterTemplateApplied(EquipmentTemplate $template): void {}

    /**
     * The chosen template if the user may still use it, else null.
     */
    protected function selectedTemplate(): ?EquipmentTemplate
    {
        if ($this->templateId === null) {
            return null;
        }

        $template = EquipmentTemplate::query()->visibleTo(TenantContext::id())->find($this->templateId);

        return $template !== null && auth()->user()?->can('use', $template) ? $template : null;
    }

    /**
     * State of the picker: the chosen template, or the first matches of the
     * search, the customer's own templates before the globals.
     *
     * @return array{available: bool, query: string, chosen: array{id: int, name: string, meta: string}|null, types: array<string, list<EquipmentType>>, groups: array<string, array<int, array{id: int, name: string, meta: string}>>, note: string|null}
     */
    protected function templateOptions(): array
    {
        $state = ['available' => false, 'query' => $this->templateSearch, 'chosen' => null, 'types' => [], 'groups' => [], 'note' => null];
        if (! auth()->user()?->can('viewAny', EquipmentTemplate::class)) {
            return $state;
        }

        $chosen = $this->selectedTemplate();
        if ($chosen !== null) {
            return [...$state, 'available' => true, 'chosen' => $this->templateRow($chosen)];
        }

        $limit = 50;
        $visible = EquipmentTemplate::query()->visibleTo(TenantContext::id());
        $query = (clone $visible)->search($this->templateSearch, withType: true)
            ->when($this->templateType !== '', fn ($q) => $q->where('type', $this->templateType));
        $matches = (clone $query)->count();
        $found = $query
            ->orderByRaw('tenant_id IS NULL')
            ->orderBy('name')
            ->limit($limit)
            ->get(['id', 'tenant_id', 'name', 'type', 'vendor', 'model']);

        // Keys run across the groups: the keyboard moves over one single list.
        foreach ($found as $index => $template) {
            $group = $template->isGlobal() ? __('templates.scope_global') : __('templates.scope_tenant');
            $state['groups'][$group][$index] = $this->templateRow($template);
        }

        // Only the types there is something to choose from.
        $used = $visible->toBase()->distinct()->pluck('type')->all();
        foreach (EquipmentType::groupedCases() as $label => $cases) {
            $state['types'][$label] = array_values(array_filter($cases, fn (EquipmentType $type): bool => in_array($type->value, $used, true)));
        }
        $state['types'] = array_filter($state['types']);
        $state['available'] = $used !== [];
        $state['note'] = match (true) {
            $matches === 0 => __('templates.picker_empty'),
            $matches > $limit => __('templates.picker_refine', ['shown' => $limit, 'count' => $matches]),
            default => null,
        };

        return $state;
    }

    /**
     * @return array{id: int, name: string, meta: string}
     */
    private function templateRow(EquipmentTemplate $template): array
    {
        $model = trim($template->vendor.' '.$template->model);
        $meta = [$template->type->label()];
        // Catalogue names already are "vendor model".
        if ($model !== '' && mb_stripos($template->name, (string) $template->model) === false) {
            $meta[] = $model;
        }

        return ['id' => (int) $template->getKey(), 'name' => $template->name, 'meta' => implode(' · ', $meta)];
    }

    /**
     * What the save will create, for the form preview.
     *
     * @return array{count: int, names: list<string>, more: int}|null
     */
    protected function templatePreview(): ?array
    {
        $template = $this->selectedTemplate();
        if ($template === null) {
            return null;
        }

        $names = $template->interfaces()->pluck('name')->all();
        $shown = array_slice($names, 0, 8);

        return ['count' => count($names), 'names' => $shown, 'more' => count($names) - count($shown)];
    }
}
