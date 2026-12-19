<?php

declare(strict_types=1);

use App\Actions\Interfaces\CreateKeystonePair;
use App\Enums\EquipmentType;
use App\Enums\UserRole;
use App\Livewire\Connections\Bench;
use App\Models\Equipment;
use App\Models\NetworkInterface;
use App\Models\Rack;
use App\Models\Room;
use App\Models\Site;
use App\Models\Tenant;
use App\Models\User;
use App\Services\Connections\BenchData;
use App\Services\ConnectionService;
use App\Support\PortLabels;
use App\Support\Tenancy\TenantContext;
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
    'short names stay' => [['p01', 'WAN', 'eth0'], ['p01', 'WAN', 'eth0']],
    'number only' => [['Gi1/0/1', 'Gi1/0/24'], ['1', '24']],
    'same number, other letters' => [['Gi1/0/1', 'Te1/0/1'], ['Gi1', 'Te1']],
    'still the same' => [['Gi1/0/1', 'Gi2/0/1'], ['Gi1/0/1', 'Gi2/0/1']],
    'no number' => [['internal', 'enx00e04c880d5c'], ['internal', 'enx00e04c880d5c']],
]);
