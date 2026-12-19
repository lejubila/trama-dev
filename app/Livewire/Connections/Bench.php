<?php

declare(strict_types=1);

namespace App\Livewire\Connections;

use App\Actions\Connections\ConnectInSeries;
use App\Livewire\Connections\Concerns\EditsCable;
use App\Livewire\Connections\Concerns\RemovesCables;
use App\Models\Connection;
use App\Models\Equipment;
use App\Models\NetworkInterface;
use App\Models\Tag;
use App\Services\Connections\BenchData;
use App\Services\Connections\PortCompatibility;
use App\Services\Connections\SeriesPlan;
use App\Services\ConnectionService;
use App\Support\BulkNames;
use App\Support\CableColors;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Gate;
use InvalidArgumentException;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Url;
use Livewire\Component;

/**
 * Patching bench: the ports of one or two racks or rooms, and their cables.
 */
#[Layout('layouts.app')]
class Bench extends Component
{
    use EditsCable, RemovesCables;

    private const DEFAULT_TYPES = ['copper' => 'utp_cat6', 'fiber' => 'fiber_om3'];

    /** Place on each side, as a BenchData token. */
    #[Url(except: '')]
    public string $a = '';

    #[Url(except: '')]
    public string $b = '';

    /** Device to bring into view when the page opens. */
    #[Url(as: 'equipment', except: null)]
    public ?int $equipmentId = null;

    /** Ends of the cable being created; null when the dialog is closed. */
    #[Locked]
    public ?int $fromId = null;

    #[Locked]
    public ?int $toId = null;

    /** Cable being edited. */
    #[Locked]
    public ?int $connectionId = null;

    /** The user wants the cable although the ports do not match. */
    public bool $acceptMismatch = false;

    /** How many cables to create, from these two ports onwards. */
    public ?int $count = 1;

    /** @var array<int, int|string> Rows of the series to create, by starting port. */
    public array $picked = [];

    /** Rows already shown, whose ticks are the user's. */
    #[Locked]
    public int $proposed = 0;

    /** Number of the first label of a series. */
    public ?int $labelStart = 1;

    /** @var array<string, mixed> Data of the last cable created, proposed for the next one. */
    #[Locked]
    public array $lastCable = [];

    /** @var array<string, string> Last cable type used, by media. */
    #[Locked]
    public array $lastTypes = self::DEFAULT_TYPES;

    public function mount(BenchData $bench): void
    {
        $this->authorize('viewAny', Connection::class);

        if ($this->equipmentId !== null && $this->a === '') {
            $equipment = Equipment::query()->find($this->equipmentId);
            $this->a = $equipment !== null ? $bench->placeOf($equipment) : '';
        }
    }

    public function swap(): void
    {
        [$this->a, $this->b] = [$this->b, $this->a];
    }

    /**
     * Opens the cable dialog for two ports picked on the bench.
     */
    public function connect(int $from, int $to): void
    {
        $this->authorize('create', Connection::class);

        $a = NetworkInterface::query()->findOrFail($from);
        $b = NetworkInterface::query()->findOrFail($to);
        if ($a->activeConnection() !== null || $b->activeConnection() !== null) {
            // Somebody else was faster: rendering again shows their cable.
            $this->dispatch('toast', type: 'error', message: __('connections.err_busy'));

            return;
        }

        $this->closeCable();
        $this->fromId = $from;
        $this->toId = $to;
        $this->fill($this->lastCable);
        $this->cableType = $this->lastTypes[$a->media->value ?? ''] ?? $this->cableType;
        $this->labelStart = preg_match('/\d{1,6}$/', $a->name, $m) === 1 ? (int) $m[0] : 1;
    }

    /**
     * New rows start ticked if their ports are free and match; the choices
     * already made on the others stay.
     */
    public function updatedCount(?int $value): void
    {
        $rows = $this->series();
        $this->count = max(1, min((int) $value, count($rows)));
        $picked = array_map(intval(...), $this->picked);

        $this->picked = [];
        foreach (array_slice($rows, 0, $this->count) as $i => $row) {
            $wanted = $i < $this->proposed ? in_array($row['from']->id, $picked, true) : $row['problem'] === null;
            if ($wanted && $row['possible']) {
                $this->picked[] = $row['from']->id;
            }
        }
        $this->proposed = $this->count;
    }

    public function pickWholeSeries(): void
    {
        $this->updatedCount(SeriesPlan::MAX);
    }

    /**
     * Opens the same dialog on an existing cable.
     */
    public function edit(int $id): void
    {
        $connection = Connection::query()->findOrFail($id);
        $this->authorize('update', $connection);

        $this->closeCable();
        $this->connectionId = $id;
        $this->fillCable($connection);
    }

    public function closeCable(): void
    {
        $this->reset(['fromId', 'toId', 'connectionId', 'acceptMismatch', 'count', 'picked', 'proposed', 'labelStart', 'cableType', 'cableLengthM', 'cableLabel', 'color', 'notes', 'establishedAt', 'selectedTagIds']);
        $this->resetValidation();
    }

    public function save(ConnectionService $service, PortCompatibility $rules, ConnectInSeries $inSeries): void
    {
        $this->resetValidation();

        if ($this->connectionId === null && $this->count > 1) {
            $this->saveSeries($inSeries);

            return;
        }

        if ($this->connectionId !== null) {
            $connection = Connection::query()->findOrFail($this->connectionId);
            $this->authorize('update', $connection);
            $this->validate($this->cableRules());
            $service->update($connection, $this->cableAttributes());
            $message = __('connections.toast_updated');
        } else {
            $this->authorize('create', Connection::class);
            $this->validate($this->cableRules());
            $a = NetworkInterface::query()->findOrFail($this->fromId);
            $b = NetworkInterface::query()->findOrFail($this->toId);

            if (! $this->acceptMismatch && ! $rules->compatible($a, $b)) {
                $this->addError('acceptMismatch', __('connections.bench_confirm_mismatch'));

                return;
            }

            try {
                $connection = $service->connect($a, $b, $this->cableAttributes());
            } catch (InvalidArgumentException $e) {
                $this->addError('cable', $e->getMessage());

                return;
            }

            $this->rememberCable($a);
            $message = __('connections.toast_created');
        }

        $connection->tags()->sync($this->selectedTagIds);
        $this->closeCable();
        $this->dispatch('toast', type: 'success', message: $message);
    }

    private function saveSeries(ConnectInSeries $inSeries): void
    {
        $this->authorize('create', Connection::class);
        $this->validate([...$this->cableRules(), 'labelStart' => 'nullable|integer|min:0|max:999999']);

        $count = (int) $this->count;
        $labels = $this->cableLabel === '' ? [] : BulkNames::generate($this->cableLabel, (int) $this->labelStart, $count);
        if (max([0, ...array_map(mb_strlen(...), $labels)]) > 80) {
            $this->addError('cableLabel', __('connections.series_label_long'));

            return;
        }

        $rows = array_slice($this->series(), 0, $count);
        $picked = array_map(intval(...), $this->picked);
        $chosen = array_filter($rows, fn (array $row): bool => in_array($row['from']->id, $picked, true));
        if ($chosen === []) {
            $this->addError('cable', __('connections.series_none'));

            return;
        }

        try {
            if (in_array(false, array_column($chosen, 'possible'), true)) {
                throw new InvalidArgumentException;
            }
            // The label follows the row, so skipping a port leaves a gap
            // instead of shifting the numbers after it.
            $pairs = array_map(fn (array $row, int $i): array => ['from' => $row['from'], 'to' => $row['to'], 'label' => $labels[$i] ?? null], $chosen, array_keys($chosen));
            $inSeries->execute($pairs, $this->cableAttributes(), $this->selectedTagIds);
        } catch (InvalidArgumentException) {
            // Taken by somebody else meanwhile: show it, and leave it out.
            $this->updatedCount($count);
            $this->addError('cable', __('connections.series_busy'));

            return;
        }

        $this->rememberCable($rows[0]['from']);
        $this->closeCable();
        $this->dispatch('toast', type: 'success', message: trans_choice('connections.series_created', count($pairs), ['count' => count($pairs)]));
    }

    /**
     * Label and notes are left out: they belong to one cable only.
     */
    private function rememberCable(NetworkInterface $from): void
    {
        $this->lastCable = $this->only(['cableLengthM', 'color', 'establishedAt', 'selectedTagIds']);
        $this->lastTypes[$from->media->value ?? ''] = $this->cableType;
    }

    /**
     * @return list<array{from: NetworkInterface, to: NetworkInterface, problem: string|null, possible: bool}>
     */
    private function series(): array
    {
        $a = NetworkInterface::query()->find($this->fromId);
        $b = NetworkInterface::query()->find($this->toId);

        return $a !== null && $b !== null ? app(SeriesPlan::class)->rows($a, $b) : [];
    }

    /**
     * What the dialog is about: the two ends, and why they do not match.
     *
     * @return array{from: string, to: string, problem: string|null, max: int, rows: list<array{id: int, from: string, to: string, problem: string|null, possible: bool}>}|null
     */
    private function dialog(PortCompatibility $rules): ?array
    {
        $ends = $this->connectionId !== null
            ? Connection::query()->whereKey($this->connectionId)->first(['from_interface_id', 'to_interface_id'])?->only(['from_interface_id', 'to_interface_id'])
            : [$this->fromId, $this->toId];
        $ends = array_values($ends ?? []);
        $ports = NetworkInterface::query()->with('equipment:id,name')->findMany($ends)->keyBy('id');
        $a = $ports->get($ends[0] ?? 0);
        $b = $ports->get($ends[1] ?? 0);
        if ($a === null || $b === null) {
            return null;
        }
        $name = fn (NetworkInterface $if): string => ($if->equipment->name ?? '?').' · '.$if->name.($if->isRear() ? ' (rear)' : '');

        $rows = $this->connectionId === null ? $this->series() : [];

        return [
            'from' => $name($a),
            'to' => $name($b),
            'problem' => $this->connectionId === null ? $rules->problem($a, $b) : null,
            'max' => count($rows),
            'rows' => $this->count > 1 ? array_map(
                fn (array $row): array => ['id' => $row['from']->id, 'from' => $row['from']->name, 'to' => $row['to']->name, 'problem' => $row['problem'], 'possible' => $row['possible']],
                array_slice($rows, 0, $this->count),
            ) : [],
        ];
    }

    public function render(BenchData $bench, PortCompatibility $rules): View
    {
        $this->authorize('viewAny', Connection::class);

        $places = $bench->places();
        // The customer may have been switched, or the place deleted.
        if (! $bench->exists($this->a)) {
            $this->a = array_values($places)[0][0]['token'] ?? '';
        }
        if ($this->b !== '' && ! $bench->exists($this->b)) {
            $this->b = '';
        }

        $sides = ['a' => $bench->panels($this->a)];
        if ($this->b !== '') {
            $sides['b'] = $bench->panels($this->b, array_column($sides['a']['panels'], 'id'));
        }

        $ports = collect($sides)->pluck('panels')->flatten(1)->pluck('columns')->flatten(2)->pluck('id')->all();
        $cables = $bench->cables($ports);

        $busy = [];
        foreach ($cables as $cable) {
            foreach ($cable['ends'] as $i => $end) {
                $busy[$end['port']] = ['color' => $cable['color'], 'to' => $cable['ends'][1 - $i]];
            }
        }

        return view('livewire.connections.bench', [
            'places' => $places,
            'sides' => $sides,
            'cables' => $cables,
            'busy' => $busy,
            'canConnect' => Gate::allows('create', Connection::class),
            'dialog' => $this->dialog($rules),
            'colorPresets' => CableColors::presets(),
            'allTags' => Tag::query()->orderBy('name')->get(),
        ]);
    }
}
