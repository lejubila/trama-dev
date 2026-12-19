<?php

declare(strict_types=1);

use App\Enums\EquipmentType;
use App\Livewire\Equipment\Index as EquipmentIndex;
use App\Models\EquipmentTemplate;
use App\Models\Tenant;
use App\Models\User;
use App\Services\Templates\Package\TemplatePackageReader;
use App\Support\InterfaceConnectors;
use Livewire\Livewire;

it('ships valid packages that cover every device type, without clashes', function (): void {
    $reader = app(TemplatePackageReader::class);
    $uuids = $names = $types = [];
    foreach (glob(database_path('equipment-templates/*.zip')) ?: [] as $file) {
        $package = $reader->read($file);
        expect($package->warnings)->toBe([]);
        foreach ($package->templates as $entry) {
            $uuids[] = $entry['uuid'];
            $names[] = mb_strtolower($entry['name']);
            $types[$entry['type']] = true;
        }
    }

    expect($uuids)->not->toBeEmpty()
        ->and(count(array_unique($uuids)))->toBe(count($uuids))
        ->and(count(array_unique($names)))->toBe(count($names))
        ->and(array_diff(array_column(EquipmentType::cases(), 'value'), array_keys($types)))->toBe([]);
});

it('installs a package as globals, can be repeated and keeps edited templates', function (): void {
    $this->artisan('templates:catalog', ['packages' => ['cablaggio']])->assertSuccessful();

    $count = EquipmentTemplate::query()->count();
    expect($count)->toBeGreaterThan(50)
        ->and(EquipmentTemplate::query()->whereNotNull('tenant_id')->count())->toBe(0);
    $panel = EquipmentTemplate::query()->where('name', '24-port Copper Patch Panel')->firstOrFail();
    expect($panel->interfaces()->count())->toBe(24)
        ->and($panel->interfaces()->first()->type->value)->toBe('keystone');

    $panel->update(['description' => 'Nostro']);
    $this->artisan('templates:catalog', ['packages' => ['cablaggio']])
        ->expectsOutputToContain('0 created, 0 updated')->assertSuccessful();
    expect(EquipmentTemplate::query()->count())->toBe($count)
        ->and($panel->refresh()->description)->toBe('Nostro');

    $this->artisan('templates:catalog', ['packages' => ['cablaggio'], '--remove' => true])->assertSuccessful();
    expect(EquipmentTemplate::query()->pluck('id')->all())->toBe([$panel->id]);
});

it('refuses an unknown package', function (): void {
    $this->artisan('templates:catalog', ['packages' => ['nope']])->assertFailed();
    expect(EquipmentTemplate::query()->count())->toBe(0);
});

it('searches the template picker when there are many templates', function (): void {
    $tenant = Tenant::factory()->create();
    $user = User::factory()->create();
    $user->forceFill(['role' => 'tecnico', 'current_tenant_id' => $tenant->getKey()])->save();
    actingAsInTenant($user, $tenant);
    foreach (range(1, 55) as $i) {
        EquipmentTemplate::factory()->create(['tenant_id' => null, 'name' => sprintf('AAA %02d', $i), 'type' => EquipmentType::Switch, 'vendor' => null, 'model' => null]);
    }
    $target = EquipmentTemplate::factory()->create(['tenant_id' => null, 'name' => 'Fortinet FortiGate 60F', 'type' => EquipmentType::Firewall, 'vendor' => 'Fortinet', 'model' => 'FortiGate 60F']);

    Livewire::test(EquipmentIndex::class)
        ->call('openCreate')
        ->assertDontSee('FortiGate 60F')
        ->set('templateSearch', '60f fortinet')
        ->assertSee('FortiGate 60F')
        ->assertDontSee('AAA 01')
        ->set('templateId', $target->id)
        ->set('templateSearch', '')
        ->set('templateType', EquipmentType::Switch->value)
        // The chosen template stays in the list even when it doesn't match.
        ->assertSee('FortiGate 60F')
        ->assertSee('AAA 01')
        ->set('templateSearch', 'zzz')
        ->assertSee(trans_choice('templates.picker_matches', 0));
});

it('offers a connector already in use even if it is not a common one', function (): void {
    expect(InterfaceConnectors::options(['rj45', 'cee 2p+t', null, '']))
        ->toBe([...InterfaceConnectors::COMMON, 'cee 2p+t']);
});
