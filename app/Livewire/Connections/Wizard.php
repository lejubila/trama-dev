<?php

declare(strict_types=1);

namespace App\Livewire\Connections;

use App\Enums\EquipmentType;
use App\Enums\InterfaceType;
use App\Livewire\Concerns\NotifiesGuide;
use App\Livewire\Connections\Concerns\EditsCable;
use App\Models\Connection;
use App\Models\Equipment;
use App\Models\NetworkInterface;
use App\Models\Tag;
use App\Services\ConnectionService;
use App\Support\CableColors;
use App\Validation\TenantExists;
use Illuminate\Contracts\View\View;
use InvalidArgumentException;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Url;
use Livewire\Component;

#[Layout('layouts.app')]
class Wizard extends Component
{
    use EditsCable, NotifiesGuide;

    public int $step = 1;

    public ?int $fromInterfaceId = null;

    public ?int $toInterfaceId = null;

    /** When ?from_equipment=<id> lands on the page, scope step 1 (Estremo A)
     *  to only the interfaces of that equipment. Step 2 stays unrestricted. */
    #[Url(as: 'from_equipment')]
    public ?int $fromEquipmentId = null;

    /** When ?from_iface=<id> lands on the page, pre-select Estremo A and jump
     *  straight to step 2 — useful for the per-port "Crea connessione" button
     *  on the equipment page. */
    #[Url(as: 'from_iface')]
    public ?int $fromInterfaceParam = null;

    /** Volatile toggle for step 2: when true, the destination list ignores
     *  the side/media compatibility filter and shows every interface. Reset
     *  on back() so a different origin always starts from the filtered view. */
    public bool $showAllTargets = false;

    public function mount(): void
    {
        $this->authorize('create', Connection::class);

        if ($this->fromInterfaceParam !== null && $this->fromInterfaceParam > 0) {
            // Verify the iface exists (and is visible under the current
            // tenant scope) before pre-selecting, so a stale URL doesn't
            // ghost-fill the form with an unauthorised id.
            $iface = NetworkInterface::query()->with('equipment:id,type')->find($this->fromInterfaceParam);
            if ($iface !== null
                && $iface->equipment?->type !== EquipmentType::VirtualMachine
                && $iface->type !== InterfaceType::Virtual
            ) {
                $this->fromInterfaceId = $iface->getKey();
                if ($this->fromEquipmentId === null) {
                    $this->fromEquipmentId = (int) $iface->equipment_id;
                }
                $this->step = 2;
            }
        }

        // ?from_equipment pointing to a VM is invalid: clear the scoping
        // so the user lands on a generic wizard (the VM is already filtered
        // out of the equipment dataset).
        if ($this->fromEquipmentId !== null) {
            $fromEq = Equipment::query()->find($this->fromEquipmentId);
            if ($fromEq?->type === EquipmentType::VirtualMachine) {
                $this->fromEquipmentId = null;
                $this->fromInterfaceId = null;
                $this->step = 1;
            }
        }
    }

    public function next(): void
    {
        if ($this->step === 1) {
            if ($this->fromInterfaceId === null) {
                $this->addError('fromInterfaceId', __('connections.err_choose_from'));

                return;
            }
            // Step 2 reuses a <select> structurally identical to step 1's,
            // so morphdom may carry over the previous DOM value. Clear the
            // server-side property to keep a single source of truth.
            $this->toInterfaceId = null;
            $this->step = 2;

            return;
        }

        if ($this->step === 2) {
            if ($this->toInterfaceId === null) {
                $this->addError('toInterfaceId', __('connections.err_choose_to'));

                return;
            }
            $this->step = 3;
        }
    }

    public function back(): void
    {
        if ($this->step > 1) {
            $this->step--;
            // Reset the volatile target-filter override so changing the
            // origin at step 1 always re-applies the compatibility filter.
            $this->showAllTargets = false;
        }
    }

    public function save(ConnectionService $service): void
    {
        // Clear stale errors so a retry doesn't show last-attempt residue.
        $this->resetValidation();

        $this->validate([
            'fromInterfaceId' => ['required', TenantExists::in('interfaces', softDeletes: false)],
            'toInterfaceId' => ['required', TenantExists::in('interfaces', softDeletes: false), 'different:fromInterfaceId'],
            ...$this->cableRules(),
        ]);

        $a = NetworkInterface::query()->findOrFail($this->fromInterfaceId);
        $b = NetworkInterface::query()->findOrFail($this->toInterfaceId);

        try {
            $conn = $service->connect($a, $b, $this->cableAttributes());
        } catch (InvalidArgumentException $e) {
            $this->addError('toInterfaceId', $e->getMessage());

            return;
        }

        $conn->tags()->sync($this->selectedTagIds);
        $this->guideCreated('connection', $conn);

        $this->dispatch('toast', type: 'success', message: __('connections.toast_created'));
        $this->redirectAfterExit();
    }

    public function render(): View
    {
        // Le VM non possono partecipare a connessioni fisiche: i loro
        // vNIC vivono come riferimento logico verso una pNIC dell'host
        // (interfaces.backed_by_interface_id). Le escludiamo dal wizard
        // così non compaiono in nessuno dei due step. Analogamente
        // filtriamo le interfacce di tipo virtual anche sugli altri
        // dispositivi (sub-if VLAN su firewall/router): non hanno un
        // cavo proprio, il traffico viaggia sulla porta fisica di appoggio.
        $equipment = Equipment::query()
            ->where('type', '!=', EquipmentType::VirtualMachine->value)
            ->with(['interfaces', 'rack:id,room_id'])
            ->orderBy('name')
            ->get()
            ->map(function ($eq) {
                $eq->setRelation(
                    'interfaces',
                    $eq->interfaces->reject(fn ($if) => $if->type === InterfaceType::Virtual)->values(),
                );

                return $eq;
            })
            ->values();

        // Available interfaces excluding ones already in an active connection
        $busyIds = Connection::query()
            ->where('status', 'active')
            ->pluck('from_interface_id')
            ->merge(Connection::query()->where('status', 'active')->pluck('to_interface_id'))
            ->unique()
            ->all();

        // Resolve the currently-chosen endpoints so the step 3 summary can
        // show the user what they're about to commit. If an ID is null or
        // stale we just pass null and the view handles the dash fallback.
        $fromInterface = $this->fromInterfaceId !== null
            ? NetworkInterface::query()
                ->with(['equipment.rack:id,room_id'])
                ->find($this->fromInterfaceId)
            : null;
        $toInterface = $this->toInterfaceId !== null
            ? NetworkInterface::query()->with('equipment')->find($this->toInterfaceId)
            : null;

        // When the wizard was launched from a device page (?from_equipment=ID)
        // restrict the step-1 select to that device's interfaces. Step 2 keeps
        // the full list so the user can wire the other end to anything.
        $equipmentStep1 = $this->fromEquipmentId !== null
            ? $equipment->where('id', $this->fromEquipmentId)->values()
            : $equipment;

        // Step 2 dataset: apply the side/media compatibility filter unless
        // the user explicitly opted into seeing everything, or the origin is
        // not yet known. We rebuild the equipment collection with filtered
        // `interfaces` so the view markup stays identical.
        $targetsFiltered = false;
        $equipmentStep2 = $equipment;
        if (! $this->showAllTargets && $fromInterface !== null) {
            $predicate = $this->compatibleTargetFilter($fromInterface);
            $equipmentStep2 = $equipment
                ->map(function ($eq) use ($predicate) {
                    $eq = clone $eq;
                    $eq->setRelation('interfaces', $eq->interfaces->filter($predicate)->values());

                    return $eq;
                })
                ->filter(fn ($eq) => $eq->interfaces->isNotEmpty())
                ->values();
            $targetsFiltered = true;
        }

        return view('livewire.connections.wizard', [
            'equipment' => $equipment,
            'equipmentStep1' => $equipmentStep1,
            'equipmentStep2' => $equipmentStep2,
            'targetsFiltered' => $targetsFiltered,
            'busyIds' => $busyIds,
            'fromInterface' => $fromInterface,
            'toInterface' => $toInterface,
            'colorPresets' => CableColors::presets(),
            'allTags' => Tag::query()->orderBy('name')->get(),
        ]);
    }

    /**
     * Returns the predicate used to filter the step-2 destination list given
     * the origin interface. Rules:
     *  - origin rear on a patch panel: only rear destinations of the same
     *    media AND proximity
     *    (same rack, or unracked same locale).
     *  - origin rear elsewhere (wall outlet): only rear of the same media,
     *    ignoring proximity
     *    (passive endpoints are physically pinned to one location, dorsali
     *    don't make sense from them).
     *  - origin non-rear: exclude rear, require same media, apply proximity.
     */
    private function compatibleTargetFilter(NetworkInterface $from): \Closure
    {
        $fromEq = $from->equipment;
        $fromRack = $fromEq?->rack_id;
        $fromRoom = $fromEq?->locationRoomId();

        $fromMedia = $from->media;

        if ($from->isRear()) {
            // Una dorsale collega rear dello stesso media: fibra con fibra,
            // rame con rame.
            $sameMedia = fn (NetworkInterface $if): bool => $fromMedia === null || $if->media === $fromMedia;
            $applyProximity = $fromEq?->type === EquipmentType::PatchPanel;
            if (! $applyProximity) {
                return fn (NetworkInterface $if): bool => $if->isRear() && $sameMedia($if);
            }

            return function (NetworkInterface $if) use ($fromRack, $fromRoom, $sameMedia): bool {
                if (! $if->isRear() || ! $sameMedia($if)) {
                    return false;
                }
                $eq = $if->equipment;
                if (! $eq) {
                    return false;
                }
                $sameRack = $fromRack !== null && $eq->rack_id === $fromRack;
                $sameRoom = $fromRoom !== null
                    && $eq->rack_id === null
                    && $eq->room_id === $fromRoom;

                return $sameRack || $sameRoom;
            };
        }

        return function (NetworkInterface $if) use ($fromRack, $fromRoom, $fromMedia): bool {
            if ($if->isRear()) {
                return false;
            }
            if ($fromMedia !== null && $if->media !== $fromMedia) {
                return false;
            }

            $eq = $if->equipment;
            if (! $eq) {
                return false;
            }

            // Prossimità fisica: stesso rack oppure unracked nello stesso locale.
            $sameRack = $fromRack !== null && $eq->rack_id === $fromRack;
            $sameRoom = $fromRoom !== null
                && $eq->rack_id === null
                && $eq->room_id === $fromRoom;

            return $sameRack || $sameRoom;
        };
    }
}
