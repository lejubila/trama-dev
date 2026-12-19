<?php

declare(strict_types=1);

namespace App\Livewire\Connections;

use App\Livewire\Connections\Concerns\PatchesPorts;
use App\Services\Connections\BenchData;
use App\Services\Connections\PortCompatibility;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Locked;
use Livewire\Attributes\On;
use Livewire\Component;

/**
 * The cable behind a line picked on the topology. With the patch panels
 * hidden a line stands for several cables: all of them, in path order.
 */
class CableCard extends Component
{
    use PatchesPorts;

    /** @var list<int> */
    #[Locked]
    public array $cables = [];

    /**
     * @param  array<int, int|string>  $ids
     */
    #[On('cable-clicked')]
    public function open(array $ids): void
    {
        $this->closeCable();
        $this->cables = array_values(array_map(intval(...), $ids));
    }

    public function close(): void
    {
        $this->closeCable();
        $this->cables = [];
    }

    public function render(BenchData $bench, PortCompatibility $rules): View
    {
        return view('livewire.connections.cable-card', [
            ...$this->board([], $bench, $rules),
            'path' => $this->cables === [] ? [] : $bench->path($this->cables),
        ]);
    }
}
