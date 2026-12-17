<?php

declare(strict_types=1);

namespace App\Livewire\Templates;

use App\Actions\Templates\CopyEquipmentTemplate;
use App\Enums\EquipmentType;
use App\Livewire\Concerns\RemembersFilters;
use App\Models\EquipmentTemplate;
use App\Models\Tenant;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

#[Layout('layouts.app')]
class Index extends Component
{
    use RemembersFilters, WithPagination;

    public const SCOPE_GLOBAL = 'global';

    public const SCOPE_TENANT = 'tenant';

    #[Url(except: self::SCOPE_GLOBAL)]
    public string $scope = self::SCOPE_GLOBAL;

    #[Url(except: '')]
    public string $search = '';

    #[Url(except: '')]
    public string $typeFilter = '';

    /**
     * Ids ticked for "export selected". Cleared when the tab changes, so a
     * selection never mixes globals and tenant templates by accident.
     *
     * @var list<int|string>
     */
    public array $selected = [];

    /**
     * @return array<int, string>
     */
    protected function rememberedFilters(): array
    {
        return ['scope', 'search', 'typeFilter'];
    }

    public function mount(): void
    {
        $this->authorize('viewAny', EquipmentTemplate::class);
    }

    public function setScope(string $scope): void
    {
        $this->scope = $scope === self::SCOPE_TENANT ? self::SCOPE_TENANT : self::SCOPE_GLOBAL;
        $this->selected = [];
        $this->resetPage();
    }

    public function duplicate(int $id): void
    {
        $template = $this->find($id);
        $this->authorize('view', $template);
        $this->authorize('create', EquipmentTemplate::class);

        $copy = app(CopyEquipmentTemplate::class)->execute($template, $template->tenant_id, auth()->id());
        $this->dispatch('toast', type: 'success', message: __('templates.toast_duplicated', ['name' => $copy->name]));
    }

    /**
     * A global template copied into the active tenant, to customise it there.
     */
    public function copyToTenant(int $id): void
    {
        $template = $this->find($id);
        $this->authorize('view', $template);
        $this->authorize('create', EquipmentTemplate::class);

        $tenantId = $this->tenantId();
        if ($tenantId === null || ! $template->isGlobal()) {
            return;
        }

        $copy = app(CopyEquipmentTemplate::class)->execute($template, $tenantId, auth()->id());
        $this->dispatch('toast', type: 'success', message: __('templates.toast_copied_tenant', ['name' => $copy->name]));
    }

    /**
     * A tenant template shared with every tenant.
     */
    public function copyToGlobal(int $id): void
    {
        $template = $this->find($id);
        $this->authorize('view', $template);
        $this->authorize('create', EquipmentTemplate::class);

        if ($template->isGlobal()) {
            return;
        }

        $copy = app(CopyEquipmentTemplate::class)->execute($template, null, auth()->id());
        $this->dispatch('toast', type: 'success', message: __('templates.toast_copied_global', ['name' => $copy->name]));
    }

    public function delete(int $id): void
    {
        $template = $this->find($id);
        $this->authorize('delete', $template);
        $template->delete();
        $this->selected = array_values(array_filter($this->selected, fn ($s) => (int) $s !== $id));
        $this->dispatch('toast', type: 'success', message: __('templates.toast_deleted'));
    }

    private function find(int $id): EquipmentTemplate
    {
        return EquipmentTemplate::query()->visibleTo($this->tenantId())->findOrFail($id);
    }

    private function tenantId(): ?int
    {
        $id = auth()->user()?->current_tenant_id;

        return $id !== null ? (int) $id : null;
    }

    public function render(): View
    {
        $tenantId = $this->tenantId();
        $tenant = $tenantId !== null ? Tenant::query()->find($tenantId) : null;
        $onTenant = $this->scope === self::SCOPE_TENANT;

        $templates = EquipmentTemplate::query()
            ->withCount('interfaces')
            ->when(
                $onTenant,
                fn ($q) => $q->where('tenant_id', $tenantId ?? 0),
                fn ($q) => $q->whereNull('tenant_id'),
            )
            ->when($this->search !== '', fn ($q) => $q->where(function ($qq): void {
                $term = '%'.addcslashes($this->search, '%_\\').'%';
                $qq->where('name', 'ilike', $term)
                    ->orWhere('vendor', 'ilike', $term)
                    ->orWhere('model', 'ilike', $term);
            }))
            ->when($this->typeFilter !== '', fn ($q) => $q->where('type', $this->typeFilter))
            ->orderBy('name')
            ->paginate(20);

        return view('livewire.templates.index', [
            'templates' => $templates,
            'tenant' => $tenant,
            'types' => EquipmentType::cases(),
            'exportSelectedUrl' => $this->selected !== []
                ? route('templates.export', ['ids' => array_map('intval', $this->selected)])
                : null,
        ]);
    }
}
