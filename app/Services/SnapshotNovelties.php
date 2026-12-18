<?php

declare(strict_types=1);

namespace App\Services;

use App\Enums\EquipmentType;
use App\Models\Connection;
use App\Models\Equipment;
use App\Models\TopologySnapshot;
use App\Models\VpnRemoteAccess;
use App\Models\VpnRemoteAccessClient;
use App\Models\VpnSiteToSite;
use App\Models\WifiAssociation;
use App\Models\WifiNetwork;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;
use Throwable;

/**
 * Live graph of a reopened snapshot, aware of what was added after the save:
 * new elements are flagged `isNew`, can be left out, or brought in even when
 * the filters stored with the snapshot would exclude them.
 */
class SnapshotNovelties
{
    private const COMPOUNDS = ['rack', 'room', 'site', 'host'];

    public function __construct(private readonly TopologyService $topology) {}

    /**
     * When the snapshot's content was captured. `savedAt` is missing from
     * older snapshots: their creation date is the best approximation.
     */
    public static function since(TopologySnapshot $snapshot): CarbonInterface
    {
        $savedAt = $snapshot->view_state['savedAt'] ?? null;
        if (is_string($savedAt) && $savedAt !== '') {
            try {
                $at = new Carbon($savedAt);
                $at->setTimezone(config('app.timezone'));

                return $at;
            } catch (Throwable) {
                // Unreadable value: fall through.
            }
        }

        return $snapshot->created_at ?? Carbon::now();
    }

    /**
     * @param  array<string, mixed>  $filters  named arguments of TopologyService::buildGraph()
     * @return array{
     *   nodes: list<array<string, mixed>>,
     *   edges: list<array<string, mixed>>,
     *   novelties: array{devices: int, connections: int, networks: int, outsideDevices: int, outsideConnections: int},
     * }
     */
    public function graph(TopologySnapshot $snapshot, array $filters, bool $hideNew = false, bool $beyondFilters = false): array
    {
        $since = self::since($snapshot);
        $positions = $snapshot->view_state['nodePositions'] ?? [];
        $known = is_array($positions) ? $positions : [];

        /** @var array<string, true> $newNodes */
        $newNodes = [];
        foreach ([
            'eq-' => Equipment::class,
            'wifi-' => WifiNetwork::class,
            'vpn-ra-' => VpnRemoteAccess::class,
            'vpn-stos-' => VpnSiteToSite::class,
        ] as $prefix => $model) {
            foreach ($this->createdAfter($model, $since) as $id) {
                // Drawn in the snapshot = not new, whatever the dates say
                // (an old snapshot may have been overwritten since).
                if (! isset($known[$prefix.$id])) {
                    $newNodes[$prefix.$id] = true;
                }
            }
        }

        $newConnections = array_fill_keys($this->createdAfter(Connection::class, $since), true);
        $newLinks = [];
        foreach (['wifi-as-' => WifiAssociation::class, 'vpn-ra-cli-' => VpnRemoteAccessClient::class] as $prefix => $model) {
            foreach ($this->createdAfter($model, $since) as $id) {
                $newLinks[$prefix.$id] = true;
            }
        }

        $graph = $this->topology->buildGraph(...$filters);
        $outside = $this->outside($graph, $newNodes, $newConnections, $filters);

        if ($beyondFilters && ! $hideNew && ($outside['devices'] !== [] || $outside['connections'] !== [])) {
            $graph = $this->topology->buildGraph(
                ...$filters,
                forceEquipmentIds: array_values(array_unique([...$outside['devices'], ...$outside['endpoints']])),
                forceConnectionIds: array_keys($newConnections),
            );
        }

        $count = ['devices' => 0, 'connections' => 0, 'networks' => 0];
        foreach ($graph['nodes'] as &$node) {
            if (isset($newNodes[$node['data']['id']])) {
                $node['data']['isNew'] = true;
                $count[str_starts_with($node['data']['id'], 'eq-') ? 'devices' : 'networks']++;
            }
        }
        unset($node);

        foreach ($graph['edges'] as &$edge) {
            $data = $edge['data'];
            $isNewCable = array_intersect_key(array_flip($this->connectionIds($data)), $newConnections) !== [];
            if ($isNewCable) {
                $count['connections']++;
            }
            if ($isNewCable || isset($newLinks[$data['id']]) || isset($newNodes[$data['source']]) || isset($newNodes[$data['target']])) {
                $edge['data']['isNew'] = true;
            }
        }
        unset($edge);

        if ($hideNew) {
            $graph = $this->withoutNew($graph);
        }

        return [
            'nodes' => $graph['nodes'],
            'edges' => $graph['edges'],
            'novelties' => [
                ...$count,
                'outsideDevices' => count($outside['devices']),
                'outsideConnections' => count($outside['connections']),
            ],
        ];
    }

    /**
     * @param  class-string<Model>  $model
     * @return list<int>
     */
    private function createdAfter(string $model, CarbonInterface $since): array
    {
        return $model::query()->where('created_at', '>', $since)->pluck('id')->map(fn ($id) => (int) $id)->values()->all();
    }

    /**
     * New devices and cables that exist but the filters keep off the graph.
     * Devices hidden on purpose, and patch panels while they're collapsed,
     * aren't "missing".
     *
     * @param  array{nodes: list<array<string, mixed>>, edges: list<array<string, mixed>>}  $graph
     * @param  array<string, true>  $newNodes
     * @param  array<int, true>  $newConnections
     * @param  array<string, mixed>  $filters
     * @return array{devices: list<int>, connections: list<int>, endpoints: list<int>}
     */
    private function outside(array $graph, array $newNodes, array $newConnections, array $filters): array
    {
        $collapsed = (bool) ($filters['hidePatchPanels'] ?? false);
        $drawable = fn () => Equipment::query()
            ->when(! ($filters['includeHidden'] ?? false), fn ($q) => $q->where('hidden_in_topology', false))
            ->when($collapsed, fn ($q) => $q->whereNotIn('type', [EquipmentType::PatchPanel->value, EquipmentType::WallOutlet->value]));

        $onGraph = array_fill_keys(array_map(fn (array $n): string => (string) $n['data']['id'], $graph['nodes']), true);
        $missing = [];
        foreach (array_keys($newNodes) as $nodeId) {
            if (str_starts_with($nodeId, 'eq-') && ! isset($onGraph[$nodeId])) {
                $missing[] = (int) substr($nodeId, 3);
            }
        }
        $devices = $missing !== [] ? $drawable()->whereIn('id', $missing)->pluck('id')->all() : [];

        $drawn = [];
        foreach ($graph['edges'] as $edge) {
            foreach ($this->connectionIds($edge['data']) as $id) {
                $drawn[$id] = true;
            }
        }
        $connections = [];
        $endpoints = [];
        // With patch panels collapsed several cables become one line: a
        // cable without its own edge isn't necessarily filtered out.
        $candidates = $collapsed ? [] : array_keys(array_diff_key($newConnections, $drawn));
        if ($candidates !== []) {
            $rows = Connection::query()->with(['fromInterface', 'toInterface'])
                ->where('status', 'active')->whereIn('id', $candidates)->get();
            $ends = $rows->flatMap(fn (Connection $c) => [$c->fromInterface?->equipment_id, $c->toInterface?->equipment_id])->filter()->unique();
            $ok = array_fill_keys($drawable()->whereIn('id', $ends->all())->pluck('id')->all(), true);
            foreach ($rows as $c) {
                $a = $c->fromInterface?->equipment_id;
                $b = $c->toInterface?->equipment_id;
                if ($a !== null && $b !== null && isset($ok[$a], $ok[$b])) {
                    $connections[] = (int) $c->id;
                    array_push($endpoints, (int) $a, (int) $b);
                }
            }
        }

        return [
            'devices' => array_values(array_map('intval', $devices)),
            'connections' => $connections,
            'endpoints' => array_values(array_unique($endpoints)),
        ];
    }

    /**
     * Connections drawn by an edge: one for a cable, several for a line
     * collapsed through patch panels, none for Wi-Fi / VPN / vNIC links.
     *
     * @param  array<string, mixed>  $edge
     * @return list<int>
     */
    private function connectionIds(array $edge): array
    {
        if (isset($edge['connectionIds'])) {
            return $edge['connectionIds'];
        }

        return preg_match('/^cn-(\d+)$/', (string) $edge['id'], $m) === 1 ? [(int) $m[1]] : [];
    }

    /**
     * @param  array{nodes: list<array<string, mixed>>, edges: list<array<string, mixed>>}  $graph
     * @return array{nodes: list<array<string, mixed>>, edges: list<array<string, mixed>>}
     */
    private function withoutNew(array $graph): array
    {
        $isOld = fn (array $el): bool => ! ($el['data']['isNew'] ?? false);
        $nodes = array_values(array_filter($graph['nodes'], $isOld));

        // Groups left empty go too, from the innermost outwards.
        do {
            $before = count($nodes);
            $parents = array_filter(array_map(fn (array $n) => $n['data']['parent'] ?? null, $nodes));
            $nodes = array_values(array_filter($nodes, fn (array $n): bool => ! in_array($n['data']['kind'] ?? null, self::COMPOUNDS, true)
                || in_array($n['data']['id'], $parents, true)));
        } while (count($nodes) !== $before);

        return ['nodes' => $nodes, 'edges' => array_values(array_filter($graph['edges'], $isOld))];
    }
}
