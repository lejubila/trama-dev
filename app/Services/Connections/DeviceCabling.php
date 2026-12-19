<?php

declare(strict_types=1);

namespace App\Services\Connections;

use App\Enums\ConnectionStatus;
use App\Enums\InterfaceSide;
use App\Models\Connection;
use App\Models\Equipment;
use App\Models\NetworkInterface;
use App\Support\PortLabels;
use Illuminate\Support\Collection;

/**
 * Ports of one device and what is plugged into them, for the device page and
 * the slide-over drawer.
 */
class DeviceCabling
{
    /**
     * Sorted by number. The two halves of a keystone port count as one: the
     * front, with the rear in its `paired` relation.
     *
     * @return Collection<int, NetworkInterface>
     */
    public function ports(Equipment $equipment): Collection
    {
        return $equipment->interfaces()
            ->with(['paired', 'backedBy.equipment'])
            ->where(function ($q): void {
                $q->whereNull('side')->orWhere('side', InterfaceSide::Front->value);
            })
            ->get()
            ->sort(PortLabels::comparePorts(...))
            ->values();
    }

    /**
     * Every cable of the device, decommissioned ones included, newest first.
     *
     * @return Collection<int, Connection>
     */
    public function connections(Equipment $equipment): Collection
    {
        $ports = $equipment->interfaces()->pluck('id');

        return Connection::query()
            ->with(['fromInterface.equipment', 'toInterface.equipment', 'tags'])
            ->where(function ($q) use ($ports): void {
                $q->whereIn('from_interface_id', $ports)->orWhereIn('to_interface_id', $ports);
            })
            ->orderByDesc('id')
            ->get();
    }

    /**
     * Active cables by port, so a list of ports needs no query per row.
     *
     * @param  Collection<int, Connection>  $connections
     * @return array<int, Connection>
     */
    public function activeByPort(Collection $connections): array
    {
        $byPort = [];
        foreach ($connections as $c) {
            if ($c->status === ConnectionStatus::Active) {
                $byPort[$c->from_interface_id] = $c;
                $byPort[$c->to_interface_id] = $c;
            }
        }

        return $byPort;
    }
}
