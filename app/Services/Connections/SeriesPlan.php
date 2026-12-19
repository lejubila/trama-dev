<?php

declare(strict_types=1);

namespace App\Services\Connections;

use App\Enums\ConnectionStatus;
use App\Models\Connection;
use App\Models\NetworkInterface;
use App\Support\PortLabels;
use Illuminate\Database\Eloquent\Builder;

/**
 * Pairs the ports that follow two given ones, as the bench draws them:
 * p1 → 01, p2 → 02… A port in use keeps its row, marked, so that the ones
 * after it stay aligned.
 *
 * @phpstan-type Row array{from: NetworkInterface, to: NetworkInterface, problem: string|null, possible: bool}
 */
class SeriesPlan
{
    public const MAX = 100;

    public const BUSY = 'busy';

    /** Port already in a row above: the two ends are on the same device. */
    public const REPEATED = 'repeated';

    public function __construct(private readonly PortCompatibility $rules) {}

    /**
     * Every row that fits; the caller takes as many as it needs.
     *
     * @return list<Row>
     */
    public function rows(NetworkInterface $a, NetworkInterface $b): array
    {
        $from = $this->following($a);
        $to = $this->following($b);
        $length = min(count($from), count($to), self::MAX);
        $busy = $this->busy([...array_column($from, 'id'), ...array_column($to, 'id')]);

        $rows = [];
        $seen = [];
        for ($i = 0; $i < $length; $i++) {
            [$x, $y] = [$from[$i], $to[$i]];
            $blocked = match (true) {
                isset($busy[$x->id]) || isset($busy[$y->id]) => self::BUSY,
                $x->id === $y->id || isset($seen[$x->id]) || isset($seen[$y->id]) => self::REPEATED,
                default => null,
            };
            $seen[$x->id] = $seen[$y->id] = true;
            $rows[] = ['from' => $x, 'to' => $y, 'problem' => $blocked ?? $this->rules->problem($x, $y), 'possible' => $blocked === null];
        }

        return $rows;
    }

    /**
     * The port and the ones after it on the same side of its device.
     *
     * @return list<NetworkInterface>
     */
    private function following(NetworkInterface $start): array
    {
        $ports = NetworkInterface::query()
            ->cableable()
            ->where('equipment_id', $start->equipment_id)
            ->get()
            ->filter(fn (NetworkInterface $if): bool => $if->isRear() === $start->isRear())
            ->sort(PortLabels::comparePorts(...))
            ->values()
            ->all();
        $position = array_search($start->id, array_column($ports, 'id'), true);

        return $position === false ? [] : array_slice($ports, $position, self::MAX);
    }

    /**
     * @param  list<int>  $ids
     * @return array<int, true>
     */
    private function busy(array $ids): array
    {
        return Connection::query()
            ->where('status', ConnectionStatus::Active->value)
            ->where(fn (Builder $q) => $q->whereIn('from_interface_id', $ids)->orWhereIn('to_interface_id', $ids))
            ->get(['from_interface_id', 'to_interface_id'])
            ->flatMap(fn (Connection $c): array => [$c->from_interface_id, $c->to_interface_id])
            ->mapWithKeys(fn (int $id): array => [$id => true])
            ->all();
    }
}
