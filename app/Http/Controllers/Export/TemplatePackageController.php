<?php

declare(strict_types=1);

namespace App\Http\Controllers\Export;

use App\Http\Controllers\Controller;
use App\Http\Requests\Templates\ExportTemplatesRequest;
use App\Livewire\Templates\Index;
use App\Models\EquipmentTemplate;
use App\Services\Templates\Package\TemplatePackageExporter;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class TemplatePackageController extends Controller
{
    public function __invoke(ExportTemplatesRequest $request, TemplatePackageExporter $exporter): BinaryFileResponse
    {
        $tenantId = $request->user()?->current_tenant_id;
        $tenantId = $tenantId !== null ? (int) $tenantId : null;

        $query = EquipmentTemplate::query()->visibleTo($tenantId)->orderBy('name');
        $scope = $request->validated('scope');
        if ($request->has('ids')) {
            $query->whereIn('id', array_map('intval', (array) $request->validated('ids')));
        } elseif ($scope === Index::SCOPE_TENANT) {
            $query->where('tenant_id', $tenantId ?? 0);
        } else {
            $query->whereNull('tenant_id');
        }

        $templates = $query->get();
        abort_if($templates->isEmpty(), 404);
        foreach ($templates as $template) {
            $this->authorize('export', $template);
        }

        $name = $templates->count() === 1
            ? Str::slug($templates->first()->name) ?: 'template'
            : 'trama-templates-'.($scope ?? 'selection').'-'.now()->format('Ymd-Hi');

        return response()->download(
            $exporter->export($templates),
            $name.'.trama-templates.zip',
            ['Content-Type' => 'application/zip'],
        )->deleteFileAfterSend();
    }
}
