<?php

declare(strict_types=1);

use App\Actions\Interfaces\CreateKeystonePair;
use App\Actions\Templates\CopyEquipmentTemplate;
use App\Actions\Templates\CreateTemplateFromEquipment;
use App\Actions\Templates\SaveEquipmentTemplate;
use App\Enums\EquipmentType;
use App\Enums\InterfaceMedia;
use App\Enums\InterfacePoe;
use App\Enums\InterfaceType;
use App\Enums\InterfaceVlanMode;
use App\Models\Equipment;
use App\Models\EquipmentTemplate;
use App\Models\EquipmentTemplateInterface;
use App\Models\NetworkInterface;
use App\Models\Tenant;
use App\Models\User;
use App\Support\Tenancy\TenantContext;
use Illuminate\Support\Facades\Storage;

beforeEach(function (): void {
    Storage::fake('public');
});

afterEach(function (): void {
    TenantContext::clear();
});

/**
 * @return array<string, mixed>
 */
function tplRow(string $key, string $name, array $extra = []): array
{
    return array_merge([
        'id' => null,
        'key' => $key,
        'name' => $name,
        'type' => 'ethernet',
        'media' => 'copper',
        'connector' => 'rj45',
        'speed_mbps' => 1000,
        'poe' => 'none',
        'vlan_mode' => 'access',
        'vlan_default' => 1,
        'vlans_allowed' => null,
        'description' => '',
        'backed_by_key' => null,
    ], $extra);
}

function tplAttributes(array $extra = []): array
{
    return array_merge(['name' => 'FW-60F', 'type' => EquipmentType::Firewall, 'position_u_height' => 1, 'mounted' => true], $extra);
}

/**
 * Rows of an existing template, as the editor would send them back.
 *
 * @return list<array<string, mixed>>
 */
function rowsOf(EquipmentTemplate $template): array
{
    return $template->interfaces()->get()->map(fn (EquipmentTemplateInterface $if) => tplRow('r'.$if->id, $if->name, [
        'id' => $if->id,
        'type' => $if->type->value,
        'vlan_mode' => $if->vlan_mode?->value,
        'vlan_default' => $if->vlan_default,
        'backed_by_key' => $if->backed_by_template_interface_id ? 'r'.$if->backed_by_template_interface_id : null,
    ]))->all();
}

it('creates a template with ordered interfaces and resolves the carrier port by key', function (): void {
    $template = app(SaveEquipmentTemplate::class)->execute(null, tplAttributes(), [
        tplRow('a', 'wan'),
        tplRow('b', 'lan', ['vlan_mode' => 'trunk', 'vlans_allowed' => [10, 20]]),
        tplRow('c', 'lan.10', ['type' => 'virtual', 'media' => 'virtual', 'backed_by_key' => 'b', 'vlan_default' => 10]),
    ]);

    $ifs = $template->interfaces()->get()->keyBy('name');
    expect($template->revision)->toBe(1)
        ->and($ifs->pluck('index', 'name')->all())->toBe(['wan' => 1, 'lan' => 2, 'lan.10' => 3])
        ->and($ifs['lan']->vlans_allowed)->toBe([10, 20])
        ->and($ifs['lan.10']->backed_by_template_interface_id)->toBe($ifs['lan']->id);
});

it('drops the carrier on non-virtual rows and on a self reference', function (): void {
    $template = app(SaveEquipmentTemplate::class)->execute(null, tplAttributes(), [
        tplRow('a', 'eth0', ['backed_by_key' => 'b']),
        tplRow('b', 'eth1'),
        tplRow('c', 'v1', ['type' => 'virtual', 'backed_by_key' => 'c']),
    ]);

    expect($template->interfaces()->whereNotNull('backed_by_template_interface_id')->count())->toBe(0);
});

it('applies the passive-port rules on a patch panel', function (): void {
    $template = app(SaveEquipmentTemplate::class)->execute(null, tplAttributes(['name' => 'PP-24', 'type' => EquipmentType::PatchPanel]), [
        tplRow('a', 'p1', ['type' => 'keystone', 'media' => 'wireless', 'poe' => 'pse', 'vlan_mode' => 'trunk', 'vlans_allowed' => [10]]),
        tplRow('b', 'p2', ['type' => 'keystone', 'media' => 'fiber', 'connector' => 'lc']),
    ]);

    [$p1, $p2] = $template->interfaces()->get()->all();
    expect($p1->media)->toBe(InterfaceMedia::Copper)
        ->and($p1->poe)->toBe(InterfacePoe::None)
        ->and($p1->speed_mbps)->toBeNull()
        ->and($p1->vlan_mode)->toBe(InterfaceVlanMode::None)
        ->and($p1->vlan_default)->toBeNull()
        ->and($p1->vlans_allowed)->toBeNull()
        ->and($p2->media)->toBe(InterfaceMedia::Fiber)
        ->and($p2->connector)->toBe('lc');
});

it('clears VLAN fields that the VLAN mode does not use', function (): void {
    $template = app(SaveEquipmentTemplate::class)->execute(null, tplAttributes(), [
        tplRow('a', 'access', ['vlans_allowed' => [10, 20]]),
        tplRow('b', 'none', ['vlan_mode' => 'none', 'vlan_default' => 5]),
    ]);

    $ifs = $template->interfaces()->get()->keyBy('name');
    expect($ifs['access']->vlan_default)->toBe(1)
        ->and($ifs['access']->vlans_allowed)->toBeNull()
        ->and($ifs['none']->vlan_default)->toBeNull();
});

it('refuses duplicate interface names', function (): void {
    app(SaveEquipmentTemplate::class)->execute(null, tplAttributes(), [tplRow('a', 'eth0'), tplRow('b', ' eth0 ')]);
})->throws(InvalidArgumentException::class);

it('syncs the list on update: deletes, renames with a swap and adds rows', function (): void {
    $template = app(SaveEquipmentTemplate::class)->execute(null, tplAttributes(), [
        tplRow('a', 'p1'), tplRow('b', 'p2'), tplRow('c', 'p3'),
    ]);
    [$p1, $p2, $p3] = rowsOf($template);

    $p1['name'] = 'p2';
    $p2['name'] = 'p1';
    $saved = app(SaveEquipmentTemplate::class)->execute($template, [], [$p2, $p1, tplRow('n', 'p4')]);

    $ifs = $saved->interfaces()->get();
    expect($ifs->pluck('name')->all())->toBe(['p1', 'p2', 'p4'])
        ->and($ifs[0]->id)->toBe($p2['id'])
        ->and($ifs[1]->id)->toBe($p1['id'])
        ->and(EquipmentTemplateInterface::query()->whereKey($p3['id'])->exists())->toBeFalse();
});

it('bumps the revision once per save, only when something changed', function (): void {
    $template = app(SaveEquipmentTemplate::class)->execute(null, tplAttributes(), [tplRow('a', 'p1')]);
    $action = app(SaveEquipmentTemplate::class);

    $same = $action->execute($template, ['name' => 'FW-60F'], rowsOf($template));
    expect($same->revision)->toBe(1);

    $rows = rowsOf($same);
    $rows[0]['description'] = 'uplink';
    $changedRows = $action->execute($same, [], $rows);
    expect($changedRows->revision)->toBe(2);

    $both = $action->execute($changedRows, ['model' => 'FG-60F'], array_merge(rowsOf($changedRows), [tplRow('n', 'p2')]));
    expect($both->revision)->toBe(3);
});

it('copies a template into another scope as a new template', function (): void {
    $tenant = Tenant::factory()->create();
    Storage::disk('public')->put('templates/icons/src.svg', '<svg/>');
    $source = app(SaveEquipmentTemplate::class)->execute(null, tplAttributes(['icon_path' => 'templates/icons/src.svg']), [
        tplRow('b', 'lan'),
        tplRow('c', 'lan.10', ['type' => 'virtual', 'backed_by_key' => 'b']),
    ]);
    $source->update(['model' => 'X']);

    $copy = app(CopyEquipmentTemplate::class)->execute($source, $tenant->getKey());

    expect($copy->uuid)->not->toBe($source->uuid)
        ->and($copy->tenant_id)->toBe($tenant->getKey())
        ->and($copy->name)->toBe('FW-60F')
        ->and($copy->revision)->toBe(1)
        ->and($copy->icon_path)->not->toBe($source->icon_path);
    Storage::disk('public')->assertExists($copy->icon_path);

    $ifs = $copy->interfaces()->get()->keyBy('name');
    expect($ifs['lan.10']->backed_by_template_interface_id)->toBe($ifs['lan']->id);

    $again = app(CopyEquipmentTemplate::class)->execute($source, $tenant->getKey());
    expect($again->name)->toBe('FW-60F (copia)');
    $third = app(CopyEquipmentTemplate::class)->execute($source, $tenant->getKey());
    expect($third->name)->toBe('FW-60F (copia 2)');
});

it('turns a device into a template with one row per keystone port and no unit data', function (): void {
    $tenant = Tenant::factory()->create();
    /** @var User $user */
    $user = User::factory()->create();
    $user->forceFill(['role' => 'admin'])->save();
    actingAsInTenant($user, $tenant);

    Storage::disk('public')->put("icons/{$tenant->id}/equipment/pp.svg", '<svg/>');
    $pp = Equipment::factory()->mountedAt(10, 2)->create([
        'type' => EquipmentType::PatchPanel,
        'vendor' => 'Panduit',
        'model' => 'CP24',
        'serial' => 'SN-1',
        'icon_path' => "icons/{$tenant->id}/equipment/pp.svg",
    ]);
    app(CreateKeystonePair::class)->execute($pp, ['name' => 'p1', 'index' => 1, 'media' => 'fiber', 'connector' => 'lc']);
    app(CreateKeystonePair::class)->execute($pp, ['name' => 'p2', 'index' => 2]);

    $template = app(CreateTemplateFromEquipment::class)->execute($pp, 'Panduit CP24', $tenant->getKey(), $user->id);

    expect($template->type)->toBe(EquipmentType::PatchPanel)
        ->and($template->position_u_height)->toBe(2)
        ->and($template->tenant_id)->toBe($tenant->getKey())
        ->and($template->icon_path)->toStartWith('templates/icons/')
        ->and($template->interfaces()->pluck('name')->all())->toBe(['p1', 'p2'])
        ->and($template->interfaces()->first()->media)->toBe(InterfaceMedia::Fiber);
});

it('keeps backing inside the device and drops backing on another device', function (): void {
    $tenant = Tenant::factory()->create();
    /** @var User $user */
    $user = User::factory()->create();
    $user->forceFill(['role' => 'admin'])->save();
    actingAsInTenant($user, $tenant);

    $fw = Equipment::factory()->create(['type' => EquipmentType::Firewall]);
    $other = Equipment::factory()->create(['type' => EquipmentType::Switch]);
    $lan = NetworkInterface::factory()->create(['equipment_id' => $fw->id, 'name' => 'lan', 'ip_address' => '10.0.0.1/24', 'mac_address' => 'aa:bb:cc:dd:ee:ff']);
    $foreign = NetworkInterface::factory()->create(['equipment_id' => $other->id, 'name' => 'x']);
    NetworkInterface::factory()->create(['equipment_id' => $fw->id, 'name' => 'lan.10', 'type' => InterfaceType::Virtual, 'backed_by_interface_id' => $lan->id]);
    NetworkInterface::factory()->create(['equipment_id' => $fw->id, 'name' => 'ext', 'type' => InterfaceType::Virtual, 'backed_by_interface_id' => $foreign->id]);

    $template = app(CreateTemplateFromEquipment::class)->execute($fw, 'FW', null);
    $ifs = $template->interfaces()->get()->keyBy('name');

    expect($template->isGlobal())->toBeTrue()
        ->and($ifs['lan.10']->backed_by_template_interface_id)->toBe($ifs['lan']->id)
        ->and($ifs['ext']->backed_by_template_interface_id)->toBeNull();
});

it('deletes the icon file together with the template', function (): void {
    Storage::disk('public')->put('templates/icons/x.svg', '<svg/>');
    $template = EquipmentTemplate::factory()->create(['icon_path' => 'templates/icons/x.svg']);

    $template->delete();

    Storage::disk('public')->assertMissing('templates/icons/x.svg');
});
