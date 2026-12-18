<?php

declare(strict_types=1);

use App\Livewire\Icons\Index as IconsIndex;
use App\Livewire\Racks\Photos;
use App\Models\DeviceIcon;
use App\Models\Rack;
use App\Models\RackPhoto;
use App\Models\Room;
use App\Models\Site;
use App\Models\Tenant;
use App\Models\User;
use App\Support\Tenancy\TenantContext;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;

beforeEach(function (): void {
    Storage::fake('public');
    $tenant = Tenant::factory()->create();
    /** @var User $user */
    $user = User::factory()->create();
    $user->forceFill(['role' => 'admin', 'current_tenant_id' => $tenant->getKey()])->save();
    $user->tenants()->attach($tenant);
    actingAsInTenant($user, $tenant);
    $this->tenant = $tenant;
});

afterEach(function (): void {
    TenantContext::clear();
});

function svgUpload(string $name, string $content): UploadedFile
{
    return UploadedFile::fake()->createWithContent($name, $content);
}

it('stores an uploaded SVG icon only after sanitising it', function (string $scope): void {
    Livewire::test(IconsIndex::class)
        ->set("{$scope}Upload.rack", svgUpload('rack.svg', '<svg xmlns="http://www.w3.org/2000/svg" onload="alert(1)"><script>alert(2)</script><a href="javascript:alert(3)"><rect width="4" height="4"/></a></svg>'))
        ->call($scope === 'global' ? 'saveGlobal' : 'saveTenant', 'rack')
        ->assertHasNoErrors();

    $icon = DeviceIcon::query()->where('kind', 'rack')->firstOrFail();
    expect($icon->image_path)->toEndWith('.svg')
        ->and(Storage::disk('public')->get($icon->image_path))->toContain('<rect')->not->toContain('alert')->not->toContain('script');
})->with(['global', 'tenant']);

it('rejects an SVG that cannot be cleaned and stores nothing', function (): void {
    Livewire::test(IconsIndex::class)
        ->set('tenantUpload.rack', svgUpload('rack.svg', '<!DOCTYPE svg [<!ENTITY lol "lol">]><svg xmlns="http://www.w3.org/2000/svg">&lol;</svg>'))
        ->call('saveTenant', 'rack')
        ->assertHasErrors('tenantUpload.rack');

    expect(DeviceIcon::query()->count())->toBe(0)
        ->and(Storage::disk('public')->allFiles('icons'))->toBe([]);
});

it('leaves raster images untouched', function (): void {
    $png = UploadedFile::fake()->image('rack.png', 10, 10);
    $bytes = (string) file_get_contents($png->getRealPath());

    Livewire::test(IconsIndex::class)
        ->set('tenantUpload.rack', $png)
        ->call('saveTenant', 'rack')
        ->assertHasNoErrors();

    expect(Storage::disk('public')->get(DeviceIcon::query()->firstOrFail()->image_path))->toBe($bytes);
});

it('sanitises SVG rack photos and rolls back the batch when one is unusable', function (): void {
    $room = Room::factory()->create(['site_id' => Site::factory()->create()->getKey()]);
    $rack = Rack::factory()->create(['room_id' => $room->getKey()]);

    Livewire::test(Photos::class, ['rack' => $rack])
        ->set('newPhotos', [svgUpload('a.svg', '<svg xmlns="http://www.w3.org/2000/svg"><script>x()</script><circle r="2"/></svg>')])
        ->call('savePhotos')
        ->assertHasNoErrors();
    $path = RackPhoto::query()->firstOrFail()->photo_path;
    expect(Storage::disk('public')->get($path))->toContain('<circle')->not->toContain('script');

    Livewire::test(Photos::class, ['rack' => $rack])
        ->set('newPhotos', [UploadedFile::fake()->image('ok.png'), svgUpload('bad.svg', 'not xml at all')])
        ->call('savePhotos')
        ->assertHasErrors('newPhotos');
    expect(RackPhoto::query()->count())->toBe(1)
        ->and(Storage::disk('public')->allFiles('rack-photos'))->toBe([$path]);
});
