<?php

declare(strict_types=1);

use App\Actions\Interfaces\CreateKeystonePair;
use App\Enums\ConnectionStatus;
use App\Enums\EquipmentType;
use App\Enums\UserRole;
use App\Livewire\Connections\Bench;
use App\Models\Connection;
use App\Models\Equipment;
use App\Models\NetworkInterface;
use App\Models\Rack;
use App\Models\Room;
use App\Models\Site;
use App\Models\Tag;
use App\Models\Tenant;
use App\Models\User;
use App\Services\Connections\BenchData;
use App\Services\ConnectionService;
use App\Support\PortLabels;
use App\Support\Tenancy\TenantContext;
use App\Support\VlanList;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;

afterEach(fn () => TenantContext::clear());

/** @return array{tenant: Tenant, room: Room, rack: Rack, sw: Equipment, pp: Equipment, outlet: Equipment} */
function benchScene(UserRole $role = UserRole::Admin): array
{
    $tenant = Tenant::factory()->create();
    /** @var User $user */
    $user = User::factory()->create(['role' => $role]);
    $user->tenants()->attach($tenant);
    actingAsInTenant($user, $tenant);

    $room = Room::factory()->create(['site_id' => Site::factory()->create()->getKey(), 'name' => 'CED']);
    $rack = Rack::factory()->create(['room_id' => $room->getKey(), 'name' => 'R1']);
    $device = fn (string $name, EquipmentType $type, array $extra) => Equipment::factory()->create(['name' => $name, 'type' => $type] + $extra);
    $sw = $device('SW', EquipmentType::Switch, ['rack_id' => $rack->getKey(), 'position_u_start' => 10]);
    $pp = $device('PP', EquipmentType::PatchPanel, ['rack_id' => $rack->getKey(), 'position_u_start' => 20]);
    $outlet = $device('WO', EquipmentType::WallOutlet, ['rack_id' => null, 'room_id' => $room->getKey()]);
    app(CreateKeystonePair::class)->execute($pp, ['name' => '1']);
    app(CreateKeystonePair::class)->execute($outlet, ['name' => 'A']);

    return compact('tenant', 'room', 'rack', 'sw', 'pp', 'outlet');
}

function benchPort(Equipment $on, string $name, array $extra = []): NetworkInterface
{
    return NetworkInterface::factory()->ethernet()->create(['equipment_id' => $on->getKey(), 'name' => $name, 'index' => 0] + $extra);
}

it('draws a rack from the top down, with ports in natural order', function (): void {
    $s = benchScene();
    foreach (['p10', 'p2', 'p1'] as $name) {
        benchPort($s['sw'], $name);
    }

    $panels = app(BenchData::class)->panels("rack-{$s['rack']->getKey()}")['panels'];

    expect(array_column($panels, 'name'))->toBe(['PP', 'SW'])
        ->and(array_map(fn ($c) => $c[0]['name'], $panels[1]['columns']))->toBe(['p1', 'p2', 'p10'])
        ->and($panels[0]['columns'])->toHaveCount(1)
        ->and(array_column($panels[0]['columns'][0], 'rear'))->toBe([false, true]);
});

it('leaves out what no cable can go into', function (): void {
    $s = benchScene();
    benchPort($s['sw'], 'p1');
    benchPort($s['sw'], 'p1.10', ['type' => 'virtual', 'media' => 'virtual']);
    benchPort($s['sw'], 'wlan0', ['type' => 'wireless', 'media' => 'wireless']);
    Equipment::factory()->create(['name' => 'Shelf', 'rack_id' => $s['rack']->getKey()]);
    $vm = Equipment::factory()->create(['name' => 'VM', 'type' => EquipmentType::VirtualMachine, 'rack_id' => null, 'room_id' => $s['room']->getKey()]);
    benchPort($vm, 'eth0');

    $room = app(BenchData::class)->panels("room-{$s['room']->getKey()}");

    expect(array_column($room['panels'], 'name'))->toBe(['PP', 'SW', 'WO'])
        ->and($room['panels'][1]['columns'])->toHaveCount(1)
        ->and($room['portless'])->toBe(['Shelf']);
});

it('shows a device once when the second side contains the first', function (): void {
    $s = benchScene();
    benchPort($s['sw'], 'p1');

    $sides = Livewire::test(Bench::class, ['a' => "rack-{$s['rack']->getKey()}", 'b' => "room-{$s['room']->getKey()}"])->viewData('sides');

    expect(array_column($sides['a']['panels'], 'name'))->toBe(['PP', 'SW'])
        ->and(array_column($sides['b']['panels'], 'name'))->toBe(['WO']);
});

it('shows where a cable goes, also outside the bench', function (): void {
    $s = benchScene();
    $port = benchPort($s['sw'], 'p1');
    $far = Equipment::factory()->create(['name' => 'FAR', 'rack_id' => null, 'room_id' => null]);
    $conn = app(ConnectionService::class)->connect($port, benchPort($far, 'eth0'), ['cable_type' => 'utp_cat6', 'color' => 'red;x:y', 'cable_length_m' => 2.5]);

    $bench = Livewire::test(Bench::class, ['a' => "rack-{$s['rack']->getKey()}"])->assertSee('FAR · eth0');
    $cable = $bench->viewData('cables')[0];

    expect($cable['ends'][1])->toMatchArray(['device' => 'FAR', 'name' => 'eth0', 'place' => 'none'])
        ->and($cable['length'])->toBe('2.5')
        ->and($cable['color'])->toBe('#64748B');

    $conn->update(['status' => 'decommissioned']);
    expect(Livewire::test(Bench::class, ['a' => "rack-{$s['rack']->getKey()}"])->viewData('cables'))->toBe([]);
});

it('shows the address and VLANs of a port and the address of the other end of its cable, never the management ones', function (): void {
    $s = benchScene();
    $s['sw']->update(['management_ip' => '10.0.0.2']);
    $far = Equipment::factory()->create(['name' => 'FW', 'rack_id' => null, 'management_ip' => '10.0.0.1']);
    app(ConnectionService::class)->connect(
        benchPort($s['sw'], 'p1', ['ip_address' => '192.168.1.2/24']),
        benchPort($far, 'eth0', ['ip_address' => '192.168.1.1/24']),
        ['cable_type' => 'utp_cat6'],
    );
    benchPort($s['sw'], 'p2', ['vlan_mode' => 'trunk', 'vlan_default' => 1, 'vlans_allowed' => [10, 11, 12, 30]]);
    benchPort($s['sw'], 'p3', ['vlan_mode' => 'access', 'vlan_default' => 20]);

    Livewire::test(Bench::class, ['a' => "rack-{$s['rack']->getKey()}"])
        ->assertSee('SW · p1 (IP 192.168.1.2/24) (VLAN access 1) — '.__('connections.bench_goes_to', ['port' => 'FW · eth0 (IP 192.168.1.1/24)']))
        ->assertDontSee('10.0.0.')
        ->assertSee('SW · p2 (VLAN trunk 1 ('.VlanList::format([10, 11, 12, 30]).')) — '.__('connections.bench_free'))
        ->assertSee('SW · p3 (VLAN access 20) — '.__('connections.bench_free'))
        ->assertSeeHtml('href="'.route('equipment.show', $s['sw']).'" target="_blank"');
});

it('names the room of each device and of the other end of a cable', function (): void {
    $s = benchScene();
    $room = Room::factory()->create(['site_id' => $s['room']->site_id, 'name' => 'Magazzino']);
    $rack = Rack::factory()->create(['room_id' => $room->getKey(), 'name' => 'R9']);
    // The room stored on a racked device may be out of date: the rack decides.
    $far = Equipment::factory()->create(['name' => 'FAR', 'rack_id' => $rack->getKey(), 'room_id' => $s['room']->getKey()]);
    app(ConnectionService::class)->connect(benchPort($s['sw'], 'p1'), benchPort($far, 'eth0'), ['cable_type' => 'utp_cat6']);

    $bench = Livewire::test(Bench::class, ['a' => "rack-{$s['rack']->getKey()}"])
        ->assertSee('FAR · eth0 '.__('connections.bench_in_room', ['room' => 'Magazzino']));

    expect($bench->viewData('cables')[0]['ends'][1])->toMatchArray(['place' => "rack-{$rack->getKey()}", 'placeName' => 'R9', 'room' => 'Magazzino'])
        ->and(array_column($bench->viewData('sides')['a']['panels'], 'room'))->toBe(['CED', 'CED'])
        ->and($bench->set('b', "rack-{$rack->getKey()}")->viewData('sides')['b']['panels'][0])->toMatchArray(['rack' => 'R9', 'room' => 'Magazzino']);
    $bench->set('b', "room-{$s['room']->getKey()}");
    expect($bench->viewData('sides')['b']['panels'][0])->toMatchArray(['name' => 'WO', 'rack' => null, 'room' => 'CED']);
});

it('opens on the place of a device', function (): void {
    $s = benchScene();

    Livewire::withQueryParams(['equipment' => $s['sw']->getKey()])->test(Bench::class)->assertSet('a', "rack-{$s['rack']->getKey()}");
    Livewire::withQueryParams(['equipment' => $s['outlet']->getKey()])->test(Bench::class)->assertSet('a', "room-{$s['room']->getKey()}");
});

it('never shows another customer, whatever the address says', function (): void {
    $other = benchScene();
    $mine = benchScene();

    $bench = Livewire::test(Bench::class, ['a' => "rack-{$other['rack']->getKey()}", 'b' => "room-{$other['room']->getKey()}"])
        ->assertSet('a', "room-{$mine['room']->getKey()}")
        ->assertSet('b', '');
    Livewire::withQueryParams(['equipment' => $other['sw']->getKey()])->test(Bench::class)->assertSet('a', "room-{$mine['room']->getKey()}");
    $bench->set('a', 'rack-99999999999999999999')->assertSet('a', "room-{$mine['room']->getKey()}");

    expect($bench->viewData('places'))->toHaveCount(1);
});

it('is open to read-only users and works without any place', function (): void {
    benchScene(UserRole::Cliente);
    $this->get(route('connections.bench'))->assertOk()->assertSee(__('connections.bench_title'));

    actingAsInTenant(User::factory()->create(['role' => UserRole::Admin]), Tenant::factory()->create());
    $this->get(route('connections.bench'))->assertOk()->assertSee(__('connections.bench_no_places'));
});

it('is reachable from connections, rack, room and device', function (): void {
    $s = benchScene();

    $this->get(route('connections.index'))->assertSee(route('connections.bench'));
    $this->get(route('racks.show', $s['rack']))->assertSee(route('connections.bench', ['a' => "rack-{$s['rack']->getKey()}"]));
    $this->get(route('rooms.show', $s['room']))->assertSee(route('connections.bench', ['a' => "room-{$s['room']->getKey()}"]));
    $this->get(route('equipment.show', ['equipment' => $s['sw'], 'tab' => 'connections']))->assertSee(route('connections.bench', ['equipment' => $s['sw']->getKey()]));
});

it('runs the same number of queries however many devices there are', function (): void {
    $s = benchScene();
    $count = function () use ($s): int {
        DB::flushQueryLog();
        DB::enableQueryLog();
        Livewire::test(Bench::class, ['a' => "rack-{$s['rack']->getKey()}"]);
        DB::disableQueryLog();

        return count(DB::getQueryLog());
    };
    $cable = function () use ($s): void {
        $device = fn () => Equipment::factory()->create(['rack_id' => $s['rack']->getKey()]);
        app(ConnectionService::class)->connect(benchPort($device(), 'a'), benchPort($device(), 'b'), ['cable_type' => 'utp_cat6']);
    };

    $cable();
    $few = $count();
    for ($i = 0; $i < 5; $i++) {
        $cable();
    }

    expect($count())->toBe($few);
});

it('shortens port names without making two look alike', function (array $names, array $labels): void {
    expect(array_values(PortLabels::shorten($names)))->toBe($labels);
})->with([
    'short names stay' => [['p01', 'WAN', 'eth1', 'eth09'], ['p01', 'WAN', 'eth1', 'eth09']],
    'number only' => [['Gi1/0/1', 'Gi1/0/24'], ['1', '24']],
    'same number, other letters' => [['Gi1/0/1', 'Te1/0/1'], ['Gi1', 'Te1']],
    'still the same' => [['Gi1/0/1', 'Gi2/0/1'], ['Gi1/0/1', 'Gi2/0/1']],
    'all or none' => [['eth1', 'eth10', 'eth100'], ['1', '10', '100']],
    'no number' => [['internal', 'enx00e04c880d5c'], ['internal', 'enx00e04c880d5c']],
]);

it('connects two ports and proposes the same cable for the next ones', function (): void {
    $s = benchScene();
    $panel = $s['pp']->interfaces()->where('side', 'front')->firstOrFail();
    [$p1, $p2, $p3] = [benchPort($s['sw'], 'p1'), benchPort($s['sw'], 'p2'), benchPort($s['sw'], 'p3')];
    $tag = Tag::factory()->create();

    $bench = Livewire::test(Bench::class, ['a' => "rack-{$s['rack']->getKey()}"])
        ->call('connect', $p1->getKey(), $panel->getKey())
        ->assertSee('SW · p1')
        ->set('cableType', 'utp_cat6a')->set('color', '#2563EB')->set('cableLabel', 'L1')->set('notes', 'n')->set('selectedTagIds', [$tag->getKey()])
        ->call('save')
        ->assertHasNoErrors()
        ->assertSet('fromId', null);

    $cable = Connection::query()->firstOrFail();
    expect($cable)->cable_type->toBe('utp_cat6a')->cable_label->toBe('L1')
        ->and($cable->tags()->count())->toBe(1)
        ->and($bench->viewData('busy'))->toHaveKeys([$p1->getKey(), $panel->getKey()]);

    $bench->call('connect', $p2->getKey(), $p3->getKey())
        ->assertSet('cableType', 'utp_cat6a')->assertSet('color', '#2563EB')->assertSet('selectedTagIds', [$tag->getKey()])
        ->assertSet('cableLabel', '')->assertSet('notes', '');
});

it('proposes a fiber cable for fiber ports', function (): void {
    $s = benchScene();
    $fiber = fn (string $n) => benchPort($s['sw'], $n, ['type' => 'fiber', 'media' => 'fiber']);

    Livewire::test(Bench::class)->call('connect', $fiber('t1')->getKey(), $fiber('t2')->getKey())->assertSet('cableType', 'fiber_om3');
});

it('asks to confirm ports that do not match', function (string $side, string $media, string $problem): void {
    $s = benchScene();
    $to = app(CreateKeystonePair::class)->execute($s['pp'], ['name' => '9', 'media' => $media])[$side === 'front' ? 0 : 1];

    Livewire::test(Bench::class)
        ->call('connect', benchPort($s['sw'], 'p1')->getKey(), $to->getKey())
        ->assertSee(__("connections.bench_problem_{$problem}"))
        ->call('save')->assertHasErrors('acceptMismatch')
        ->tap(fn () => expect(Connection::query()->count())->toBe(0))
        ->set('acceptMismatch', true)
        ->call('save')->assertHasNoErrors();

    expect(Connection::query()->count())->toBe(1);
})->with([
    'copper with fiber' => ['front', 'fiber', 'media'],
    'port with rear' => ['rear', 'copper', 'side'],
]);

it('never connects a busy port, not even if it was taken meanwhile', function (): void {
    $s = benchScene();
    [$a, $b, $c] = [benchPort($s['sw'], 'a'), benchPort($s['sw'], 'b'), benchPort($s['sw'], 'c')];
    $bench = Livewire::test(Bench::class)->call('connect', $a->getKey(), $b->getKey());
    app(ConnectionService::class)->connect($b, $c, ['cable_type' => 'utp_cat6']);

    $bench->call('save')->assertHasErrors('cable')
        ->call('closeCable')
        ->call('connect', $a->getKey(), $b->getKey())->assertSet('fromId', null)->assertDispatched('toast', type: 'error');

    expect(Connection::query()->count())->toBe(1);
});

it('edits, decommissions and unplugs a cable', function (): void {
    $s = benchScene();
    $cable = fn (string $x, string $y) => app(ConnectionService::class)->connect(benchPort($s['sw'], $x), benchPort($s['sw'], $y), ['cable_type' => 'utp_cat6', 'cable_label' => $x]);
    [$one, $two] = [$cable('a', 'b'), $cable('c', 'd')];

    Livewire::test(Bench::class)
        ->call('edit', $one->getKey())->assertSet('cableLabel', 'a')
        ->set('cableLabel', 'new')->call('save')->assertHasNoErrors()->assertSet('connectionId', null)
        ->call('decommission', $one->getKey())
        ->call('delete', $two->getKey());

    expect($one->fresh())->cable_label->toBe('new')->status->toBe(ConnectionStatus::Decommissioned)
        ->and($two->fresh())->toBeNull();
});

it('lets read-only users change nothing', function (string $method): void {
    $s = benchScene(UserRole::Cliente);
    [$a, $b, $c] = [benchPort($s['sw'], 'a'), benchPort($s['sw'], 'b'), benchPort($s['sw'], 'c')];
    $cable = app(ConnectionService::class)->connect($a, $b, ['cable_type' => 'utp_cat6']);

    $bench = Livewire::test(Bench::class)->assertDontSee(__('connections.bench_how'))->assertDontSee(__('connections.bench_unplug'));
    $bench->call($method, ...($method === 'connect' ? [$c->getKey(), $a->getKey()] : [$cable->getKey()]))->assertForbidden();

    expect($cable->fresh()->status)->toBe(ConnectionStatus::Active);
})->with(['connect', 'edit', 'decommission', 'delete']);

it('cannot reach ports and cables of another customer', function (): void {
    $other = benchScene();
    [$a, $b, $free] = [benchPort($other['sw'], 'a'), benchPort($other['sw'], 'b'), benchPort($other['sw'], 'c')];
    $cable = app(ConnectionService::class)->connect($a, $b, ['cable_type' => 'utp_cat6']);
    $mine = benchPort(benchScene()['sw'], 'p1');

    foreach ([['connect', $mine->getKey(), $free->getKey()], ['edit', $cable->getKey()], ['delete', $cable->getKey()], ['decommission', $cable->getKey()]] as $call) {
        expect(fn () => Livewire::test(Bench::class)->call(...$call))->toThrow(ModelNotFoundException::class);
    }
});

it('orders port names by number, leading zeros or not', function (array $ordered): void {
    $names = array_reverse($ordered);
    usort($names, PortLabels::compare(...));

    expect($names)->toBe($ordered);
})->with([
    'mixed zeros' => [['eth1', 'eth2', 'eth8', 'eth09', 'eth10']],
    'all padded' => [['p01', 'p02', 'p10', 'p100']],
    'several numbers' => [['Gi1/0/2', 'Gi1/0/10', 'Gi2/0/01', 'Te1/0/1']],
    'same number' => [['p01', 'p1']],
    'zero' => [['eth0', 'eth1', 'eth10']],
]);
