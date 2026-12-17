<?php

declare(strict_types=1);

use App\Actions\Interfaces\CreateKeystonePair;
use App\Enums\EquipmentType;
use App\Livewire\Equipment\Show as EquipmentShow;
use App\Livewire\Templates\Edit as TemplatesEdit;
use App\Livewire\Templates\Index as TemplatesIndex;
use App\Models\Equipment;
use App\Models\EquipmentTemplate;
use App\Models\EquipmentTemplateInterface;
use App\Models\Tenant;
use App\Models\User;
use App\Support\Tenancy\TenantContext;
use Illuminate\Database\Eloquent\ModelNotFoundException;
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
function templatesActor(string $role): array
{
    $tenant = Tenant::factory()->create();
    /** @var User $user */
    $user = User::factory()->create();
    $user->forceFill(['role' => $role, 'current_tenant_id' => $tenant->getKey()])->save();
    $user->tenants()->attach($tenant);
    actingAsInTenant($user, $tenant);

    return [$user, $tenant];
}

it('lets a tecnico open the list and forbids a cliente', function (): void {
    templatesActor('tecnico');
    $this->get(route('templates.index'))->assertOk()->assertSee(__('templates.title'));

    templatesActor('cliente');
    $this->get(route('templates.index'))->assertForbidden();
    $this->get(route('templates.create'))->assertForbidden();
});

it('lists globals on one tab and only the active tenant templates on the other', function (): void {
    [, $tenant] = templatesActor('tecnico');
    EquipmentTemplate::factory()->create(['name' => 'Global-SW']);
    EquipmentTemplate::factory()->forTenant($tenant)->create(['name' => 'Mine-SW']);
    EquipmentTemplate::factory()->forTenant(Tenant::factory()->create())->create(['name' => 'Theirs-SW']);

    Livewire::test(TemplatesIndex::class)
        ->assertSee('Global-SW')->assertDontSee('Mine-SW')->assertDontSee('Theirs-SW')
        ->call('setScope', 'tenant')
        ->assertSee('Mine-SW')->assertDontSee('Global-SW')->assertDontSee('Theirs-SW');
});

it('duplicates, copies across scopes and deletes from the list', function (): void {
    [, $tenant] = templatesActor('tecnico');
    $global = EquipmentTemplate::factory()->withPorts(2)->create(['name' => 'USW-24']);

    $component = Livewire::test(TemplatesIndex::class)
        ->call('duplicate', $global->id)
        ->call('copyToTenant', $global->id);

    expect(EquipmentTemplate::query()->whereNull('tenant_id')->pluck('name')->sort()->values()->all())->toBe(['USW-24', 'USW-24 (copia)'])
        ->and(EquipmentTemplate::query()->where('tenant_id', $tenant->id)->value('name'))->toBe('USW-24');

    $mine = EquipmentTemplate::query()->where('tenant_id', $tenant->id)->firstOrFail();
    expect($mine->interfaces()->count())->toBe(2);

    $component->call('copyToGlobal', $mine->id)->call('delete', $mine->id);

    expect(EquipmentTemplate::query()->whereNull('tenant_id')->count())->toBe(3)
        ->and(EquipmentTemplate::query()->whereKey($mine->id)->exists())->toBeFalse();
});

it('never reaches a template of another tenant', function (): void {
    templatesActor('tecnico');
    $theirs = EquipmentTemplate::factory()->forTenant(Tenant::factory()->create())->create();

    expect(fn () => Livewire::test(TemplatesIndex::class)->call('delete', $theirs->id))
        ->toThrow(ModelNotFoundException::class);
    $this->get(route('templates.edit', $theirs))->assertForbidden();

    expect(EquipmentTemplate::query()->whereKey($theirs->id)->exists())->toBeTrue();
});

it('creates a global template with bulk-added interfaces from the editor', function (): void {
    templatesActor('tecnico');

    Livewire::withQueryParams(['scope' => 'global'])
        ->test(TemplatesEdit::class)
        ->set('name', 'USW-Lite-8')
        ->set('type', 'switch')
        ->set('vendor', 'Ubiquiti')
        ->call('addRow')
        ->set('rows.0.name', 'Port 1')
        ->set('rows.0.poe', 'pse')
        ->set('bulkPattern', 'Port %')
        ->set('bulkStart', 2)
        ->set('bulkQuantity', 7)
        ->call('addBulk')
        ->assertHasNoErrors()
        ->call('save')
        ->assertHasNoErrors()
        ->assertRedirect(route('templates.index', ['scope' => 'global']));

    $template = EquipmentTemplate::query()->where('name', 'USW-Lite-8')->firstOrFail();
    expect($template->isGlobal())->toBeTrue()
        ->and($template->vendor)->toBe('Ubiquiti')
        ->and($template->interfaces()->count())->toBe(8)
        ->and($template->interfaces()->pluck('poe')->every(fn ($p) => $p->value === 'pse'))->toBeTrue()
        ->and($template->interfaces()->pluck('name')->last())->toBe('Port 8');
});

it('creates a tenant template when opened on the tenant scope', function (): void {
    [, $tenant] = templatesActor('tecnico');

    Livewire::withQueryParams(['scope' => 'tenant'])
        ->test(TemplatesEdit::class)
        ->set('name', 'PP-24')
        ->set('type', 'patch_panel')
        ->set('bulkPattern', 'p%')
        ->set('bulkQuantity', 24)
        ->call('addBulk')
        ->call('save')
        ->assertHasNoErrors();

    $template = EquipmentTemplate::query()->where('name', 'PP-24')->firstOrFail();
    expect($template->tenant_id)->toBe($tenant->id)
        ->and($template->interfaces()->first()->type->value)->toBe('keystone');
});

it('rejects a taken name, a bad VLAN list and a bulk clash', function (): void {
    templatesActor('tecnico');
    EquipmentTemplate::factory()->create(['name' => 'Taken']);

    Livewire::test(TemplatesEdit::class)
        ->set('name', 'Taken')
        ->call('save')
        ->assertHasErrors('name');

    Livewire::test(TemplatesEdit::class)
        ->set('name', 'SW')
        ->call('addRow')
        ->set('rows.0.name', 'Gi1')
        ->set('rows.0.vlan_mode', 'trunk')
        ->set('rows.0.vlans_allowed_text', '10-5')
        ->call('save')
        ->assertHasErrors('rows.0.vlans_allowed_text')
        ->set('bulkPattern', 'Gi%')
        ->set('bulkQuantity', 3)
        ->call('addBulk')
        ->assertHasErrors('bulkPattern');

    expect(EquipmentTemplate::query()->where('name', 'SW')->exists())->toBeFalse();
});

it('edits an existing template: reorders, removes and keeps the carrier link', function (): void {
    [, $tenant] = templatesActor('tecnico');
    $template = EquipmentTemplate::factory()->forTenant($tenant)->create(['name' => 'FW']);
    $lan = EquipmentTemplateInterface::factory()->create(['equipment_template_id' => $template->id, 'name' => 'lan', 'index' => 1]);
    EquipmentTemplateInterface::factory()->create(['equipment_template_id' => $template->id, 'name' => 'wan', 'index' => 2]);
    EquipmentTemplateInterface::factory()->create([
        'equipment_template_id' => $template->id, 'name' => 'lan.10', 'index' => 3,
        'type' => 'virtual', 'backed_by_template_interface_id' => $lan->id,
    ]);

    Livewire::test(TemplatesEdit::class, ['template' => $template])
        ->assertSet('rows.2.backed_by_key', 'r'.$lan->id)
        ->call('moveRow', 1, -1)
        ->call('removeRow', 2)
        ->call('save')
        ->assertHasNoErrors();

    $ifs = $template->interfaces()->get();
    expect($ifs->pluck('name')->all())->toBe(['wan', 'lan'])
        ->and($template->fresh()->revision)->toBe(2);
});

it('saves a device as a tenant template from its page', function (): void {
    [, $tenant] = templatesActor('tecnico');
    $pp = Equipment::factory()->create(['type' => EquipmentType::PatchPanel, 'vendor' => 'Panduit', 'model' => 'CP24']);
    app(CreateKeystonePair::class)->execute($pp, ['name' => 'p1', 'media' => 'fiber']);

    Livewire::test(EquipmentShow::class, ['equipment' => $pp])
        ->call('openSaveAsTemplate')
        ->assertSet('templateName', 'Panduit CP24')
        ->assertSet('templateScope', 'tenant')
        ->call('saveAsTemplate')
        ->assertHasNoErrors();

    $template = EquipmentTemplate::query()->where('name', 'Panduit CP24')->firstOrFail();
    expect($template->tenant_id)->toBe($tenant->id)
        ->and($template->interfaces()->count())->toBe(1);
});

it('saves a device as a global template and refuses a taken name', function (): void {
    templatesActor('tecnico');
    EquipmentTemplate::factory()->create(['name' => 'Taken']);
    $sw = Equipment::factory()->create(['type' => EquipmentType::Switch]);

    Livewire::test(EquipmentShow::class, ['equipment' => $sw])
        ->call('openSaveAsTemplate')
        ->set('templateScope', 'global')
        ->set('templateName', 'Taken')
        ->call('saveAsTemplate')
        ->assertHasErrors('templateName')
        ->set('templateName', 'SW model')
        ->call('saveAsTemplate')
        ->assertHasNoErrors();

    expect(EquipmentTemplate::query()->whereNull('tenant_id')->where('name', 'SW model')->exists())->toBeTrue();
});

it('hides save-as-template from a cliente', function (): void {
    templatesActor('cliente');
    $sw = Equipment::factory()->create(['type' => EquipmentType::Switch]);

    Livewire::test(EquipmentShow::class, ['equipment' => $sw])
        ->assertDontSee(__('templates.save_as_template'))
        ->call('openSaveAsTemplate')
        ->assertForbidden();
});

it('builds the export link from the ticked rows and clears it on tab change', function (): void {
    templatesActor('tecnico');
    $a = EquipmentTemplate::factory()->create(['name' => 'A']);
    $b = EquipmentTemplate::factory()->create(['name' => 'B']);

    Livewire::test(TemplatesIndex::class)
        ->set('selected', [(string) $a->id, (string) $b->id])
        ->assertSee(e(route('templates.export', ['ids' => [$a->id, $b->id]])), false)
        ->call('setScope', 'tenant')
        ->assertSet('selected', []);
});
