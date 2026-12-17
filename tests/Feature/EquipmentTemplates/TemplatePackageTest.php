<?php

declare(strict_types=1);

use App\Enums\EquipmentType;
use App\Enums\InterfaceMedia;
use App\Enums\InterfaceType;
use App\Livewire\Templates\Import as TemplatesImport;
use App\Models\EquipmentTemplate;
use App\Models\EquipmentTemplateInterface;
use App\Models\Import;
use App\Models\Tenant;
use App\Models\User;
use App\Services\Templates\Package\InvalidTemplatePackageException;
use App\Services\Templates\Package\TemplatePackageExporter;
use App\Services\Templates\Package\TemplatePackageImporter;
use App\Services\Templates\Package\TemplatePackageReader;
use App\Support\Tenancy\TenantContext;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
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
function pkgActor(string $role = 'tecnico'): array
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
 * Global firewall template with an SVG icon, a trunk port and a VLAN
 * sub-interface carried by it.
 */
function pkgFirewall(string $name = 'FG-100F'): EquipmentTemplate
{
    Storage::disk('public')->put('templates/icons/fw.svg', '<svg xmlns="http://www.w3.org/2000/svg"><rect width="1" height="1"/></svg>');
    $t = EquipmentTemplate::factory()->create([
        'name' => $name, 'type' => EquipmentType::Firewall, 'vendor' => 'Fortinet', 'model' => 'FG-100F',
        'position_u_height' => 1, 'custom_fields' => ['ha' => 'a-p'], 'icon_path' => 'templates/icons/fw.svg',
    ]);
    $lan = EquipmentTemplateInterface::factory()->create(['equipment_template_id' => $t->id, 'name' => 'lan', 'index' => 1, 'vlan_mode' => 'trunk', 'vlans_allowed' => [10, 20]]);
    EquipmentTemplateInterface::factory()->create([
        'equipment_template_id' => $t->id, 'name' => 'lan.10', 'index' => 2,
        'type' => InterfaceType::Virtual, 'media' => InterfaceMedia::Virtual,
        'backed_by_template_interface_id' => $lan->id, 'vlan_default' => 10,
    ]);

    return $t;
}

/**
 * Builds a package zip by hand, for malformed / hostile inputs.
 *
 * @param  array<string, mixed>|string|null  $manifest
 * @param  array<string, string>  $files
 */
function pkgZip(array|string|null $manifest, array $files = []): string
{
    $path = tempnam(sys_get_temp_dir(), 'pkg-test-');
    $zip = new ZipArchive;
    $zip->open($path, ZipArchive::OVERWRITE);
    if ($manifest !== null) {
        $zip->addFromString('manifest.json', is_string($manifest) ? $manifest : json_encode($manifest));
    }
    foreach ($files as $name => $content) {
        $zip->addFromString($name, $content);
    }
    $zip->close();

    return $path;
}

/**
 * @return array<string, mixed>
 */
function pkgEntry(array $extra = []): array
{
    return array_merge([
        'uuid' => (string) Str::uuid(),
        'revision' => 1,
        'name' => 'SW-8',
        'type' => 'switch',
        'vendor' => 'X',
        'model' => 'Y',
        'description' => null,
        'position_u_height' => 1,
        'mounted' => true,
        'custom_fields' => (object) [],
        'icon' => null,
        'interfaces' => [['name' => 'p1', 'type' => 'ethernet', 'media' => 'copper', 'speed_mbps' => 1000, 'vlan_mode' => 'access', 'vlan_default' => 1]],
    ], $extra);
}

function pkgManifest(array $entries, int $version = 1): array
{
    return ['format' => 'trama-equipment-templates', 'schema_version' => $version, 'templates' => $entries];
}

function exportRead(iterable $templates)
{
    return app(TemplatePackageReader::class)->read(app(TemplatePackageExporter::class)->export($templates));
}

it('round-trips templates into another tenant keeping identity, interfaces and icon', function (): void {
    [$user, $tenant] = pkgActor();
    $source = pkgFirewall();

    $package = exportRead([$source]);
    expect($package->templates)->toHaveCount(1)
        ->and($package->warnings)->toBe([])
        ->and($package->appVersion)->toBe(config('app.version'));

    $preview = app(TemplatePackageImporter::class)->preview($package, $tenant->id);
    expect($preview[0]['status'])->toBe('new')->and($preview[0]['default'])->toBe('import');

    $summary = app(TemplatePackageImporter::class)->import($package, $tenant->id, [], $user->id);
    expect($summary)->toBe(['created' => 1, 'updated' => 0, 'copied' => 0, 'skipped' => 0]);

    $copy = EquipmentTemplate::query()->where('tenant_id', $tenant->id)->firstOrFail();
    $ifs = $copy->interfaces()->get()->keyBy('name');
    expect($copy->uuid)->toBe($source->uuid)
        ->and($copy->revision)->toBe($source->revision)
        ->and($copy->source)->toBe(EquipmentTemplate::SOURCE_IMPORTED)
        ->and($copy->custom_fields)->toBe(['ha' => 'a-p'])
        ->and($ifs['lan']->vlans_allowed)->toBe([10, 20])
        ->and($ifs['lan.10']->backed_by_template_interface_id)->toBe($ifs['lan']->id)
        ->and($copy->icon_path)->not->toBe($source->icon_path);
    Storage::disk('public')->assertExists($copy->icon_path);

    // Same package again: nothing to do.
    expect(app(TemplatePackageImporter::class)->preview($package, $tenant->id)[0]['status'])->toBe('unchanged');
});

it('imports the same package among the globals and into a tenant', function (): void {
    [$user, $tenant] = pkgActor();
    $path = pkgZip(pkgManifest([pkgEntry()]));
    $package = app(TemplatePackageReader::class)->read($path);

    app(TemplatePackageImporter::class)->import($package, null, [], $user->id);
    app(TemplatePackageImporter::class)->import($package, $tenant->id, [], $user->id);

    expect(EquipmentTemplate::query()->where('uuid', $package->templates[0]['uuid'])->count())->toBe(2);
});

it('offers an update for a newer revision and overwrites keeping matching interface rows', function (): void {
    [$user, $tenant] = pkgActor();
    $source = pkgFirewall();
    app(TemplatePackageImporter::class)->import(exportRead([$source]), $tenant->id, [], $user->id);
    $local = EquipmentTemplate::query()->where('tenant_id', $tenant->id)->firstOrFail();
    $lanId = $local->interfaces()->where('name', 'lan')->value('id');

    $source->update(['model' => 'FG-101F']);
    EquipmentTemplateInterface::factory()->create(['equipment_template_id' => $source->id, 'name' => 'wan', 'index' => 3]);
    $package = exportRead([$source->fresh()]);

    $preview = app(TemplatePackageImporter::class)->preview($package, $tenant->id);
    expect($preview[0]['status'])->toBe('update')->and($preview[0]['default'])->toBe('overwrite');

    $summary = app(TemplatePackageImporter::class)->import($package, $tenant->id, [], $user->id);
    $local->refresh();

    expect($summary['updated'])->toBe(1)
        ->and($local->model)->toBe('FG-101F')
        ->and($local->revision)->toBe($source->fresh()->revision)
        ->and($local->interfaces()->pluck('name')->all())->toBe(['lan', 'lan.10', 'wan'])
        ->and($local->interfaces()->where('name', 'lan')->value('id'))->toBe($lanId);
});

it('flags a locally changed template as a conflict and skips it by default', function (): void {
    [$user, $tenant] = pkgActor();
    $source = pkgFirewall();
    $package = exportRead([$source]);
    app(TemplatePackageImporter::class)->import($package, $tenant->id, [], $user->id);
    EquipmentTemplate::query()->where('tenant_id', $tenant->id)->firstOrFail()->update(['description' => 'local note']);

    $preview = app(TemplatePackageImporter::class)->preview($package, $tenant->id);
    expect($preview[0]['status'])->toBe('conflict')
        ->and($preview[0]['reason'])->toBe('local_newer')
        ->and($preview[0]['default'])->toBe('skip');

    app(TemplatePackageImporter::class)->import($package, $tenant->id, [], $user->id);
    expect(EquipmentTemplate::query()->where('tenant_id', $tenant->id)->value('description'))->toBe('local note');
});

it('resolves a name clash by importing a copy with a new identity', function (): void {
    [$user] = pkgActor();
    EquipmentTemplate::factory()->create(['name' => 'SW-8']);
    $package = app(TemplatePackageReader::class)->read(pkgZip(pkgManifest([pkgEntry()])));

    $preview = app(TemplatePackageImporter::class)->preview($package, null);
    expect($preview[0]['status'])->toBe('conflict')
        ->and($preview[0]['reason'])->toBe('name_taken')
        ->and($preview[0]['actions'])->toBe(['copy', 'skip']);

    // An action not allowed for the status is ignored (treated as skip).
    $summary = app(TemplatePackageImporter::class)->import($package, null, [$package->templates[0]['uuid'] => 'import'], $user->id);
    expect($summary['skipped'])->toBe(1);

    $summary = app(TemplatePackageImporter::class)->import($package, null, [$package->templates[0]['uuid'] => 'copy'], $user->id);
    $copy = EquipmentTemplate::query()->where('name', 'SW-8 (copia)')->firstOrFail();
    expect($summary['copied'])->toBe(1)
        ->and($copy->uuid)->not->toBe($package->templates[0]['uuid'])
        ->and($copy->revision)->toBe(1);
});

it('rejects files that are not valid packages', function (string $case): void {
    $uuid = (string) Str::uuid();
    $path = match ($case) {
        'not a zip' => tap(tempnam(sys_get_temp_dir(), 'x'), fn ($p) => file_put_contents($p, 'hello')),
        'no manifest' => pkgZip(null, ['other.txt' => 'x']),
        'bad json' => pkgZip('{nope'),
        'wrong format' => pkgZip(['format' => 'trama-tenant-export', 'schema_version' => 1, 'templates' => [pkgEntry()]]),
        'newer schema' => pkgZip(pkgManifest([pkgEntry()], 99)),
        'empty' => pkgZip(pkgManifest([])),
        'bad enum' => pkgZip(pkgManifest([pkgEntry(['type' => 'toaster'])])),
        'bad interface' => pkgZip(pkgManifest([pkgEntry(['interfaces' => [['name' => 'p1', 'type' => 'laser', 'media' => 'copper']]])])),
        'duplicate uuid' => pkgZip(pkgManifest([pkgEntry(['uuid' => $uuid]), pkgEntry(['uuid' => $uuid, 'name' => 'Other'])])),
        'dangling backing' => pkgZip(pkgManifest([pkgEntry(['interfaces' => [['name' => 'v', 'type' => 'virtual', 'media' => 'virtual', 'backed_by' => 'ghost']]])])),
    };

    expect(fn () => app(TemplatePackageReader::class)->read($path))->toThrow(InvalidTemplatePackageException::class);
})->with(['not a zip', 'no manifest', 'bad json', 'wrong format', 'newer schema', 'empty', 'bad enum', 'bad interface', 'duplicate uuid', 'dangling backing']);

it('sanitises SVG icons and drops fake or misplaced ones', function (): void {
    [$a, $b, $c] = [(string) Str::uuid(), (string) Str::uuid(), (string) Str::uuid()];
    $path = pkgZip(pkgManifest([
        pkgEntry(['uuid' => $a, 'name' => 'A', 'icon' => "icons/{$a}.svg"]),
        pkgEntry(['uuid' => $b, 'name' => 'B', 'icon' => "icons/{$b}.png"]),
        pkgEntry(['uuid' => $c, 'name' => 'C', 'icon' => '../../.env']),
    ]), [
        "icons/{$a}.svg" => '<svg xmlns="http://www.w3.org/2000/svg" onload="alert(1)"><script>alert(2)</script><rect width="1" height="1"/></svg>',
        "icons/{$b}.png" => '<?php echo "not an image";',
    ]);

    $package = app(TemplatePackageReader::class)->read($path);

    expect($package->icons)->toHaveKey($a)
        ->and($package->icons)->not->toHaveKey($b)
        ->and($package->icons)->not->toHaveKey($c)
        ->and($package->icons[$a]['bytes'])->not->toContain('alert')->toContain('<rect')
        ->and($package->warnings)->toHaveCount(2);
});

it('downloads one template, a selection or a whole tab', function (): void {
    [, $tenant] = pkgActor();
    $a = pkgFirewall('A');
    $b = EquipmentTemplate::factory()->forTenant($tenant)->create(['name' => 'B']);

    $one = $this->get(route('templates.export', ['ids' => [$a->id]]));
    $one->assertOk()->assertDownload('a.trama-templates.zip');
    $package = app(TemplatePackageReader::class)->read($one->baseResponse->getFile()->getPathname());
    expect(array_column($package->templates, 'name'))->toBe(['A'])
        ->and($package->icons)->toHaveKey($a->uuid);

    $both = $this->get(route('templates.export', ['ids' => [$a->id, $b->id]]));
    expect(array_column(app(TemplatePackageReader::class)->read($both->baseResponse->getFile()->getPathname())->templates, 'name'))->toBe(['A', 'B']);

    $tab = $this->get(route('templates.export', ['scope' => 'tenant']));
    expect(array_column(app(TemplatePackageReader::class)->read($tab->baseResponse->getFile()->getPathname())->templates, 'name'))->toBe(['B']);
});

it('never exports another tenant templates and forbids a cliente', function (): void {
    pkgActor();
    $theirs = EquipmentTemplate::factory()->forTenant(Tenant::factory()->create())->create();
    $this->get(route('templates.export', ['ids' => [$theirs->id]]))->assertNotFound();

    pkgActor('cliente');
    EquipmentTemplate::factory()->create();
    $this->get(route('templates.export', ['scope' => 'global']))->assertForbidden();
    $this->get(route('templates.import'))->assertForbidden();
});

it('imports a package through the page and logs it in the import history', function (): void {
    [, $tenant] = pkgActor();
    $entry = pkgEntry();
    $file = UploadedFile::fake()->createWithContent('pack.trama-templates.zip', (string) file_get_contents(pkgZip(pkgManifest([$entry]))));

    Livewire::withQueryParams(['scope' => 'tenant'])
        ->test(TemplatesImport::class)
        ->assertSet('destination', 'tenant')
        ->set('package', $file)
        ->call('toPreview')
        ->assertHasNoErrors()
        ->assertSet('step', 2)
        ->assertSet("choices.{$entry['uuid']}", 'import')
        ->assertSee('SW-8')
        ->call('runImport')
        ->assertRedirect(route('templates.index', ['scope' => 'tenant']));

    expect(EquipmentTemplate::query()->where('tenant_id', $tenant->id)->where('uuid', $entry['uuid'])->exists())->toBeTrue();
    $log = Import::query()->where('type', 'templates')->firstOrFail();
    expect($log->summary['created'])->toBe(1)->and($log->summary['scope'])->toBe('tenant');
});

it('shows the reader error on the page for a bad package', function (): void {
    pkgActor();
    $file = UploadedFile::fake()->createWithContent('bad.zip', (string) file_get_contents(pkgZip(pkgManifest([pkgEntry(['type' => 'toaster'])]))));

    Livewire::test(TemplatesImport::class)
        ->set('package', $file)
        ->call('toPreview')
        ->assertHasErrors('package')
        ->assertSet('step', 1);
});
