<?php

declare(strict_types=1);

namespace App\Livewire\Equipment\Concerns;

use App\Models\EquipmentTemplate;
use App\Support\Tenancy\TenantContext;
use Illuminate\Support\Collection;

/**
 * "Da template" field of the create forms (equipment list and rack slot).
 * Picking a template pre-fills the form; the interfaces are created on save
 * by CreateEquipmentFromTemplate. Requires EditsEquipmentDetails and a
 * `positionUHeight` property on the component.
 */
trait UsesEquipmentTemplate
{
    public ?int $templateId = null;

    /** Search and type filter of the picker: with the bundled catalogue there are thousands of templates. */
    public string $templateSearch = '';

    public string $templateType = '';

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
     * Tenant templates first, then the globals, for the select: the first
     * matches of the search, plus the chosen template even if it isn't one.
     *
     * @return array{tenant: Collection<int, EquipmentTemplate>, global: Collection<int, EquipmentTemplate>, matches: int, searchable: bool}
     */
    protected function templateOptions(): array
    {
        if (! auth()->user()?->can('viewAny', EquipmentTemplate::class)) {
            return ['tenant' => collect(), 'global' => collect(), 'matches' => 0, 'searchable' => false];
        }

        $limit = 50;
        $query = EquipmentTemplate::query()->visibleTo(TenantContext::id());
        $searchable = (clone $query)->count() > $limit;
        if ($searchable) {
            $query->search($this->templateSearch)
                ->when($this->templateType !== '', fn ($q) => $q->where('type', $this->templateType));
        }

        $matches = (clone $query)->count();
        $all = $query
            ->orderByRaw('tenant_id IS NULL')
            ->orderBy('name')
            ->limit($limit)
            ->get(['id', 'tenant_id', 'name', 'type', 'vendor', 'model']);

        $chosen = $this->selectedTemplate();
        if ($chosen !== null && ! $all->contains('id', $chosen->getKey())) {
            $all->push($chosen);
        }

        return [
            'tenant' => $all->whereNotNull('tenant_id')->values(),
            'global' => $all->whereNull('tenant_id')->values(),
            'matches' => $matches,
            'searchable' => $searchable,
        ];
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
