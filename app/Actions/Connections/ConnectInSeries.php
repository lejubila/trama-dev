<?php

declare(strict_types=1);

namespace App\Actions\Connections;

use App\Models\NetworkInterface;
use App\Services\ConnectionService;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * Creates several cables in one go: all of them, or none if a port turns out
 * to be in use.
 */
class ConnectInSeries
{
    public function __construct(private readonly ConnectionService $connections) {}

    /**
     * @param  list<array{from: NetworkInterface, to: NetworkInterface, label: string|null}>  $pairs
     * @param  array<string, mixed>  $cable  data shared by every cable
     * @param  array<int, int|string>  $tagIds
     *
     * @throws InvalidArgumentException
     */
    public function execute(array $pairs, array $cable, array $tagIds = []): void
    {
        DB::transaction(function () use ($pairs, $cable, $tagIds): void {
            // All at once and in order: two overlapping series would otherwise
            // end up waiting for each other.
            $this->connections->lockPorts(...array_merge(...array_map(
                fn (array $pair): array => [$pair['from']->id, $pair['to']->id],
                $pairs,
            )));

            foreach ($pairs as $pair) {
                $this->connections->connect($pair['from'], $pair['to'], ['cable_label' => $pair['label']] + $cable)
                    ->tags()->sync($tagIds);
            }
        });
    }
}
