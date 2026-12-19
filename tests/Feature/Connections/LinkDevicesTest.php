<?php

declare(strict_types=1);

use App\Enums\EquipmentType;
use App\Enums\UserRole;
use App\Livewire\Connections\LinkDevices;
use App\Livewire\Topology\Graph;
use App\Models\Connection;
use App\Models\Equipment;
use App\Models\NetworkInterface;
use App\Models\Tenant;
use App\Models\User;
use App\Support\Tenancy\TenantContext;
use Livewire\Livewire;

afterEach(fn () => TenantContext::clear());

function linkUser(UserRole $role = UserRole::Admin): void
{
    $tenant = Tenant::factory()->create();
    /** @var User $user */
    $user = User::factory()->create(['role' => $role]);
    $user->tenants()->attach($tenant);
    actingAsInTenant($user, $tenant);
}

function linkDevice(string $name, EquipmentType $type = EquipmentType::Switch): Equipment
{
    $device = Equipment::factory()->create(['name' => $name, 'type' => $type]);
    foreach (['eth1', 'eth10', 'eth09'] as $port) {
        NetworkInterface::factory()->ethernet()->create(['equipment_id' => $device->getKey(), 'name' => $port, 'index' => 0]);
    }

    return $device;
}

it('cables two devices picked on the topology', function (): void {
    linkUser();
    [$a, $b] = [linkDevice('A'), linkDevice('B')];
    $port = fn (Equipment $e, string $n): int => $e->interfaces()->where('name', $n)->firstOrFail()->getKey();

    $modal = Livewire::test(LinkDevices::class)->assertDontSee(__('connections.link_title'))
        ->call('open', $b->getKey(), $a->getKey())->assertSee(__('connections.link_title'));
    expect($modal->viewData('sides')['a']['panels'][0]['name'])->toBe('B')
        ->and($modal->viewData('sides')['b']['panels'][0]['name'])->toBe('A');

    $modal->call('connect', $port($b, 'eth1'), $port($a, 'eth1'))->set('count', 2)->call('save')
        ->assertHasNoErrors()->assertDispatched('cables-changed')->assertSet('devices', [$b->getKey(), $a->getKey()])
        ->call('delete', Connection::query()->firstOrFail()->getKey())->assertDispatched('cables-changed')
        ->call('close')->assertSet('devices', []);

    expect(Connection::query()->count())->toBe(1);
});

it('does not open on virtual machines or on devices of another customer', function (): void {
    linkUser();
    $foreign = linkDevice('X');
    linkUser();
    $mine = linkDevice('A');
    $vm = linkDevice('VM', EquipmentType::VirtualMachine);

    Livewire::test(LinkDevices::class)
        ->call('open', $mine->getKey(), $foreign->getKey())->assertSet('devices', [])
        ->call('open', $vm->getKey(), $mine->getKey())->assertSet('devices', [])
        ->call('open', $mine->getKey(), $mine->getKey())->assertSet('devices', []);
});

it('is only offered to who can manage data', function (UserRole $role, bool $allowed): void {
    linkUser($role);
    [$a, $b] = [linkDevice('A'), linkDevice('B')];

    $page = $this->get(route('topology.index'))->assertOk();
    $allowed ? $page->assertSee('data-link-mode', false) : $page->assertDontSee('data-link-mode', false);
    $open = Livewire::test(LinkDevices::class)->call('open', $a->getKey(), $b->getKey());
    $allowed ? $open->assertSet('devices', [$a->getKey(), $b->getKey()]) : $open->assertForbidden();
})->with([[UserRole::Tecnico, true], [UserRole::Cliente, false]]);

it('lists ports by number in the device page and in the topology menu', function (): void {
    linkUser();
    $a = linkDevice('A');

    expect(array_column((new Graph)->fetchInterfaces($a->getKey()), 'name'))->toBe(['eth1', 'eth09', 'eth10']);
    $this->get(route('equipment.show', ['equipment' => $a, 'tab' => 'interfaces']))->assertSeeInOrder(['eth1', 'eth09', 'eth10']);
});
