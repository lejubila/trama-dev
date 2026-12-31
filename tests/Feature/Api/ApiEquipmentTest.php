<?php

declare(strict_types=1);

use App\Enums\EquipmentType;
use App\Models\Equipment;
use App\Models\Rack;
use App\Models\Room;
use App\Models\Site;
use App\Models\Tenant;
use App\Support\Tenancy\TenantContext;

afterEach(function (): void {
    TenantContext::clear();
});

function bootRackFor(array $u, int $units = 12): Rack
{
    TenantContext::setId($u['tenant']->getKey());
    $site = Site::factory()->create();
    $room = Room::factory()->create(['site_id' => $site->getKey()]);
    $rack = Rack::factory()->create(['room_id' => $room->getKey(), 'height_units' => $units]);
    TenantContext::clear();

    return $rack;
}

it('lists equipment scoped to current tenant', function (): void {
    $u = apiUser('admin');
    TenantContext::setId($u['tenant']->getKey());
    Equipment::factory()->count(3)->create();

    $other = Tenant::factory()->create();
    TenantContext::setId($other->getKey());
    Equipment::factory()->count(2)->create();

    $r = $this->withHeaders(apiHeaders($u['token'], $u['tenant']->getKey()))
        ->getJson('/api/v1/equipment')
        ->assertOk();

    expect($r->json('data'))->toHaveCount(3);
});

it('shows an equipment with relationships loaded', function (): void {
    $u = apiUser('admin');
    TenantContext::setId($u['tenant']->getKey());
    $eq = Equipment::factory()->create(['name' => 'SHOW-EQ']);

    $this->withHeaders(apiHeaders($u['token'], $u['tenant']->getKey()))
        ->getJson("/api/v1/equipment/{$eq->id}")
        ->assertOk()
        ->assertJsonPath('data.attributes.name', 'SHOW-EQ');
});

it('creates a non-mounted equipment', function (): void {
    $u = apiUser('admin');

    $this->withHeaders(apiHeaders($u['token'], $u['tenant']->getKey()))
        ->postJson('/api/v1/equipment', [
            'name' => 'NEW-EQ',
            'type' => EquipmentType::Switch->value,
            'mounted' => false,
        ])
        ->assertCreated();

    expect(Equipment::query()->where('name', 'NEW-EQ')->exists())->toBeTrue();
});

it('allows creating a mounted equipment overlapping another (multi-device per U)', function (): void {
    $u = apiUser('admin');
    $rack = bootRackFor($u, 12);
    TenantContext::setId($u['tenant']->getKey());
    Equipment::factory()->mountedAt(3, 2)->create(['rack_id' => $rack->getKey()]);

    $this->withHeaders(apiHeaders($u['token'], $u['tenant']->getKey()))
        ->postJson('/api/v1/equipment', [
            'name' => 'STACKED',
            'type' => 'switch',
            'mounted' => true,
            'rack_id' => $rack->id,
            'position_u_start' => 4,
            'position_u_height' => 1,
        ])
        ->assertStatus(201);

    expect(Equipment::query()->where('name', 'STACKED')->exists())->toBeTrue();
});

it('updates an equipment', function (): void {
    $u = apiUser('admin');
    TenantContext::setId($u['tenant']->getKey());
    $eq = Equipment::factory()->create(['name' => 'OLD']);

    $this->withHeaders(apiHeaders($u['token'], $u['tenant']->getKey()))
        ->patchJson("/api/v1/equipment/{$eq->id}", ['name' => 'NEW'])
        ->assertOk()
        ->assertJsonPath('data.attributes.name', 'NEW');
});

it('deletes an equipment', function (): void {
    $u = apiUser('admin');
    TenantContext::setId($u['tenant']->getKey());
    $eq = Equipment::factory()->create();

    $this->withHeaders(apiHeaders($u['token'], $u['tenant']->getKey()))
        ->deleteJson("/api/v1/equipment/{$eq->id}")
        ->assertNoContent();
});

it('forbids cliente from creating equipment', function (): void {
    $u = apiUser('cliente');

    $this->withHeaders(apiHeaders($u['token'], $u['tenant']->getKey()))
        ->postJson('/api/v1/equipment', [
            'name' => 'no-go',
            'type' => 'switch',
            'mounted' => false,
        ])
        ->assertForbidden();
});

it('puts a device on top of a rack, with or without a template height', function (): void {
    $u = apiUser('admin');
    $rack = bootRackFor($u);

    $this->withHeaders(apiHeaders($u['token'], $u['tenant']->getKey()))
        ->postJson('/api/v1/equipment', ['name' => 'TOP', 'type' => 'router', 'rack_id' => $rack->id, 'on_top' => true, 'position_u_height' => 1])
        ->assertCreated()
        ->assertJsonPath('data.attributes.mounted', true)
        ->assertJsonPath('data.attributes.room_id', $rack->room_id)
        ->assertJsonPath('data.attributes.position', ['rack_id' => $rack->id, 'u_start' => null, 'u_height' => null, 'orient' => null, 'on_top' => true]);
});

it('refuses contradictory on-top placements', function (array $payload, string $field): void {
    $u = apiUser('admin');
    $rack = bootRackFor($u);
    $payload = array_map(fn ($v) => $v === 'RACK' ? $rack->id : $v, $payload);

    $this->withHeaders(apiHeaders($u['token'], $u['tenant']->getKey()))
        ->postJson('/api/v1/equipment', ['name' => 'TOP', 'type' => 'router', 'on_top' => true, ...$payload])
        ->assertStatus(422)
        ->assertJsonValidationErrors($field);
})->with([
    'no rack' => [[], 'rack_id'],
    'with a unit' => [['rack_id' => 'RACK', 'position_u_start' => 3, 'position_u_height' => 1], 'on_top'],
    'not mounted' => [['rack_id' => 'RACK', 'mounted' => false], 'on_top'],
    'virtual machine' => [['rack_id' => 'RACK', 'type' => 'virtual_machine'], 'mounted'],
]);

it('edits a device on top of a rack and moves it', function (array $payload, array $expected): void {
    $u = apiUser('admin');
    $rack = bootRackFor($u);
    TenantContext::setId($u['tenant']->getKey());
    $other = Rack::factory()->create(['room_id' => $rack->room_id]);
    $room = Room::factory()->create(['site_id' => Site::factory()->create()->getKey()]);
    $eq = Equipment::factory()->create(['rack_id' => $rack->id, 'room_id' => $rack->room_id, 'mounted' => true, 'on_top' => true]);
    $ids = ['OTHER' => $other->id, 'ROOM' => $room->id, 'RACK' => $rack->id];
    $resolve = fn (array $a): array => array_map(fn ($v) => is_string($v) ? $ids[$v] ?? $v : $v, $a);

    $this->withHeaders(apiHeaders($u['token'], $u['tenant']->getKey()))
        ->patchJson("/api/v1/equipment/{$eq->id}", $resolve($payload))
        ->assertOk();

    expect($eq->refresh()->only(array_keys($expected)))->toBe($resolve($expected));
})->with([
    'rename' => [['name' => 'NEW'], ['name' => 'NEW', 'rack_id' => 'RACK', 'mounted' => true, 'on_top' => true, 'position_u_start' => null]],
    'height alone' => [['position_u_height' => 2], ['on_top' => true, 'position_u_height' => null]],
    'another rack' => [['rack_id' => 'OTHER'], ['rack_id' => 'OTHER', 'on_top' => true]],
    'into the units' => [['position_u_start' => 3, 'position_u_height' => 2], ['mounted' => true, 'on_top' => false, 'position_u_start' => 3, 'position_u_height' => 2]],
    'loose in a room' => [['room_id' => 'ROOM'], ['room_id' => 'ROOM', 'rack_id' => null, 'mounted' => false, 'on_top' => false]],
    'unmounted' => [['mounted' => false], ['mounted' => false, 'on_top' => false]],
]);

it('needs a unit to take a device off the top of its rack', function (): void {
    $u = apiUser('admin');
    $rack = bootRackFor($u);
    TenantContext::setId($u['tenant']->getKey());
    $eq = Equipment::factory()->create(['rack_id' => $rack->id, 'mounted' => true, 'on_top' => true]);

    $this->withHeaders(apiHeaders($u['token'], $u['tenant']->getKey()))
        ->patchJson("/api/v1/equipment/{$eq->id}", ['on_top' => false])
        ->assertStatus(422)
        ->assertJsonValidationErrors('position_u_start');
});
