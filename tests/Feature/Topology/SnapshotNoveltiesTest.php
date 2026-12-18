<?php

declare(strict_types=1);

use App\Enums\EquipmentType;
use App\Livewire\Topology\Graph;
use App\Livewire\Topology\SnapshotSaveModal;
use App\Models\Connection;
use App\Models\Equipment;
use App\Models\NetworkInterface;
use App\Models\Room;
use App\Models\Site;
use App\Models\Tenant;
use App\Models\TopologySnapshot;
use App\Models\User;
use App\Support\Tenancy\TenantContext;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;

beforeEach(function (): void {
    $tenant = Tenant::factory()->create();
    /** @var User $user */
    $user = User::factory()->create();
    $user->forceFill(['role' => 'admin', 'current_tenant_id' => $tenant->getKey()])->save();
    actingAsInTenant($user, $tenant);
});

afterEach(function (): void {
    $this->travelBack();
    TenantContext::clear();
});

function novDevice(string $name, EquipmentType $type = EquipmentType::Switch, array $extra = []): Equipment
{
    return Equipment::factory()->create(['name' => $name, 'type' => $type, 'mounted' => false, ...$extra]);
}

function novCable(Equipment $a, Equipment $b, array $port = []): Connection
{
    // The factory draws port names at random: two on one device may collide.
    static $n = 0;
    $n++;

    return Connection::factory()->create([
        'from_interface_id' => NetworkInterface::factory()->create(['equipment_id' => $a->id, 'name' => "a{$n}", ...$port])->id,
        'to_interface_id' => NetworkInterface::factory()->create(['equipment_id' => $b->id, 'name' => "b{$n}", ...$port])->id,
        'status' => 'active',
    ]);
}

/** Two cabled switches, a snapshot of them, then one hour passes. */
function novScene(array $state = []): array
{
    $a = novDevice('OLD-A');
    $b = novDevice('OLD-B');
    $cable = novCable($a, $b);
    $snap = TopologySnapshot::factory()->create(['view_state' => [
        'nodePositions' => ["eq-{$a->id}" => [0, 0], "eq-{$b->id}" => [300, 0]],
        'savedAt' => now()->toIso8601String(),
        ...$state,
    ]]);
    test()->travel(1)->hours();

    return [$a, $b, $cable, $snap];
}

function novGraph(TopologySnapshot $snap, array $props = []): array
{
    return app()->call([Livewire::test(Graph::class, ['snapshotPreset' => $snap->id, ...$props])->instance(), 'graphData']);
}

function novIds(array $elements, bool $onlyNew = false): array
{
    $ids = [];
    foreach ($elements as $e) {
        if (! $onlyNew || ($e['data']['isNew'] ?? false)) {
            $ids[] = $e['data']['id'];
        }
    }
    sort($ids);

    return $ids;
}

it('flags the devices and cables added after the snapshot', function (): void {
    [$a, $b, , $snap] = novScene();
    $new = novDevice('NEW');
    $toNew = novCable($a, $new);
    $between = novCable($a, $b);

    $g = novGraph($snap);

    expect(novIds($g['nodes'], true))->toBe(["eq-{$new->id}"])
        ->and(novIds($g['edges'], true))->toBe(["cn-{$toNew->id}", "cn-{$between->id}"])
        ->and($g['novelties'])->toMatchArray(['devices' => 1, 'connections' => 2, 'outsideDevices' => 0, 'outsideConnections' => 0]);
});

it('leaves the additions out on request', function (): void {
    [$a, $b, $cable, $snap] = novScene();
    novCable($a, novDevice('NEW', extra: ['room_id' => Room::factory()->create(['site_id' => Site::factory()->create()->id])->id]));
    novCable($a, $b);

    $g = novGraph($snap, ['hideNew' => true, 'groupByRoom' => true]);

    // The room compound only held the new device: it goes too.
    expect(array_values(array_filter(novIds($g['nodes']), fn ($id) => str_starts_with($id, 'eq-'))))->toBe(["eq-{$a->id}", "eq-{$b->id}"])
        ->and(json_encode($g['nodes']))->not->toContain('NEW')
        ->and(novIds($g['edges']))->toBe(["cn-{$cable->id}"])
        ->and($g['novelties']['devices'])->toBe(1);
});

it('reports the additions the filters exclude and brings them in on request', function (): void {
    [$a, , , $snap] = novScene();
    $oldServer = novDevice('OLD-SRV', EquipmentType::Server, ['created_at' => now()->subDay()]);
    $server = novDevice('NEW-SRV', EquipmentType::Server);
    novDevice('NEW-HIDDEN', EquipmentType::Server, ['hidden_in_topology' => true]);
    $cable = novCable($a, $server);

    $g = novGraph($snap, ['filterTypes' => ['switch']]);
    expect(novIds($g['nodes']))->not->toContain("eq-{$server->id}")
        ->and($g['novelties'])->toMatchArray(['devices' => 0, 'outsideDevices' => 1, 'outsideConnections' => 1]);

    $g = novGraph($snap, ['filterTypes' => ['switch'], 'newBeyondFilters' => true]);
    expect(novIds($g['nodes'], true))->toBe(["eq-{$server->id}"])
        ->and(novIds($g['nodes']))->not->toContain("eq-{$oldServer->id}")
        ->and(novIds($g['edges'], true))->toBe(["cn-{$cable->id}"])
        // Still counted, so the switch doesn't vanish once ticked.
        ->and($g['novelties']['outsideDevices'])->toBe(1);
});

it('brings in additions that do not carry the filtered VLAN', function (): void {
    [$a, , , $snap] = novScene();
    $new = novDevice('NEW');
    $cable = novCable($a, $new, ['vlan_mode' => 'access', 'vlan_default' => 20, 'vlans_allowed' => null]);

    $g = novGraph($snap, ['vlanFilter' => 10, 'newBeyondFilters' => true]);

    expect(novIds($g['nodes']))->toContain("eq-{$new->id}")
        ->and(novIds($g['edges']))->toContain("cn-{$cable->id}");
});

it('falls back to the creation date for snapshots without savedAt', function (): void {
    [$a, , , $snap] = novScene(['savedAt' => null]);
    $drawn = novDevice('REDRAWN');
    $new = novDevice('NEW');
    // An overwritten old snapshot: the device is newer than the row but drawn.
    $snap->update(['view_state' => [...$snap->view_state, 'nodePositions' => [...$snap->view_state['nodePositions'], "eq-{$drawn->id}" => [1, 1]]]]);

    expect(novIds(novGraph($snap)['nodes'], true))->toBe(["eq-{$new->id}"]);
});

it('shows the switches only for a reopened snapshot', function (): void {
    [$a, , , $snap] = novScene();

    Livewire::test(Graph::class)->assertDontSeeHtml('snapshot-novelties');
    Livewire::test(Graph::class, ['snapshotPreset' => $snap->id])
        ->assertSee(__('topology.new_none'))
        ->assertDontSee(__('topology.new_show'));

    novCable($a, novDevice('NEW'));
    Livewire::test(Graph::class, ['snapshotPreset' => $snap->id])
        ->assertSee(__('topology.new_show'))
        ->toggle('hideNew')
        ->assertSet('hideNew', true);
});

it('stores when the saved graph was loaded', function (?string $sent, string $expected): void {
    Storage::fake('public');
    $this->travelTo(Carbon::parse('2026-12-18T10:00:00+00:00'));

    Livewire::test(SnapshotSaveModal::class)
        ->call('openModal', ['savedAt' => $sent])
        ->set('title', 'S')
        ->set('snapshotImageBase64', 'data:image/png;base64,iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mNkYAAAAAYAAjCB0C8AAAAASUVORK5CYII=')
        ->call('save')
        ->assertHasNoErrors();

    expect(strtotime(TopologySnapshot::query()->sole()->view_state['savedAt']))->toBe(strtotime($expected));
})->with([
    'page open for an hour' => ['2026-12-18T09:00:00+00:00', '2026-12-18T09:00:00+00:00'],
    'missing' => [null, '2026-12-18T10:00:00+00:00'],
    'garbage' => ['boh', '2026-12-18T10:00:00+00:00'],
    'in the future' => ['2030-01-01T00:00:00+00:00', '2026-12-18T10:00:00+00:00'],
]);
