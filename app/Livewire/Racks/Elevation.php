<?php

declare(strict_types=1);

namespace App\Livewire\Racks;

use App\Actions\Templates\CreateEquipmentFromTemplate;
use App\Enums\EquipmentStatus;
use App\Enums\EquipmentType;
use App\Livewire\Concerns\NotifiesGuide;
use App\Livewire\Equipment\Concerns\EditsEquipmentDetails;
use App\Livewire\Equipment\Concerns\UsesEquipmentTemplate;
use App\Models\Equipment;
use App\Models\Rack;
use App\Models\Tag;
use App\Services\RackPlacementService;
use App\Support\ImageUploadStore;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\On;
use Livewire\Component;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;
use Livewire\WithFileUploads;

class Elevation extends Component
{
    use EditsEquipmentDetails, NotifiesGuide, UsesEquipmentTemplate, WithFileUploads;

    public Rack $rack;

    public string $orient = 'front';

    // ── slot-click create form state ──────────────────────────────────────
    public bool $showForm = false;

    public ?int $selectedU = null;

    public bool $onTop = false;

    public int $positionUHeight = 1;

    public function mount(Rack $rack): void
    {
        $this->rack = $rack;
    }

    public function setOrient(string $orient): void
    {
        $this->orient = in_array($orient, ['front', 'rear'], true) ? $orient : 'front';
    }

    /**
     * Move a mounted equipment to a new starting U inside the same rack.
     * Validates via RackPlacementService and surfaces errors as toasts.
     */
    #[On('moveEquipment')]
    public function moveEquipment(int $id, int $newStartU, RackPlacementService $placement): void
    {
        $eq = Equipment::query()->findOrFail($id);
        $this->authorize('update', $eq);

        if ($eq->rack_id !== $this->rack->getKey()) {
            $this->dispatch('toast', type: 'error', message: __('racks.toast_not_in_rack'));

            return;
        }

        if ($eq->locked) {
            $this->dispatch('toast', type: 'error', message: __('racks.toast_locked'));

            return;
        }

        if (! $placement->canPlace($this->rack, $newStartU, (int) $eq->position_u_height)) {
            $this->dispatch('toast', type: 'error', message: __('racks.toast_occupied'));

            return;
        }

        $eq->update(['position_u_start' => $newStartU]);

        $this->dispatch('toast', type: 'success', message: __('racks.toast_moved', ['u' => $newStartU]));
    }

    /**
     * Empty-slot click → open the prefilled create form.
     * The event is dispatched from <x-rack-elevation /> when interactive=true
     * and the slot is unoccupied.
     */
    #[On('slot-clicked')]
    public function slotClicked(int $u, ?string $orient = null): void
    {
        $this->authorize('create', Equipment::class);

        $this->resetDetails();
        $this->templateId = null;
        $this->selectedU = $u;
        // The slot belongs to the side the user is currently viewing.
        // Falling back to component state keeps backwards-compat with
        // old payloads that didn't include the orient.
        if ($orient !== null && in_array($orient, ['front', 'rear'], true)) {
            $this->orient = $orient;
        }
        $this->onTop = false;
        $this->positionUHeight = 1;
        $this->resetErrorBag();
        $this->showForm = true;
    }

    /**
     * "+" button on the on-top strip → open the prefilled create form for a
     * device sitting on top of the rack (no U slot).
     */
    #[On('on-top-clicked')]
    public function onTopClicked(): void
    {
        $this->authorize('create', Equipment::class);

        $this->resetDetails();
        $this->templateId = null;
        $this->selectedU = null;
        $this->onTop = true;
        $this->positionUHeight = 1;
        $this->resetErrorBag();
        $this->showForm = true;
    }

    public function closeForm(): void
    {
        $this->showForm = false;
        $this->selectedU = null;
        $this->onTop = false;
        $this->templateId = null;
    }

    public function saveEquipment(RackPlacementService $placement): void
    {
        $this->authorize('create', Equipment::class);

        if (! $this->onTop && $this->selectedU === null) {
            return;
        }

        $rules = $this->detailRules();
        if (! $this->onTop) {
            $rules['positionUHeight'] = 'required|integer|min:1|max:60';
        }
        $this->validate($rules);

        $template = null;
        if ($this->templateId !== null) {
            $template = $this->selectedTemplate();
            if ($template === null) {
                $this->addError('templateId', __('templates.err_template_unavailable'));

                return;
            }
        }

        if (! $this->onTop && ! $placement->canPlace($this->rack, $this->selectedU, $this->positionUHeight)) {
            $this->addError('positionUHeight', __($this->orient === 'rear' ? 'racks.error_occupied_rear' : 'racks.error_occupied_front'));

            return;
        }

        $payload = [
            ...$this->detailAttributes(),
            'rack_id' => $this->rack->getKey(),
            'room_id' => $this->rack->room_id,
            'mounted' => true,
            'on_top' => $this->onTop,
            'position_u_start' => $this->onTop ? null : $this->selectedU,
            'position_u_height' => $this->onTop ? null : $this->positionUHeight,
            'position_orient' => $this->onTop ? null : $this->orient,
        ];
        $equipment = $template !== null
            ? app(CreateEquipmentFromTemplate::class)->execute(
                $template,
                $payload,
                copyIcon: ! $this->iconUpload instanceof TemporaryUploadedFile,
            )
            : Equipment::create($payload);

        if ($this->iconUpload instanceof TemporaryUploadedFile) {
            $equipment->update([
                'icon_path' => ImageUploadStore::store($this->iconUpload, "icons/{$equipment->tenant_id}/equipment", 'iconUpload'),
            ]);
        }

        $equipment->tags()->sync($this->selectedTagIds);
        $this->guideCreated('equipment', $equipment);

        $message = match (true) {
            $this->onTop => __('racks.toast_eq_created_on_top', ['name' => $this->name]),
            $this->orient === 'rear' => __('racks.toast_eq_created_rear', ['name' => $this->name, 'u' => $this->selectedU]),
            default => __('racks.toast_eq_created_front', ['name' => $this->name, 'u' => $this->selectedU]),
        };
        $this->dispatch('toast', type: 'success', message: $message);
        $this->closeForm();
    }

    public function render(): View
    {
        return view('livewire.racks.elevation', [
            'types' => EquipmentType::cases(),
            'statuses' => EquipmentStatus::cases(),
            'allTags' => $this->showForm ? Tag::query()->orderBy('name')->get() : collect(),
            'canEdit' => auth()->user()?->can('create', Equipment::class) ?? false,
            'templateOptions' => $this->showForm ? $this->templateOptions() : ['tenant' => collect(), 'global' => collect(), 'matches' => 0, 'searchable' => false],
            'templatePreview' => $this->showForm ? $this->templatePreview() : null,
        ]);
    }
}
