<?php

declare(strict_types=1);

namespace App\Livewire\Connections;

use App\Livewire\Connections\Concerns\PatchesPorts;
use App\Models\Connection;
use App\Models\Equipment;
use App\Services\Connections\BenchData;
use App\Services\Connections\PortCompatibility;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Url;
use Livewire\Component;

/**
 * Patching bench: the ports of one or two racks or rooms, and their cables.
 */
#[Layout('layouts.app')]
class Bench extends Component
{
    use PatchesPorts;

    /** Place on each side, as a BenchData token. */
    #[Url(except: '')]
    public string $a = '';

    #[Url(except: '')]
    public string $b = '';

    /** Device to bring into view when the page opens. */
    #[Url(as: 'equipment', except: null)]
    public ?int $equipmentId = null;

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

        return view('livewire.connections.bench', [
            'places' => $places,
            ...$this->board($sides, $bench, $rules),
        ]);
    }
}
