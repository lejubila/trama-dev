<?php

declare(strict_types=1);

namespace App\Livewire\Connections;

use App\Models\Connection;
use App\Models\Equipment;
use App\Services\Connections\BenchData;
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

    public function render(BenchData $bench): View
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
        ]);
    }
}
