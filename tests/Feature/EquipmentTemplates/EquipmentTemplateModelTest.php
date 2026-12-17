<?php

declare(strict_types=1);

use App\Models\Equipment;
use App\Models\EquipmentTemplate;
use App\Models\EquipmentTemplateInterface;
use App\Models\Tenant;
use App\Models\User;
use App\Support\Tenancy\TenantContext;
use Illuminate\Database\QueryException;

afterEach(function (): void {
    TenantContext::clear();
});

function templateUser(string $role, Tenant $tenant): User
{
    /** @var User $user */
    $user = User::factory()->create();
    $user->forceFill(['role' => $role, 'current_tenant_id' => $tenant->getKey()])->save();
    $user->tenants()->attach($tenant);

    return $user;
}

it('shows global templates to every tenant and tenant templates only to their own', function (): void {
    $a = Tenant::factory()->create();
    $b = Tenant::factory()->create();
    $global = EquipmentTemplate::factory()->create();
    $ofA = EquipmentTemplate::factory()->forTenant($a)->create();
    $ofB = EquipmentTemplate::factory()->forTenant($b)->create();

    TenantContext::setId($a->getKey());
    $visible = EquipmentTemplate::query()->visibleTo()->pluck('id')->all();

    expect($visible)->toContain($global->id, $ofA->id)
        ->not->toContain($ofB->id);

    expect(EquipmentTemplate::query()->visibleTo($b->getKey())->pluck('id')->all())
        ->toContain($global->id, $ofB->id)
        ->not->toContain($ofA->id);
});

it('shows only global templates when no tenant is active', function (): void {
    $tenant = Tenant::factory()->create();
    $global = EquipmentTemplate::factory()->create();
    EquipmentTemplate::factory()->forTenant($tenant)->create();

    expect(EquipmentTemplate::query()->visibleTo()->pluck('id')->all())->toBe([$global->id]);
});

it('forbids two global templates with the same name', function (): void {
    EquipmentTemplate::factory()->create(['name' => 'USW-24']);
    EquipmentTemplate::factory()->create(['name' => 'USW-24']);
})->throws(QueryException::class);

it('forbids two templates with the same name in the same tenant', function (): void {
    $tenant = Tenant::factory()->create();
    EquipmentTemplate::factory()->forTenant($tenant)->create(['name' => 'USW-24']);
    EquipmentTemplate::factory()->forTenant($tenant)->create(['name' => 'USW-24']);
})->throws(QueryException::class);

it('allows the same name as global and in different tenants', function (): void {
    EquipmentTemplate::factory()->create(['name' => 'USW-24']);
    EquipmentTemplate::factory()->forTenant(Tenant::factory()->create())->create(['name' => 'USW-24']);
    EquipmentTemplate::factory()->forTenant(Tenant::factory()->create())->create(['name' => 'USW-24']);

    expect(EquipmentTemplate::query()->where('name', 'USW-24')->count())->toBe(3);
});

it('assigns a uuid on creation and keeps a given one', function (): void {
    $auto = EquipmentTemplate::factory()->create(['uuid' => null]);
    $given = EquipmentTemplate::factory()->create(['uuid' => '0b6f1c2e-0000-4000-8000-000000000001']);

    expect($auto->uuid)->toMatch('/^[0-9a-f-]{36}$/')
        ->and($given->uuid)->toBe('0b6f1c2e-0000-4000-8000-000000000001');
});

it('bumps the revision when the template data changes, not on a no-op save', function (): void {
    $template = EquipmentTemplate::factory()->create();
    expect($template->revision)->toBe(1);

    $template->save();
    expect($template->fresh()->revision)->toBe(1);

    $template->update(['model' => 'USW-Pro-24']);
    expect($template->fresh()->revision)->toBe(2);
});

it('bumps the revision once when asked after editing interfaces', function (): void {
    $template = EquipmentTemplate::factory()->withPorts(24)->create();
    expect($template->fresh()->revision)->toBe(1);

    $template->bumpRevision();

    expect($template->revision)->toBe(2)
        ->and($template->fresh()->revision)->toBe(2);
});

it('orders interfaces by index and deletes them with the template', function (): void {
    $template = EquipmentTemplate::factory()->create();
    EquipmentTemplateInterface::factory()->create(['equipment_template_id' => $template->id, 'name' => 'b', 'index' => 2]);
    EquipmentTemplateInterface::factory()->create(['equipment_template_id' => $template->id, 'name' => 'a', 'index' => 1]);

    expect($template->interfaces()->pluck('name')->all())->toBe(['a', 'b']);

    $template->delete();

    expect(EquipmentTemplateInterface::query()->count())->toBe(0);
});

it('leaves devices in place when their template is deleted', function (): void {
    $tenant = Tenant::factory()->create();
    actingAsInTenant(templateUser('admin', $tenant), $tenant);
    $template = EquipmentTemplate::factory()->create();
    $device = Equipment::factory()->create(['template_id' => $template->id]);

    expect($device->template->is($template))->toBeTrue();

    $template->delete();

    expect($device->fresh())->not->toBeNull()
        ->and($device->fresh()->template_id)->toBeNull();
});

it('lets admin and tecnico manage global and own-tenant templates', function (string $role): void {
    $tenant = Tenant::factory()->create();
    $user = templateUser($role, $tenant);
    $global = EquipmentTemplate::factory()->create();
    $own = EquipmentTemplate::factory()->forTenant($tenant)->create();

    expect($user->can('viewAny', EquipmentTemplate::class))->toBeTrue()
        ->and($user->can('create', EquipmentTemplate::class))->toBeTrue()
        ->and($user->can('import', EquipmentTemplate::class))->toBeTrue();

    foreach ([$global, $own] as $template) {
        foreach (['view', 'use', 'update', 'delete', 'export'] as $ability) {
            expect($user->can($ability, $template))->toBeTrue("{$role} {$ability}");
        }
    }
})->with(['admin', 'tecnico']);

it('keeps a tecnico out of another tenant templates', function (): void {
    $tenant = Tenant::factory()->create();
    $other = EquipmentTemplate::factory()->forTenant(Tenant::factory()->create())->create();
    $user = templateUser('tecnico', $tenant);

    foreach (['view', 'use', 'update', 'delete', 'export'] as $ability) {
        expect($user->can($ability, $other))->toBeFalse($ability);
    }
});

it('denies every template ability to a cliente', function (): void {
    $tenant = Tenant::factory()->create();
    $user = templateUser('cliente', $tenant);
    $global = EquipmentTemplate::factory()->create();
    $own = EquipmentTemplate::factory()->forTenant($tenant)->create();

    expect($user->can('viewAny', EquipmentTemplate::class))->toBeFalse()
        ->and($user->can('create', EquipmentTemplate::class))->toBeFalse()
        ->and($user->can('import', EquipmentTemplate::class))->toBeFalse();

    foreach ([$global, $own] as $template) {
        foreach (['view', 'use', 'update', 'delete', 'export'] as $ability) {
            expect($user->can($ability, $template))->toBeFalse($ability);
        }
    }
});
