<?php

declare(strict_types=1);

namespace App\Livewire\Templates;

use App\Models\EquipmentTemplate;
use App\Models\Import as ImportRecord;
use App\Models\Tenant;
use App\Services\Templates\Package\InvalidTemplatePackageException;
use App\Services\Templates\Package\TemplatePackage;
use App\Services\Templates\Package\TemplatePackageImporter;
use App\Services\Templates\Package\TemplatePackageReader;
use App\Services\Templates\Package\TemplatePackageSchema;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Log;
use Livewire\Attributes\Layout;
use Livewire\Component;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;
use Livewire\WithFileUploads;
use Throwable;

/**
 * Import of a template package: upload + destination → preview with one
 * action per template → import. The uploaded file is read again at the end:
 * nothing from the preview is trusted.
 */
#[Layout('layouts.app')]
class Import extends Component
{
    use WithFileUploads;

    public int $step = 1;

    /** @var TemporaryUploadedFile|null */
    public $package = null;

    public string $destination = Index::SCOPE_GLOBAL;

    /** @var list<array<string, mixed>> */
    public array $rows = [];

    /** @var array<string, string> uuid => action */
    public array $choices = [];

    /** @var list<string> */
    public array $warnings = [];

    /** @var array{app_version: string|null, exported_at: string|null} */
    public array $source = ['app_version' => null, 'exported_at' => null];

    public ?string $importError = null;

    public function mount(): void
    {
        $this->authorize('import', EquipmentTemplate::class);
        if (request()->query('scope') === Index::SCOPE_TENANT && $this->tenantId() !== null) {
            $this->destination = Index::SCOPE_TENANT;
        }
    }

    public function toPreview(TemplatePackageReader $reader, TemplatePackageImporter $importer): void
    {
        $this->authorize('import', EquipmentTemplate::class);
        $this->validate([
            'package' => 'required|file|mimes:zip|max:'.TemplatePackageSchema::MAX_UPLOAD_KB,
            'destination' => 'required|in:'.Index::SCOPE_GLOBAL.','.Index::SCOPE_TENANT,
        ]);
        if (! $this->checkDestination()) {
            return;
        }

        $package = $this->readPackage($reader);
        if ($package === null) {
            return;
        }

        $this->rows = $importer->preview($package, $this->targetTenantId());
        $this->choices = [];
        foreach ($this->rows as $row) {
            $this->choices[$row['uuid']] = $row['default'];
        }
        $this->warnings = $package->warnings;
        $this->source = ['app_version' => $package->appVersion, 'exported_at' => $package->exportedAt];
        $this->importError = null;
        $this->resetErrorBag();
        $this->step = 2;
    }

    /**
     * Statuses depend on the target scope: recompute them when it changes.
     */
    public function updatedDestination(): void
    {
        if ($this->step === 2) {
            $this->toPreview(app(TemplatePackageReader::class), app(TemplatePackageImporter::class));
        }
    }

    public function runImport(TemplatePackageReader $reader, TemplatePackageImporter $importer): void
    {
        $this->authorize('import', EquipmentTemplate::class);
        if (! $this->checkDestination()) {
            return;
        }

        $package = $this->readPackage($reader);
        if ($package === null) {
            return;
        }

        try {
            $summary = $importer->import($package, $this->targetTenantId(), $this->choices, auth()->id());
        } catch (Throwable $e) {
            Log::error('Template package import failed', ['exception' => $e]);
            $this->importError = __('templates.import_failed');

            return;
        }

        $this->record($summary);
        $this->dispatch('toast', type: 'success', message: __('templates.import_done', $summary));
        $this->redirectRoute('templates.index', ['scope' => $this->destination], navigate: true);
    }

    public function restart(): void
    {
        $this->reset(['step', 'package', 'rows', 'choices', 'warnings', 'source', 'importError']);
        $this->resetErrorBag();
    }

    private function readPackage(TemplatePackageReader $reader): ?TemplatePackage
    {
        if (! $this->package instanceof TemporaryUploadedFile) {
            $this->restart();
            $this->addError('package', __('templates.pkg_err_not_zip'));

            return null;
        }

        try {
            return $reader->read($this->package->getRealPath());
        } catch (InvalidTemplatePackageException $e) {
            $this->step = 1;
            $this->addError('package', $e->getMessage());

            return null;
        }
    }

    private function checkDestination(): bool
    {
        if ($this->destination === Index::SCOPE_TENANT && $this->tenantId() === null) {
            $this->addError('destination', __('templates.no_tenant'));

            return false;
        }

        return true;
    }

    private function targetTenantId(): ?int
    {
        return $this->destination === Index::SCOPE_TENANT ? $this->tenantId() : null;
    }

    private function tenantId(): ?int
    {
        $id = auth()->user()?->current_tenant_id;

        return $id !== null ? (int) $id : null;
    }

    /**
     * The import history is per tenant: a global import is logged under the
     * tenant it was done from, with its scope in the summary.
     *
     * @param  array{created: int, updated: int, copied: int, skipped: int}  $summary
     */
    private function record(array $summary): void
    {
        $tenantId = $this->tenantId();
        if ($tenantId === null) {
            return;
        }

        ImportRecord::create([
            'tenant_id' => $tenantId,
            'user_id' => auth()->id(),
            'type' => 'templates',
            'file_path' => null,
            'status' => 'completed',
            'summary' => $summary + [
                'scope' => $this->destination,
                'file' => $this->package?->getClientOriginalName(),
                'errors' => [],
            ],
        ]);
    }

    public function render(): View
    {
        $tenantId = $this->tenantId();

        return view('livewire.templates.import', [
            'tenant' => $tenantId !== null ? Tenant::query()->find($tenantId) : null,
            'maxMb' => intdiv(TemplatePackageSchema::MAX_UPLOAD_KB, 1024),
        ]);
    }
}
