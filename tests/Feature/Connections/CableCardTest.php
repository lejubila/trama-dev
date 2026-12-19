<?php

declare(strict_types=1);

use App\Actions\Interfaces\CreateKeystonePair;
use App\Enums\ConnectionStatus;
use App\Enums\EquipmentType;
use App\Enums\UserRole;
use App\Livewire\Connections\CableCard;
use App\Livewire\Equipment\Drawer;
use App\Models\Connection;
use App\Models\Equipment;
use App\Models\NetworkInterface;
use App\Models\Tenant;
use App\Models\User;
use App\Services\ConnectionService;
use App\Services\TopologyService;
use App\Support\Tenancy\TenantContext;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Livewire\Livewire;

afterEach(fn () => TenantContext::clear());

function cardUser(UserRole $role = UserRole::Admin, ?Tenant $tenant = null): Tenant
{
    $tenant ??= Tenant::factory()->create();
    /** @var User $user */
    $user = User::factory()->create(['role' => $role]);
    $user->tenants()->attach($tenant);
    actingAsInTenant($user, $tenant);

    return $tenant;
}

/**
 * SW eth1 — PP-A p1 (front/rear) — PP-B p1 (rear/front) — PC eth1, with the
 * cables created out of order and not all in the same direction.
 *
 * @return array{devices: array<string, Equipment>, cables: list<int>}
 */
function cardPath(): array
{
    $device = fn (string $name, EquipmentType $type): Equipment => Equipment::factory()->create(['name' => $name, 'type' => $type]);
    [$sw, $a, $b, $pc] = [$device('SW', EquipmentType::Switch), $device('PP-A', EquipmentType::PatchPanel), $device('PP-B', EquipmentType::PatchPanel), $device('PC', EquipmentType::Server)];
    [$swPort, $pcPort] = array_map(fn (Equipment $e) => NetworkInterface::factory()->ethernet()->create(['equipment_id' => $e->getKey(), 'name' => 'eth1']), [$sw, $pc]);
    [$aFront, $aRear] = app(CreateKeystonePair::class)->execute($a, ['name' => 'p1']);
    [$bFront, $bRear] = app(CreateKeystonePair::class)->execute($b, ['name' => 'p1']);

    $connect = app(ConnectionService::class);
    $middle = $connect->connect($bRear, $aRear, ['cable_type' => 'utp_cat6a']);
    $last = $connect->connect($pcPort, $bFront, ['cable_type' => 'utp_cat6']);
    $first = $connect->connect($swPort, $aFront, ['cable_type' => 'utp_cat6', 'cable_label' => 'L-1']);

    return ['devices' => compact('sw', 'a', 'b', 'pc'), 'cables' => [$first->id, $middle->id, $last->id]];
}

it('lists the cables behind a line in path order', function (): void {
    cardUser();
    cardPath();
    $edges = app(TopologyService::class)->buildGraph(hidePatchPanels: true)['edges'];
    expect($edges)->toHaveCount(1);

    $path = Livewire::test(CableCard::class)->call('open', $edges[0]['data']['connectionIds'])->viewData('path');
    $steps = array_map(fn (array $c): string => $c['ends'][0]['device'].'>'.$c['ends'][1]['device'], $path);

    expect($steps)->toBe($edges[0]['data']['source'] === 'eq-'.Equipment::query()->where('name', 'SW')->value('id')
        ? ['SW>PP-A', 'PP-A>PP-B', 'PP-B>PC']
        : ['PC>PP-B', 'PP-B>PP-A', 'PP-A>SW']);
});

it('edits, decommissions and removes a cable from the card', function (): void {
    cardUser();
    [$first, $middle, $last] = cardPath()['cables'];

    $card = Livewire::test(CableCard::class)->assertDontSee('data-cable-card', false)
        ->call('open', [$first, $middle, $last])->assertSee('data-cable-card', false)->assertSee('L-1')
        ->call('edit', $first)->assertSee(__('connections.edit_title'))->set('cableLabel', 'L-9')->call('save')
        ->assertHasNoErrors()->assertDispatched('cables-changed')->assertSee('L-9')
        ->call('decommission', $middle)->call('delete', $last);

    expect(array_column($card->viewData('path'), 'id'))->toBe([$first])
        ->and(Connection::query()->findOrFail($middle)->status)->toBe(ConnectionStatus::Decommissioned)
        ->and(Connection::query()->find($last))->toBeNull();
    $card->call('delete', $first)->assertDontSee('data-cable-card', false);
});

it('shows a customer the card without the actions, and nothing of other customers', function (): void {
    $tenant = cardUser();
    $cables = cardPath()['cables'];

    cardUser(UserRole::Cliente, $tenant);
    $this->get(route('topology.index'))->assertOk()->assertSeeLivewire(CableCard::class);
    Livewire::test(CableCard::class)->call('open', $cables)->assertSee('L-1')->assertDontSee('data-unplug', false)
        ->call('delete', $cables[0])->assertForbidden();
    Livewire::test(CableCard::class)->call('edit', $cables[0])->assertForbidden();

    cardUser();
    Livewire::test(CableCard::class)->call('open', $cables)->assertDontSee('data-cable-card', false);
    expect(fn () => Livewire::test(CableCard::class)->call('delete', $cables[0]))->toThrow(ModelNotFoundException::class);
});

it('shows the connection of every interface in the drawer', function (): void {
    cardUser();
    ['devices' => $d] = cardPath();
    $free = NetworkInterface::factory()->ethernet()->create(['equipment_id' => $d['sw']->getKey(), 'name' => 'eth2']);

    Livewire::test(Drawer::class)->dispatch('equipment-clicked', id: $d['sw']->getKey())->call('setTab', 'interfaces')
        ->assertSeeInOrder(['eth1', 'PP-A', 'p1', 'eth2'])
        ->assertSee(route('connections.create', ['from_equipment' => $d['sw']->getKey(), 'from_iface' => $free->getKey()]));
    Livewire::test(Drawer::class)->dispatch('equipment-clicked', id: $d['a']->getKey())->call('setTab', 'interfaces')
        ->assertSeeInOrder([__('equipment.col_conn_front'), 'SW', __('equipment.col_conn_rear'), 'PP-B']);
});

it('deletes a connection from the drawer, unless the user is a customer', function (): void {
    $tenant = cardUser();
    ['devices' => $d, 'cables' => [$first]] = cardPath();

    cardUser(UserRole::Cliente, $tenant);
    Livewire::test(Drawer::class)->dispatch('equipment-clicked', id: $d['sw']->getKey())->call('setTab', 'connections')
        ->assertSee('PP-A')->assertDontSee('data-delete-cable', false)->call('delete', $first)->assertForbidden();

    cardUser(UserRole::Tecnico, $tenant);
    Livewire::test(Drawer::class)->dispatch('equipment-clicked', id: $d['sw']->getKey())->call('setTab', 'connections')
        ->assertSee('data-delete-cable', false)->call('delete', $first)->assertDispatched('cables-changed')->assertDontSee('PP-A');
    expect(Connection::query()->find($first))->toBeNull();
});
