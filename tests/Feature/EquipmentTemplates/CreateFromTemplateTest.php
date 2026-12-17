<?php

declare(strict_types=1);

use App\Actions\Templates\CreateEquipmentFromTemplate;
use App\Enums\EquipmentType;
use App\Enums\InterfaceMedia;
use App\Enums\InterfaceSide;
use App\Enums\InterfaceStatus;
use App\Enums\InterfaceType;
use App\Livewire\Equipment\Index as EquipmentIndex;
use App\Livewire\Racks\Elevation;
use App\Models\Equipment;
use App\Models\EquipmentTemplate;
use App\Models\EquipmentTemplateInterface;
use App\Models\Rack;
use App\Models\Room;
use App\Models\Site;
use App\Models\Tenant;
use App\Models\User;
use App\Support\Tenancy\TenantContext;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;

beforeEach(function (): void {
    Storage::fake('public');
});

afterEach(function (): void {
    TenantContext::clear();
});

/**
 * @return array{0: User, 1: Tenant}
 */
function fromTemplateActor(string $role = 'tecnico'): array
{
    $tenant = Tenant::factory()->create();
    /** @var User $user */
    $user = User::factory()->create();
    $user->forceFill(['role' => $role, 'current_tenant_id' => $tenant->getKey()])->save();
    $user->tenants()->attach($tenant);
    actingAsInTenant($user, $tenant);

    return [$user, $tenant];
}

/**
 * A 2U firewall: two ports, a VLAN sub-interface on the second, a custom
 * field and an icon.
 */
function firewallTemplate(?Tenant $tenant = null): EquipmentTemplate
{
    Storage::disk('public')->put('templates/icons/fw.svg', '<svg/>');
    $template = EquipmentTemplate::factory()->create([
        'tenant_id' => $tenant?->getKey(),
        'name' => 'FortiGate 100F',
        'type' => EquipmentType::Firewall,
        'vendor' => 'Fortinet',
        'model' => 'FG-100F',
        'position_u_height' => 2,
        'custom_fields' => ['ha' => 'a-p', 'note' => 'template'],
        'icon_path' => 'templates/icons/fw.svg',
    ]);
    EquipmentTemplateInterface::factory()->create(['equipment_template_id' => $template->id, 'name' => 'wan1', 'index' => 1]);
    $lan = EquipmentTemplateInterface::factory()->create([
        'equipment_template_id' => $template->id, 'name' => 'lan', 'index' => 2,
        'vlan_mode' => 'trunk', 'vlans_allowed' => [10, 20],
    ]);
    EquipmentTemplateInterface::factory()->create([
        'equipment_template_id' => $template->id, 'name' => 'lan.10', 'index' => 3,
        'type' => InterfaceType::Virtual, 'media' => InterfaceMedia::Virtual,
        'backed_by_template_interface_id' => $lan->id, 'vlan_default' => 10,
    ]);

    return $template;
}

function rackInTenant(): Rack
{
    $room = Room::factory()->create(['site_id' => Site::factory()->create()->getKey()]);

    return Rack::factory()->create(['room_id' => $room->getKey(), 'height_units' => 42]);
}

it('creates the device with the template interfaces, backing and icon', function (): void {
    [, $tenant] = fromTemplateActor();
    $template = firewallTemplate();

    $eq = app(CreateEquipmentFromTemplate::class)->execute($template, [
        'name' => 'FW-HQ-01',
        'type' => EquipmentType::Firewall,
        'serial' => 'FG100FTK123',
        'custom_fields' => ['note' => 'form'],
    ]);

    $ifs = $eq->interfaces()->orderBy('index')->get()->keyBy('name');
    expect($eq->template_id)->toBe($template->id)
        ->and($eq->tenant_id)->toBe($tenant->id)
        ->and($eq->serial)->toBe('FG100FTK123')
        ->and($eq->custom_fields)->toBe(['ha' => 'a-p', 'note' => 'form'])
        ->and($ifs->keys()->all())->toBe(['wan1', 'lan', 'lan.10'])
        ->and($ifs['lan']->vlans_allowed)->toBe([10, 20])
        ->and($ifs['lan']->status)->toBe(InterfaceStatus::Unknown)
        ->and($ifs['lan.10']->backed_by_interface_id)->toBe($ifs['lan']->id)
        ->and($ifs->every(fn ($i) => $i->tenant_id === $tenant->id))->toBeTrue()
        ->and($eq->icon_path)->toStartWith("icons/{$tenant->id}/equipment/");
    Storage::disk('public')->assertExists($eq->icon_path);
});

it('skips the template icon when the form brings its own', function (): void {
    fromTemplateActor();

    $eq = app(CreateEquipmentFromTemplate::class)->execute(firewallTemplate(), [
        'name' => 'FW', 'type' => EquipmentType::Firewall,
    ], copyIcon: false);

    expect($eq->icon_path)->toBeNull();
});

it('creates front/rear pairs for keystone rows on a patch panel', function (): void {
    fromTemplateActor();
    $template = EquipmentTemplate::factory()->patchPanel()->create(['name' => 'FO-12']);
    foreach (['p1', 'p2'] as $i => $name) {
        EquipmentTemplateInterface::factory()->keystone(InterfaceMedia::Fiber)->create([
            'equipment_template_id' => $template->id, 'name' => $name, 'index' => $i + 1,
        ]);
    }

    $eq = app(CreateEquipmentFromTemplate::class)->execute($template, ['name' => 'FO-TEC01', 'type' => EquipmentType::PatchPanel]);

    $ifs = $eq->interfaces()->orderBy('index')->orderBy('side')->get();
    expect($ifs)->toHaveCount(4)
        ->and($ifs->pluck('side')->all())->toEqual([InterfaceSide::Front, InterfaceSide::Rear, InterfaceSide::Front, InterfaceSide::Rear])
        ->and($ifs->every(fn ($i) => $i->media === InterfaceMedia::Fiber && $i->paired_interface_id !== null))->toBeTrue()
        ->and($ifs->first()->connector)->toBe('lc');
});

it('falls back to plain ports when the form changed the type away from a patch panel', function (): void {
    fromTemplateActor();
    $template = EquipmentTemplate::factory()->patchPanel()->create();
    EquipmentTemplateInterface::factory()->keystone()->create(['equipment_template_id' => $template->id, 'name' => 'p1']);

    $eq = app(CreateEquipmentFromTemplate::class)->execute($template, ['name' => 'X', 'type' => EquipmentType::Other]);

    expect($eq->interfaces()->count())->toBe(1)
        ->and($eq->interfaces()->first()->side)->toBeNull();
});

it('does not touch existing devices when the template changes later', function (): void {
    fromTemplateActor();
    $template = firewallTemplate();
    $eq = app(CreateEquipmentFromTemplate::class)->execute($template, ['name' => 'FW', 'type' => EquipmentType::Firewall]);

    $template->update(['model' => 'FG-101F']);
    $template->interfaces()->first()->delete();

    expect($eq->fresh()->model)->toBeNull()
        ->and($eq->interfaces()->count())->toBe(3);
});

it('pre-fills the list form from a template and creates the interfaces on save', function (): void {
    fromTemplateActor();
    $template = firewallTemplate();
    $rack = rackInTenant();

    Livewire::test(EquipmentIndex::class)
        ->call('openCreate')
        ->assertSee(__('templates.picker_label'))
        ->set('templateId', $template->id)
        ->assertSet('type', 'firewall')
        ->assertSet('vendor', 'Fortinet')
        ->assertSet('modelName', 'FG-100F')
        ->assertSet('positionUHeight', 2)
        ->assertSee('wan1, lan, lan.10')
        ->set('name', 'FW-HQ-01')
        ->set('rackId', $rack->id)
        ->set('mounted', true)
        ->set('positionUStart', 10)
        ->call('save')
        ->assertHasNoErrors()
        ->assertSet('templateId', null);

    $eq = Equipment::query()->where('name', 'FW-HQ-01')->firstOrFail();
    expect($eq->template_id)->toBe($template->id)
        ->and($eq->position_u_height)->toBe(2)
        ->and($eq->interfaces()->count())->toBe(3);
});

it('unchecks mounted for a template that lives outside racks', function (): void {
    fromTemplateActor();
    $ap = EquipmentTemplate::factory()->create(['type' => EquipmentType::AccessPoint, 'mounted' => false]);

    Livewire::test(EquipmentIndex::class)
        ->call('openCreate')
        ->set('mounted', true)
        ->set('templateId', $ap->id)
        ->assertSet('mounted', false)
        ->assertSet('type', 'access_point');
});

it('offers own-tenant and global templates, never another tenant ones', function (): void {
    [, $tenant] = fromTemplateActor();
    EquipmentTemplate::factory()->create(['name' => 'GLOBAL-TPL']);
    EquipmentTemplate::factory()->forTenant($tenant)->create(['name' => 'MINE-TPL']);
    $theirs = EquipmentTemplate::factory()->forTenant(Tenant::factory()->create())->create(['name' => 'THEIRS-TPL']);

    Livewire::test(EquipmentIndex::class)
        ->call('openCreate')
        ->assertSee('GLOBAL-TPL')
        ->assertSee('MINE-TPL')
        ->assertDontSee('THEIRS-TPL')
        ->set('templateId', $theirs->id)
        ->assertSet('type', 'switch')
        ->set('name', 'SNEAKY')
        ->call('save')
        ->assertHasErrors('templateId');

    expect(Equipment::query()->where('name', 'SNEAKY')->exists())->toBeFalse();
});

it('creates a device from a template on a rack slot, with the template height', function (): void {
    fromTemplateActor();
    $template = firewallTemplate();
    $rack = rackInTenant();

    Livewire::test(Elevation::class, ['rack' => $rack])
        ->dispatch('slot-clicked', u: 20)
        ->set('templateId', $template->id)
        ->assertSet('positionUHeight', 2)
        ->set('name', 'FW-RACK')
        ->call('saveEquipment')
        ->assertHasNoErrors()
        ->assertSet('showForm', false)
        ->assertSet('templateId', null);

    $eq = Equipment::query()->where('name', 'FW-RACK')->firstOrFail();
    expect($eq->rack_id)->toBe($rack->id)
        ->and($eq->position_u_start)->toBe(20)
        ->and($eq->position_u_height)->toBe(2)
        ->and($eq->template_id)->toBe($template->id)
        ->and($eq->interfaces()->count())->toBe(3);
});

it('clears the chosen template when another slot is opened', function (): void {
    fromTemplateActor();
    $template = firewallTemplate();

    Livewire::test(Elevation::class, ['rack' => rackInTenant()])
        ->dispatch('slot-clicked', u: 5)
        ->set('templateId', $template->id)
        ->call('closeForm')
        ->dispatch('slot-clicked', u: 6)
        ->assertSet('templateId', null)
        ->assertSet('positionUHeight', 1);
});
