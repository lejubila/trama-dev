<?php

declare(strict_types=1);

namespace App\Livewire\Connections;

use App\Enums\EquipmentType;
use App\Livewire\Connections\Concerns\PatchesPorts;
use App\Models\Connection;
use App\Models\Equipment;
use App\Services\Connections\BenchData;
use App\Services\Connections\PortCompatibility;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Locked;
use Livewire\Attributes\On;
use Livewire\Component;

/**
 * The ports of two devices picked on the topology, to cable them.
 */
class LinkDevices extends Component
{
    use PatchesPorts;

    /** @var list<int> */
    #[Locked]
    public array $devices = [];

    #[On('link-devices')]
    public function open(int $from, int $to): void
    {
        $this->authorize('create', Connection::class);

        $found = Equipment::query()->where('type', '!=', EquipmentType::VirtualMachine->value)->findMany([$from, $to]);
        if ($found->count() < 2) {
            return;
        }

        $this->closeCable();
        $this->devices = [$from, $to];
    }

    public function close(): void
    {
        $this->closeCable();
        $this->devices = [];
    }

    public function render(BenchData $bench, PortCompatibility $rules): View
    {
        $sides = [];
        foreach ($this->devices as $i => $id) {
            $sides[['a', 'b'][$i]] = $bench->device($id);
        }

        return view('livewire.connections.link-devices', $this->board($sides, $bench, $rules));
    }
}
