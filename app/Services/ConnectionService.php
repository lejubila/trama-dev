<?php

declare(strict_types=1);

namespace App\Services;

use App\Enums\ConnectionStatus;
use App\Models\Connection;
use App\Models\NetworkInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

class ConnectionService
{
    /**
     * Wire two interfaces with a cable. Validates:
     *  - same tenant on both endpoints
     *  - distinct interfaces (no self-connection)
     *  - both currently free of an active connection
     *
     * The DB-level partial unique indexes (connections_{from,to}_active_unique)
     * only back up part of the third check: they miss a port used as "from" in
     * one cable and as "to" in another, hence the lock on the two ports.
     *
     * @param  array{cable_type: string, cable_length_m?: float|null, cable_label?: string|null, color?: string|null, notes?: string|null, established_at?: string|null}  $cable
     */
    public function connect(NetworkInterface $a, NetworkInterface $b, array $cable): Connection
    {
        if ($a->getKey() === $b->getKey()) {
            throw new InvalidArgumentException(__('connections.err_self'));
        }

        if ($a->tenant_id !== $b->tenant_id) {
            throw new InvalidArgumentException(__('connections.err_tenants'));
        }

        return DB::transaction(function () use ($a, $b, $cable): Connection {
            $this->lockPorts($a->getKey(), $b->getKey());

            if ($a->activeConnection() !== null || $b->activeConnection() !== null) {
                throw new InvalidArgumentException(__('connections.err_busy'));
            }

            return Connection::create([
                'tenant_id' => $a->tenant_id,
                'from_interface_id' => $a->getKey(),
                'to_interface_id' => $b->getKey(),
                'cable_type' => $cable['cable_type'],
                'cable_length_m' => $cable['cable_length_m'] ?? null,
                'cable_label' => $cable['cable_label'] ?? null,
                'color' => $cable['color'] ?? null,
                'status' => ConnectionStatus::Active,
                'notes' => $cable['notes'] ?? null,
                'established_at' => $cable['established_at'] ?? null,
            ]);
        });
    }

    /**
     * Change a cable's data or status. A cable becoming active again takes
     * its two ports back, so they must still be free.
     *
     * @param  array<string, mixed>  $attributes
     */
    public function update(Connection $connection, array $attributes): void
    {
        DB::transaction(function () use ($connection, $attributes): void {
            $connection->fill($attributes);

            if ($connection->isDirty('status') && $connection->status === ConnectionStatus::Active) {
                $ports = [$connection->from_interface_id, $connection->to_interface_id];
                $this->lockPorts(...$ports);

                $busy = Connection::query()
                    ->whereKeyNot($connection->getKey())
                    ->where('status', ConnectionStatus::Active->value)
                    ->where(fn (Builder $q) => $q->whereIn('from_interface_id', $ports)->orWhereIn('to_interface_id', $ports))
                    ->exists();
                if ($busy) {
                    throw new InvalidArgumentException(__('connections.err_busy'));
                }
            }

            $connection->save();
        });
    }

    /**
     * Only inside a transaction. Always in the same order: the second of two users cabling the same port
     * waits here, then finds it busy.
     */
    public function lockPorts(int ...$ids): void
    {
        NetworkInterface::query()->withoutGlobalScopes()
            ->whereKey($ids)
            ->orderBy('id')
            ->lockForUpdate()
            ->pluck('id');
    }
}
