<?php

declare(strict_types=1);

use App\Livewire\Connections\Edit;
use App\Models\Connection;
use App\Models\Equipment;
use App\Models\NetworkInterface;
use App\Models\Tenant;
use App\Models\User;
use App\Services\ConnectionService;
use App\Support\Tenancy\TenantContext;
use Livewire\Livewire;

afterEach(fn () => TenantContext::clear());

/**
 * A decommissioned cable a→b; when $taken, b is now used by another cable,
 * at its "from" end: the unique indexes do not see that one.
 */
function retiredCable(bool $taken): Connection
{
    $port = fn () => NetworkInterface::factory()->ethernet()->create(['equipment_id' => Equipment::factory()->create()->getKey()]);
    [$a, $b, $c] = [$port(), $port(), $port()];
    $old = app(ConnectionService::class)->connect($a, $b, ['cable_type' => 'utp_cat6']);
    $old->update(['status' => 'decommissioned']);
    if ($taken) {
        app(ConnectionService::class)->connect($b, $c, ['cable_type' => 'utp_cat6']);
    }

    return $old;
}

it('only reactivates a cable from the edit page if its ports are free', function (bool $taken): void {
    actingAsInTenant(User::factory()->create(['role' => 'admin']), Tenant::factory()->create());
    $old = retiredCable($taken);

    $edit = Livewire::test(Edit::class, ['connection' => $old])->set('status', 'active')->call('save');

    $taken ? $edit->assertHasErrors('status') : $edit->assertHasNoErrors();
    expect($old->fresh()->status->value)->toBe($taken ? 'decommissioned' : 'active');
})->with(['ports free' => false, 'port taken' => true]);

it('only reactivates a cable from the API if its ports are free', function (bool $taken): void {
    ['tenant' => $tenant, 'token' => $token] = apiUser();
    TenantContext::setId($tenant->getKey());
    $old = retiredCable($taken);

    $this->withHeaders(apiHeaders($token, $tenant->getKey()))
        ->patchJson("/api/v1/connections/{$old->getKey()}", ['status' => 'active', 'cable_label' => 'x'])
        ->assertStatus($taken ? 422 : 200);

    expect($old->fresh()->status->value)->toBe($taken ? 'decommissioned' : 'active');
})->with(['ports free' => false, 'port taken' => true]);
