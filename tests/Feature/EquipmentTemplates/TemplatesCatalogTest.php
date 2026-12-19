<?php

declare(strict_types=1);

use App\Actions\Templates\SaveEquipmentTemplate;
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
        // A word of the query can be the device type.
        ->set('templateSearch', 'firewall 60f')
        ->assertSee('FortiGate 60F')
        ->assertDontSee('AAA 01')
        ->set('templateSearch', '')
        ->set('templateType', EquipmentType::Firewall->value)
        ->assertSee('FortiGate 60F')
        ->assertDontSee('AAA 01')
        ->set('templateSearch', 'aaa')
        ->assertDontSee('AAA 01')
        ->assertSee(__('templates.picker_empty'))
        ->set('templateType', '')
        ->assertSee('AAA 01')
        ->set('templateType', EquipmentType::Firewall->value)
        ->set('templateSearch', 'zzz')
        ->assertSee(__('templates.picker_empty'))
        // Once chosen, the template takes the place of the search field.
        ->set('templateId', $target->id)
        ->assertSet('templateSearch', '')
        ->assertSet('templateType', '')
        ->assertSee('FortiGate 60F')
        ->assertDontSeeHtml('id="template-search"')
        ->set('templateId', null)
        ->assertSeeHtml('id="template-search"')
        ->assertSee(__('templates.picker_refine', ['shown' => 50, 'count' => 56]))
        ->set('templateSearch', 'aaa')
        ->call('openCreate')
        ->assertSet('templateSearch', '');
});

it('offers a connector already in use even if it is not a common one', function (): void {
    expect(InterfaceConnectors::options(['rj45', 'cee 2p+t', null, '']))
        ->toBe([...InterfaceConnectors::COMMON, 'cee 2p+t']);
});

it('creates the same template with and without auditing', function (): void {
    $rows = [
        ['id' => null, 'key' => 'a', 'name' => 'lan', 'type' => 'ethernet', 'media' => 'copper', 'connector' => 'rj45', 'speed_mbps' => 1000, 'poe' => 'pse', 'vlan_mode' => 'trunk', 'vlan_default' => 1, 'vlans_allowed' => [1, 10], 'description' => 'x'],
        ['id' => null, 'key' => 'b', 'name' => 'lan.10', 'type' => 'virtual', 'backed_by_key' => 'a'],
    ];
    $content = function (bool $audited) use ($rows): array {
        config(['audit.console' => $audited]);
        $template = app(SaveEquipmentTemplate::class)->execute(null, ['name' => 'T'.(int) $audited, 'type' => EquipmentType::Firewall, 'position_u_height' => 1, 'mounted' => true], $rows);

        return $template->interfaces()->with('backedBy')->orderBy('index')->get()
            ->map(fn ($if): array => [...$if->only(['name', 'index', 'type', 'media', 'connector', 'speed_mbps', 'poe', 'vlan_mode', 'vlan_default', 'vlans_allowed', 'description']), 'carrier' => $if->backedBy?->name, 'dated' => $if->created_at !== null])
            ->all();
    };

    $bulk = $content(false);
    expect($bulk)->toEqual($content(true))
        ->and($bulk[0]['vlans_allowed'])->toBe([1, 10])
        ->and($bulk[1]['carrier'])->toBe('lan');
});
