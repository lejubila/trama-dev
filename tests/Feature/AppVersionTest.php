<?php

declare(strict_types=1);

use App\Models\Tenant;
use App\Models\User;
use App\Support\Tenancy\TenantContext;

afterEach(function (): void {
    TenantContext::clear();
});

it('reads the app version from the VERSION file as SemVer', function (): void {
    $file = trim((string) file_get_contents(base_path('VERSION')));

    expect(config('app.version'))->toBe($file)
        ->and($file)->toMatch('/^\d+\.\d+\.\d+(-[0-9A-Za-z.-]+)?$/');
});

it('shows the version under the login form', function (): void {
    $this->get(route('login'))
        ->assertOk()
        ->assertSee('v'.config('app.version'));
});

it('shows the version in the sidebar of the authenticated layout', function (): void {
    $tenant = Tenant::factory()->create();
    /** @var User $user */
    $user = User::factory()->create();
    $user->forceFill(['role' => 'admin', 'current_tenant_id' => $tenant->getKey()])->save();
    $user->tenants()->attach($tenant);
    actingAsInTenant($user, $tenant);

    $this->get(route('dashboard'))
        ->assertOk()
        ->assertSee('data-testid="app-version"', false)
        ->assertSee('v'.config('app.version'));
});
