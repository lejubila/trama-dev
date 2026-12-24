<?php

declare(strict_types=1);

namespace App\Services\Connections;

use App\Enums\ConnectionStatus;
use App\Enums\EquipmentType;
use App\Enums\InterfaceMedia;
use App\Enums\InterfaceVlanMode;
use App\Models\Connection;
use App\Models\Equipment;
use App\Models\NetworkInterface;
use App\Models\Rack;
use App\Models\Room;
use App\Support\CableColors;
use App\Support\PortLabels;
use App\Support\VlanList;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/**
 * What the patching bench draws: the devices of a place with their ports,
 * and the cables plugged into them. A place is written as a short token, so
 * it fits in the URL: "rack-3", "room-7" (its racks and what stands outside
 * them) or "none" (devices without a position).
 *
 * @phpstan-type Place array{token: string, name: string}
 * @phpstan-type Port array{id: int, name: string, label: string, kind: string, fiber: bool, rear: bool, ip: string|null, vlan: string|null}
 * @phpstan-type Panel array{id: int, name: string, type: string, rack: string|null, room: string|null, columns: list<list<Port>>}
 * @phpstan-type End array{port: int, name: string, device: string|null, place: string|null, placeName: string|null, room: string|null, ip: string|null}
 * @phpstan-type Cable array{id: int, type: string, label: string|null, length: string|null, color: string, ends: array{End, End}}
 */
class BenchData
{
    public const UNPLACED = 'none';

    /** Colour of a cable that has none of its own. */
    private const DEFAULT_COLOR = '#64748B';

    /** What describes the two ends of a cable. */
    private const ENDS = ['fromInterface.equipment.rack.room', 'fromInterface.equipment.room', 'toInterface.equipment.rack.room', 'toInterface.equipment.room'];

    public function __construct(private readonly PortCompatibility $rules) {}

    /**
     * Every place of the customer, grouped by site and room.
     *
     * @return array<string, list<Place>>
     */
    public function places(): array
    {
        $rooms = Room::query()->with(['site:id,name', 'racks' => fn ($q) => $q->orderBy('name')])->get()
            ->sortBy(fn (Room $room): string => $room->site?->name.' '.$room->name, SORT_NATURAL | SORT_FLAG_CASE);

        $places = [];
        foreach ($rooms as $room) {
            $places["{$room->site?->name} — {$room->name}"] = [
                ['token' => "room-{$room->getKey()}", 'name' => __('connections.bench_whole_room', ['room' => $room->name])],
                ...$room->racks->map(fn (Rack $rack): array => ['token' => "rack-{$rack->getKey()}", 'name' => $rack->name])->values()->all(),
            ];
        }

        if ($this->devicesIn(self::UNPLACED)?->exists()) {
            $places[__('connections.bench_unplaced')] = [['token' => self::UNPLACED, 'name' => __('connections.bench_unplaced')]];
        }

        return $places;
    }

    public function placeOf(Equipment $equipment): string
    {
        return match (true) {
            $equipment->rack_id !== null => "rack-{$equipment->rack_id}",
            $equipment->room_id !== null => "room-{$equipment->room_id}",
            default => self::UNPLACED,
        };
    }

    /** Through the rack first: the room stored on a racked device may lag behind. */
    private function roomOf(Equipment $equipment): ?Room
    {
        return $equipment->rack->room ?? $equipment->room;
    }

    /**
     * Devices of a place, as they are met from the top of each rack down,
     * then the ones outside a rack.
     *
     * @param  list<int>  $except  devices already drawn on the other side
     * @return array{panels: list<Panel>, portless: list<string>}
     */
    public function panels(string $place, array $except = []): array
    {
        return $this->draw($this->devicesIn($place)?->whereKeyNot($except));
    }

    /**
     * One device on its own.
     *
     * @return array{panels: list<Panel>, portless: list<string>}
     */
    public function device(int $id): array
    {
        return $this->draw($this->cabledDevices()->whereKey($id));
    }

    /**
     * @param  Builder<Equipment>|null  $query
     * @return array{panels: list<Panel>, portless: list<string>}
     */
    private function draw(?Builder $query): array
    {
        $devices = $query
            ?->with([
                'rack:id,name,room_id',
                'rack.room:id,name',
                'room:id,name',
                'interfaces' => fn ($q) => $q->cableable(),
            ])
            ->get()
            ->sort(fn (Equipment $a, Equipment $b): int => $this->position($a) <=> $this->position($b) ?: strnatcasecmp($a->name, $b->name))
            ?? collect();

        [$cabled, $portless] = $devices->partition(fn (Equipment $e): bool => $e->interfaces->isNotEmpty());

        return [
            'panels' => $cabled->map(fn (Equipment $e): array => [
                'id' => (int) $e->getKey(),
                'name' => $e->name,
                'type' => $e->type?->label() ?? '',
                'rack' => $e->rack?->name,
                'room' => $this->roomOf($e)?->name,
                'columns' => $this->columns($e->interfaces, $e),
            ])->values()->all(),
            'portless' => $portless->map(fn (Equipment $e): string => $e->name)->values()->all(),
        ];
    }

    /**
     * Active cables with at least one end among the given ports.
     *
     * @param  list<int>  $portIds
     * @return list<Cable>
     */
    public function cables(array $portIds): array
    {
        return Connection::query()
            ->where('status', ConnectionStatus::Active->value)
            ->where(fn (Builder $q) => $q->whereIn('from_interface_id', $portIds)->orWhereIn('to_interface_id', $portIds))
            ->with(self::ENDS)
            ->orderBy('id')
            ->get()
            ->map(fn (Connection $c): array => $this->cable($c))
            ->values()
            ->all();
    }

    /**
     * Active cables that follow one another, each turned so that its second
     * end is where the next one goes on.
     *
     * @param  list<int>  $ids
     * @return list<Cable>
     */
    public function path(array $ids): array
    {
        $found = Connection::query()
            ->where('status', ConnectionStatus::Active->value)
            ->with(self::ENDS)
            ->findMany($ids)
            ->keyBy('id');
        $cables = array_values(array_filter(array_map(fn (int $id): ?Connection => $found->get($id), $ids)));
        $devices = fn (Connection $c): array => [$c->fromInterface?->equipment_id, $c->toInterface?->equipment_id];

        $path = [];
        foreach ($cables as $i => $c) {
            [$from, $to] = $devices($c);
            $next = $cables[$i + 1] ?? null;
            $previous = $cables[$i - 1] ?? null;
            $turned = $next !== null
                ? ! in_array($to, $devices($next), true) && in_array($from, $devices($next), true)
                : $previous !== null && ! in_array($from, $devices($previous), true) && in_array($to, $devices($previous), true);

            $cable = $this->cable($c);
            if ($turned) {
                $cable['ends'] = [$cable['ends'][1], $cable['ends'][0]];
            }
            $path[] = $cable;
        }

        return $path;
    }

    /**
     * @return Cable
     */
    private function cable(Connection $c): array
    {
        return [
            'id' => (int) $c->getKey(),
            'type' => $c->cable_type,
            'label' => $c->cable_label,
            'length' => $c->cable_length_m !== null ? (string) (float) $c->cable_length_m : null,
            // Goes into a style attribute, and the API accepts any text.
            'color' => preg_match(CableColors::HEX_REGEX, (string) $c->color) === 1 ? (string) $c->color : self::DEFAULT_COLOR,
            'ends' => [
                $this->end($c->from_interface_id, $c->fromInterface),
                $this->end($c->to_interface_id, $c->toInterface),
            ],
        ];
    }

    /**
     * Virtual machines have no ports a cable could go into.
     *
     * @return Builder<Equipment>
     */
    private function cabledDevices(): Builder
    {
        return Equipment::query()->where('type', '!=', EquipmentType::VirtualMachine->value);
    }

    /**
     * Devices of a place; null if it does not exist for this customer.
     *
     * @return Builder<Equipment>|null
     */
    private function devicesIn(string $place): ?Builder
    {
        $devices = $this->cabledDevices();

        if ($place === self::UNPLACED) {
            return $devices->whereNull('rack_id')->whereNull('room_id');
        }
        if (preg_match('/^(rack|room)-(\d{1,18})$/', $place, $m) !== 1) {
            return null;
        }

        $id = (int) $m[2];
        if ($m[1] === 'rack') {
            return Rack::query()->whereKey($id)->exists() ? $devices->where('rack_id', $id) : null;
        }

        // Through the rack first: the room stored on a racked device may lag behind.
        return Room::query()->whereKey($id)->exists()
            ? $devices->where(fn (Builder $q) => $q
                ->whereHas('rack', fn (Builder $rack) => $rack->where('room_id', $id))
                ->orWhere(fn (Builder $free) => $free->whereNull('rack_id')->where('room_id', $id)))
            : null;
    }

    public function exists(string $place): bool
    {
        return $this->devicesIn($place) !== null;
    }

    /**
     * @return array{int, string, int, int}
     */
    private function position(Equipment $e): array
    {
        return [
            $e->rack_id === null ? 1 : 0,
            mb_strtolower($e->rack->name ?? ''),
            $e->on_top ? 0 : 1,
            // Units are stored from the bottom whatever the rack's numbering.
            -($e->position_u_start ?? 0),
        ];
    }

    /**
     * One column per port; a keystone port is a column of two, front over rear.
     *
     * @param  Collection<int, NetworkInterface>  $interfaces
     * @return list<list<Port>>
     */
    private function columns(Collection $interfaces, Equipment $device): array
    {
        /** @var list<string> $names */
        $names = $interfaces->pluck('name')->unique()->values()->all();
        $labels = PortLabels::shorten($names);
        $port = fn (NetworkInterface $if): array => [
            'id' => (int) $if->getKey(),
            'name' => $if->name,
            'label' => $labels[$if->name],
            'kind' => $this->rules->kind($if),
            'fiber' => $if->media === InterfaceMedia::Fiber,
            'rear' => $if->isRear(),
            'ip' => $this->ip($if, $device),
            'vlan' => $this->vlan($if),
        ];

        $byId = $interfaces->keyBy('id');
        $sorted = $interfaces->sort(PortLabels::comparePorts(...));

        $columns = [];
        foreach ($sorted as $if) {
            $pair = $if->paired_interface_id !== null ? $byId->get($if->paired_interface_id) : null;
            if ($pair === null) {
                $columns[] = [$port($if)];
            } elseif (! $if->isRear()) {
                $columns[] = [$port($if), $port($pair)];
            }
        }

        return $columns;
    }

    /**
     * @return End
     */
    private function end(int $portId, ?NetworkInterface $port): array
    {
        $device = $port?->equipment;

        return [
            'port' => $portId,
            'name' => $port === null ? '' : $port->name.($port->isRear() ? ' (rear)' : ''),
            'device' => $device?->name,
            'place' => $device !== null ? $this->placeOf($device) : null,
            'placeName' => $device !== null ? $device->rack->name ?? $device->room->name ?? __('connections.bench_unplaced') : null,
            'room' => $device !== null ? $this->roomOf($device)?->name : null,
            'ip' => $this->ip($port, $device),
        ];
    }

    /** Address of the port, then the device's management address if it differs. */
    private function ip(?NetworkInterface $port, ?Equipment $device): ?string
    {
        $ips = array_unique(array_filter([$port?->ip_address, $device?->management_ip], fn ($ip): bool => is_string($ip) && $ip !== ''));

        return $ips === [] ? null : 'IP '.implode(' / ', $ips);
    }

    /** "VLAN access 10", "VLAN trunk 1 (10-20, 30)"; nothing without a VLAN mode. */
    private function vlan(NetworkInterface $port): ?string
    {
        $mode = $port->vlan_mode;
        if ($mode === null || $mode === InterfaceVlanMode::None) {
            return null;
        }

        $text = 'VLAN '.$mode->value.($port->vlan_default !== null ? ' '.$port->vlan_default : '');
        $allowed = is_array($port->vlans_allowed) ? $port->vlans_allowed : [];
        if ($allowed !== [] && in_array($mode, [InterfaceVlanMode::Trunk, InterfaceVlanMode::Hybrid], true)) {
            $text .= ' ('.VlanList::format($allowed).')';
        }

        return $text;
    }

    /**
     * What a port says when pointed at or chosen: where it is, its address
     * and where its cable goes.
     *
     * @param  Panel  $panel
     * @param  Port  $port
     * @param  array{color: string, to: End}|null  $cable
     */
    public static function portTitle(array $panel, array $port, ?array $cable): string
    {
        $here = $panel['name'].' · '.$port['name'].($port['rear'] ? ' (rear)' : '').($port['ip'] !== null ? " ({$port['ip']})" : '')
            .($port['vlan'] !== null ? " ({$port['vlan']})" : '');
        if ($cable === null) {
            return $here.' — '.__('connections.bench_free');
        }

        $to = $cable['to'];
        $there = ($to['device'] ?? '?').' · '.$to['name'].($to['ip'] !== null ? " ({$to['ip']})" : '');

        return $here.' — '.__('connections.bench_goes_to', ['port' => $there])
            .($to['room'] !== null ? ' '.__('connections.bench_in_room', ['room' => $to['room']]) : '');
    }
}
