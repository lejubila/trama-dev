<?php

declare(strict_types=1);

use App\Enums\EquipmentType;
use App\Enums\InterfaceSide;
use App\Models\Equipment;
use App\Models\EquipmentTemplate;
use App\Models\EquipmentTemplateInterface;
use App\Models\NetworkInterface;
use App\Models\Tenant;
use App\Support\Api\TokenAbilities;
use App\Support\Tenancy\TenantContext;

afterEach(function (): void {
    TenantContext::clear();
});

function apiTemplates(array $u): array
{
    $global = EquipmentTemplate::factory()->withPorts(4)->create(['name' => 'SW-4', 'type' => EquipmentType::Switch, 'vendor' => 'HPE', 'model' => '1820', 'position_u_height' => 1]);
    $own = EquipmentTemplate::factory()->forTenant($u['tenant'])->create(['name' => 'PP-2', 'type' => EquipmentType::PatchPanel, 'vendor' => 'Panduit', 'model' => 'CP24', 'position_u_height' => 2]);
    foreach ([1, 2] as $i) {
        EquipmentTemplateInterface::factory()->keystone()->create(['equipment_template_id' => $own->id, 'name' => "p{$i}", 'index' => $i]);
    }
    $foreign = EquipmentTemplate::factory()->forTenant(Tenant::factory()->create())->create(['name' => 'Theirs']);

    return [$global, $own, $foreign];
}

it('lists the global templates and those of the tenant in the header', function (): void {
    $u = apiUser('admin');
    [$global, $own] = apiTemplates($u);
    $h = apiHeaders($u['token'], $u['tenant']->getKey());

    $r = $this->withHeaders($h)->getJson('/api/v1/equipment-templates')->assertOk();
    expect(array_column(array_column($r->json('data'), 'attributes'), 'name'))->toBe(['PP-2', 'SW-4'])
        ->and($r->json('data.1.attributes.interfaces_count'))->toBe(4)
        ->and($r->json('data.1.attributes.scope'))->toBe('global');

    $this->withHeaders($h)->getJson('/api/v1/equipment-templates?scope=tenant')->assertJsonCount(1, 'data');
    $this->withHeaders($h)->getJson('/api/v1/equipment-templates?q=hpe')->assertJsonPath('data.0.attributes.name', 'SW-4');

    $this->withHeaders($h)->getJson("/api/v1/equipment-templates/{$own->id}")
        ->assertOk()
        ->assertJsonPath('data.relationships.interfaces.1.name', 'p2');
});

it('hides another tenant template', function (): void {
    $u = apiUser('admin');
    [, , $foreign] = apiTemplates($u);

    $this->withHeaders(apiHeaders($u['token'], $u['tenant']->getKey()))
        ->getJson("/api/v1/equipment-templates/{$foreign->id}")
        ->assertNotFound();
});

it('needs the equipment read ability and a role that manages data', function (): void {
    $u = apiUser('admin');
    $token = $u['user']->createToken('narrow', [TokenAbilities::make('sites', 'read')])->plainTextToken;
    $this->withHeaders(apiHeaders($token, $u['tenant']->getKey()))->getJson('/api/v1/equipment-templates')->assertForbidden();

    $c = apiUser('cliente');
    $this->withHeaders(apiHeaders($c['token'], $c['tenant']->getKey()))->getJson('/api/v1/equipment-templates')->assertForbidden();
});

it('creates a device from a template, with its interfaces', function (): void {
    $u = apiUser('admin');
    [$global, $own] = apiTemplates($u);
    $h = apiHeaders($u['token'], $u['tenant']->getKey());

    $r = $this->withHeaders($h)->postJson('/api/v1/equipment', ['name' => 'SW-CORE', 'template_id' => $global->id])
        ->assertCreated()
        ->assertJsonPath('data.attributes.kind', 'switch')
        ->assertJsonPath('data.attributes.vendor', 'HPE')
        ->assertJsonPath('data.attributes.template_id', $global->id);
    expect($r->json('data.relationships.interfaces'))->toHaveCount(4);

    // Payload values win over the template; keystones get their rear half.
    $this->withHeaders($h)->postJson('/api/v1/equipment', ['name' => 'PP-A', 'template_id' => $own->id, 'model' => 'Custom'])
        ->assertCreated()
        ->assertJsonPath('data.attributes.model', 'Custom');
    TenantContext::setId($u['tenant']->getKey());
    $pp = Equipment::query()->where('name', 'PP-A')->sole();
    expect(NetworkInterface::query()->where('equipment_id', $pp->id)->where('side', InterfaceSide::Rear)->count())->toBe(2);
});

it('refuses a template the tenant cannot use, and re-templating on update', function (): void {
    $u = apiUser('admin');
    [$global, , $foreign] = apiTemplates($u);
    $h = apiHeaders($u['token'], $u['tenant']->getKey());

    $this->withHeaders($h)->postJson('/api/v1/equipment', ['name' => 'X', 'template_id' => $foreign->id])->assertJsonValidationErrors('template_id');
    $this->withHeaders($h)->postJson('/api/v1/equipment', ['name' => 'X', 'template_id' => 999999])->assertJsonValidationErrors('template_id');
    $this->withHeaders($h)->postJson('/api/v1/equipment', ['name' => 'X'])->assertJsonValidationErrors('type');

    TenantContext::setId($u['tenant']->getKey());
    $eq = Equipment::factory()->create();
    TenantContext::clear();
    $this->withHeaders($h)->patchJson("/api/v1/equipment/{$eq->id}", ['template_id' => $global->id])->assertJsonValidationErrors('template_id');
});
