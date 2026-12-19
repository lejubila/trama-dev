<?php

declare(strict_types=1);

use App\Actions\Connections\ConnectInSeries;
use App\Actions\Interfaces\CreateKeystonePair;
use App\Enums\EquipmentType;
use App\Enums\UserRole;
use App\Livewire\Connections\Bench;
use App\Models\Connection;
use App\Models\Equipment;
use App\Models\NetworkInterface;
use App\Models\Tag;
use App\Models\Tenant;
use App\Models\User;
use App\Services\Connections\SeriesPlan;
use App\Services\ConnectionService;
use App\Support\Tenancy\TenantContext;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;

afterEach(fn () => TenantContext::clear());

/**
 * A switch (p1…p6 copper, sfp1 fiber) and a patch panel (01…08).
 *
 * @return array{sw: array<string, NetworkInterface>, front: array<string, NetworkInterface>, rear: array<string, NetworkInterface>}
 */
function seriesScene(): array
{
    actingAsInTenant(User::factory()->create(['role' => UserRole::Admin]), Tenant::factory()->create());
    $sw = Equipment::factory()->create(['type' => EquipmentType::Switch, 'name' => 'SW']);
    $pp = Equipment::factory()->create(['type' => EquipmentType::PatchPanel, 'name' => 'PP']);

    $scene = ['sw' => [], 'front' => [], 'rear' => []];
    foreach (['p1', 'p2', 'p3', 'p4', 'p5', 'p6'] as $name) {
        $scene['sw'][$name] = NetworkInterface::factory()->ethernet()->create(['equipment_id' => $sw->getKey(), 'name' => $name, 'index' => 0]);
    }
    $scene['sw']['sfp1'] = NetworkInterface::factory()->fiber()->create(['equipment_id' => $sw->getKey(), 'name' => 'sfp1', 'index' => 0]);
    foreach (range(1, 8) as $i) {
        [$scene['front']["0{$i}"], $scene['rear']["0{$i}"]] = app(CreateKeystonePair::class)->execute($pp, ['name' => "0{$i}"]);
    }

    return $scene;
}

function openSeries(NetworkInterface $a, NetworkInterface $b, int $count): Testable
{
    return Livewire::test(Bench::class)->call('connect', $a->getKey(), $b->getKey())->set('count', $count);
}

/** @return list<string> "p1>01:label" of every cable */
function cablesMade(): array
{
    return Connection::query()->with(['fromInterface', 'toInterface'])->orderBy('id')->get()
        ->map(fn (Connection $c): string => "{$c->fromInterface->name}>{$c->toInterface->name}:{$c->cable_label}")->all();
}

it('connects the following ports with numbered labels and the same data', function (): void {
    $s = seriesScene();
    $tag = Tag::factory()->create();

    openSeries($s['sw']['p2'], $s['front']['03'], 3)
        ->assertSet('labelStart', 2)
        ->assertSee('p3 → 04')
        ->set('cableLabel', 'L-%')->set('cableType', 'utp_cat6a')->set('color', '#2563EB')->set('selectedTagIds', [$tag->getKey()])
        ->call('save')->assertHasNoErrors()
        ->assertSet('fromId', null)
        ->assertDispatched('toast', message: trans_choice('connections.series_created', 3, ['count' => 3]));

    expect(cablesMade())->toBe(['p2>03:L-2', 'p3>04:L-3', 'p4>05:L-4'])
        ->and(Connection::query()->where('cable_type', 'utp_cat6a')->where('color', '#2563EB')->whereHas('tags')->count())->toBe(3)
        ->and(Connection::query()->whereHas('toInterface', fn ($q) => $q->where('side', 'rear'))->exists())->toBeFalse();
});

it('keeps the pairs aligned around a busy port', function (): void {
    $s = seriesScene();
    app(ConnectionService::class)->connect($s['front']['02'], $s['front']['08'], ['cable_type' => 'utp_cat6']);

    openSeries($s['sw']['p1'], $s['front']['01'], 4)
        ->assertSee(__('connections.series_row_busy'))
        ->assertSet('picked', [$s['sw']['p1']->getKey(), $s['sw']['p3']->getKey(), $s['sw']['p4']->getKey()])
        ->set('cableLabel', '%')->call('save')->assertHasNoErrors();

    expect(array_slice(cablesMade(), 1))->toBe(['p1>01:1', 'p3>03:3', 'p4>04:4']);
});

it('leaves mixed media out unless ticked', function (): void {
    $s = seriesScene();
    $sfp = $s['sw']['sfp1']->getKey();

    $bench = openSeries($s['sw']['p6'], $s['front']['01'], 2)->assertSet('picked', [$s['sw']['p6']->getKey()])->assertSee(__('connections.series_row_media'));
    $bench->set('picked', [$sfp])->call('save')->assertHasNoErrors();

    expect(cablesMade())->toBe(['sfp1>02:']);
});

it('keeps the choices when the number of cables changes', function (): void {
    $s = seriesScene();
    $id = fn (string $p): int => $s['sw'][$p]->getKey();

    openSeries($s['sw']['p1'], $s['front']['01'], 3)
        ->set('picked', [$id('p1'), $id('p3')])
        ->set('count', 4)->assertSet('picked', [$id('p1'), $id('p3'), $id('p4')])
        ->set('count', 2)->assertSet('picked', [$id('p1')])
        ->call('pickWholeSeries')->assertSet('count', 7)
        ->set('count', 999)->assertSet('count', 7)
        ->set('count', null)->assertSet('count', 1);
});

it('never uses a port twice when both ends are on the same device', function (): void {
    $s = seriesScene();

    openSeries($s['sw']['p1'], $s['sw']['p3'], 4)->assertSee(__('connections.series_row_repeated'))->call('save')->assertHasNoErrors();

    expect(cablesMade())->toBe(['p1>p3:', 'p2>p4:']);
});

it('creates nothing if a port is taken in the meantime', function (): void {
    $s = seriesScene();
    $bench = openSeries($s['sw']['p1'], $s['front']['01'], 3);
    app(ConnectionService::class)->connect($s['front']['03'], $s['front']['08'], ['cable_type' => 'utp_cat6']);

    $bench->call('save')->assertHasErrors('cable')->assertSet('picked', [$s['sw']['p1']->getKey(), $s['sw']['p2']->getKey()]);
    expect(Connection::query()->count())->toBe(1);

    $bench->call('save')->assertHasNoErrors();
    expect(Connection::query()->count())->toBe(3);
});

it('rolls back every cable when one fails', function (): void {
    $s = seriesScene();
    $pair = fn (string $p, string $f): array => ['from' => $s['sw'][$p], 'to' => $s['front'][$f], 'label' => null];

    expect(fn () => app(ConnectInSeries::class)->execute([$pair('p1', '01'), $pair('p2', '01')], ['cable_type' => 'utp_cat6']))
        ->toThrow(InvalidArgumentException::class)
        ->and(Connection::query()->count())->toBe(0);
});

it('asks for at least one cable and for labels that fit', function (): void {
    $s = seriesScene();

    openSeries($s['sw']['p1'], $s['front']['01'], 2)
        ->set('cableLabel', str_repeat('x', 80))->call('save')->assertHasErrors('cableLabel')
        ->set('cableLabel', '')->set('picked', [])->call('save')->assertHasErrors('cable');

    expect(Connection::query()->count())->toBe(0);
});

it('offers at most a hundred cables', function (): void {
    actingAsInTenant(User::factory()->create(['role' => UserRole::Admin]), Tenant::factory()->create());
    $ports = fn () => NetworkInterface::factory()->ethernet()->count(105)->sequence(fn ($q) => ['name' => 'p'.($q->index + 1)])
        ->create(['equipment_id' => Equipment::factory()->create()->getKey(), 'index' => 0]);
    [$a, $b] = [$ports(), $ports()];

    openSeries($a[0], $b[0], 1)->call('pickWholeSeries')->assertSet('count', SeriesPlan::MAX)->call('save')->assertHasNoErrors();

    expect(Connection::query()->count())->toBe(100);
});
