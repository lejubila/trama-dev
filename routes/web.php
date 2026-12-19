<?php

declare(strict_types=1);

use App\Http\Controllers\Export\DocumentPdfController;
use App\Http\Controllers\Export\EquipmentCsvController;
use App\Http\Controllers\Export\TemplatePackageController;
use App\Http\Controllers\Export\TenantArchiveController;
use App\Http\Controllers\GuideFactsController;
use App\Http\Controllers\GuideOfferController;
use App\Http\Controllers\Tenancy\SwitchTenantController;
use App\Livewire\Audit\Trail as AuditTrail;
use App\Livewire\Connections\Bench as ConnectionsBench;
use App\Livewire\Connections\Edit as ConnectionsEdit;
use App\Livewire\Connections\Index as ConnectionsIndex;
use App\Livewire\Connections\Wizard as ConnectionsWizard;
use App\Livewire\Dashboard\Index as DashboardIndex;
use App\Livewire\Documents\Editor as DocumentsEditor;
use App\Livewire\Documents\Index as DocumentsIndex;
use App\Livewire\Equipment\Import as EquipmentImport;
use App\Livewire\Equipment\Index as EquipmentIndex;
use App\Livewire\Equipment\Show as EquipmentShow;
use App\Livewire\Icons\Index as IconsIndex;
use App\Livewire\Imports\Index as ImportsIndex;
use App\Livewire\Racks\Index as RacksIndex;
use App\Livewire\Racks\Show as RacksShow;
use App\Livewire\Rooms\PlanEditor as RoomsPlanEditor;
use App\Livewire\Rooms\Show as RoomsShow;
use App\Livewire\Settings\ApiTokens as SettingsApiTokens;
use App\Livewire\Sites\Index as SitesIndex;
use App\Livewire\Sites\Show as SitesShow;
use App\Livewire\Tags\Manager as TagsManager;
use App\Livewire\Templates\Edit as TemplatesEdit;
use App\Livewire\Templates\Import as TemplatesImport;
use App\Livewire\Templates\Index as TemplatesIndex;
use App\Livewire\Tenants\Import as TenantsImport;
use App\Livewire\Tenants\Index as TenantsIndex;
use App\Livewire\Tenants\Manage as TenantsManage;
use App\Livewire\Topology\Graph as TopologyGraph;
use App\Livewire\Topology\SnapshotIndex as TopologySnapshotIndex;
use App\Livewire\Topology\SnapshotShow as TopologySnapshotShow;
use App\Livewire\Users\Index as UsersIndex;
use App\Livewire\Vpn\Index as VpnIndex;
use App\Livewire\Vpn\RemoteAccessShow as VpnRemoteAccessShow;
use App\Livewire\Vpn\SiteToSiteShow as VpnSiteToSiteShow;
use App\Livewire\WifiNetworks\Index as WifiNetworksIndex;
use App\Livewire\WifiNetworks\Show as WifiNetworksShow;
use Illuminate\Support\Facades\Route;

Route::redirect('/', '/dashboard');

Route::get('dashboard', DashboardIndex::class)
    ->middleware(['auth'])
    ->name('dashboard');

Route::view('profile', 'profile')
    ->middleware(['auth'])
    ->name('profile');

Route::middleware(['auth'])->group(function (): void {
    // Tenancy
    Route::post('tenant/switch/{tenant}', SwitchTenantController::class)->name('tenant.switch');
    Route::post('guide/offer/dismiss', GuideOfferController::class)->name('guide.offer.dismiss');
    Route::get('guide/facts', GuideFactsController::class)->name('guide.facts');
    Route::get('tenants', TenantsIndex::class)->name('tenants.index');
    Route::get('tenants/{tenant}/manage', TenantsManage::class)->name('tenants.manage');
    Route::get('tenants/import', TenantsImport::class)->name('tenants.import');
    Route::get('tenants/{tenant}/export.zip', TenantArchiveController::class)->name('tenants.export');

    // Sites
    Route::get('sites', SitesIndex::class)->name('sites.index');
    Route::get('sites/{site}', SitesShow::class)->name('sites.show');

    // Rooms
    Route::get('rooms/{room}', RoomsShow::class)->name('rooms.show');
    Route::get('rooms/{room}/plan/edit', RoomsPlanEditor::class)->name('rooms.plan.edit');

    // Racks
    Route::get('racks', RacksIndex::class)->name('racks.index');
    Route::get('racks/{rack}', RacksShow::class)->name('racks.show');

    // Equipment
    Route::get('equipment', EquipmentIndex::class)->name('equipment.index');
    Route::get('equipment/import', EquipmentImport::class)->name('equipment.import');
    Route::get('equipment/export.csv', EquipmentCsvController::class)->name('export.equipment.csv');
    Route::get('equipment/template.csv', [EquipmentCsvController::class, 'template'])->name('export.equipment.template');
    Route::get('equipment/{equipment}', EquipmentShow::class)->name('equipment.show');

    // Connections
    Route::get('connections', ConnectionsIndex::class)->name('connections.index');
    Route::get('connections/bench', ConnectionsBench::class)->name('connections.bench');
    Route::get('connections/create', ConnectionsWizard::class)->name('connections.create');
    Route::get('connections/{connection}/edit', ConnectionsEdit::class)->name('connections.edit');

    // Wi-Fi networks
    Route::get('wifi-networks', WifiNetworksIndex::class)->name('wifi-networks.index');
    Route::get('wifi-networks/{network}', WifiNetworksShow::class)->name('wifi-networks.show');

    // VPN
    Route::get('vpns', VpnIndex::class)->name('vpns.index');
    Route::get('vpns/remote-access/{vpn}', VpnRemoteAccessShow::class)->name('vpns.remote-access.show');
    Route::get('vpns/site-to-site/{vpn}', VpnSiteToSiteShow::class)->name('vpns.site-to-site.show');

    // Topology
    Route::get('topology', TopologyGraph::class)->name('topology.index');
    Route::get('topology/snapshots', TopologySnapshotIndex::class)->name('topology.snapshots.index');
    Route::get('topology/snapshots/{snapshot}', TopologySnapshotShow::class)->name('topology.snapshots.show');

    // Documents (customer documentation)
    Route::get('documents', DocumentsIndex::class)->name('documents.index');
    Route::get('documents/create', DocumentsEditor::class)->name('documents.create');
    Route::get('documents/{document}/edit', DocumentsEditor::class)->name('documents.edit');
    Route::get('documents/{document}/pdf', DocumentPdfController::class)->name('documents.pdf');

    // Tags
    Route::get('tags', TagsManager::class)->name('tags.index');

    // Equipment templates (global + per tenant)
    Route::get('templates', TemplatesIndex::class)->name('templates.index');
    Route::get('templates/create', TemplatesEdit::class)->name('templates.create');
    Route::get('templates/import', TemplatesImport::class)->name('templates.import');
    Route::get('templates/export.zip', TemplatePackageController::class)->name('templates.export');
    Route::get('templates/{template}/edit', TemplatesEdit::class)->name('templates.edit');

    // Icons library
    Route::get('icons', IconsIndex::class)->name('icons.index');

    // Imports history
    Route::get('imports', ImportsIndex::class)->name('imports.index');

    // Audit
    Route::get('audit', AuditTrail::class)->name('audit.index');

    // Users (admin only — gated by UserPolicy::viewAny in component mount)
    Route::get('users', UsersIndex::class)->name('users.index');

    // Settings
    Route::get('settings/api-tokens', SettingsApiTokens::class)->middleware('demo.disabled')->name('settings.api-tokens');
});

require __DIR__.'/auth.php';
