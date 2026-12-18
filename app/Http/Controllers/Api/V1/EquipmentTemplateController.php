<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Resources\EquipmentTemplateResource;
use App\Models\EquipmentTemplate;
use App\Support\Tenancy\TenantContext;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

/**
 * Read-only: templates are managed from the web UI. Listed so that API and
 * MCP clients can pick a `template_id` for POST /equipment.
 */
class EquipmentTemplateController extends Controller
{
    /**
     * @OA\Get(
     *   path="/v1/equipment-templates",
     *   tags={"Equipment"},
     *   summary="Template dei dispositivi (globali e del cliente)",
     *   security={{"sanctum":{}}},
     *
     *   @OA\Parameter(ref="#/components/parameters/TenantHeader"),
     *   @OA\Parameter(name="q", in="query", description="Nome, produttore o modello", @OA\Schema(type="string")),
     *   @OA\Parameter(name="type", in="query", @OA\Schema(type="string")),
     *   @OA\Parameter(name="scope", in="query", @OA\Schema(type="string", enum={"global", "tenant"})),
     *   @OA\Parameter(name="per_page", in="query", @OA\Schema(type="integer", maximum=200)),
     *
     *   @OA\Response(response=200, description="Lista paginata")
     * )
     */
    public function index(Request $request): AnonymousResourceCollection
    {
        $this->authorize('viewAny', EquipmentTemplate::class);

        $query = EquipmentTemplate::query()
            ->visibleTo(TenantContext::id())
            ->withCount('interfaces')
            ->when($request->filled('type'), fn ($q) => $q->where('type', $request->string('type')))
            ->when($request->input('scope') === 'global', fn ($q) => $q->whereNull('tenant_id'))
            ->when($request->input('scope') === 'tenant', fn ($q) => $q->whereNotNull('tenant_id'))
            ->when($request->filled('q'), fn ($q) => $q->where(function ($qq) use ($request): void {
                $needle = '%'.$request->string('q').'%';
                $qq->where('name', 'ilike', $needle)
                    ->orWhere('vendor', 'ilike', $needle)
                    ->orWhere('model', 'ilike', $needle);
            }))
            ->orderBy('name');

        return EquipmentTemplateResource::collection($query->paginate(min($request->integer('per_page', 50), 200)));
    }

    /**
     * @OA\Get(
     *   path="/v1/equipment-templates/{id}",
     *   tags={"Equipment"},
     *   summary="Dettaglio di un template, con le interfacce",
     *   security={{"sanctum":{}}},
     *
     *   @OA\Parameter(ref="#/components/parameters/TenantHeader"),
     *   @OA\Parameter(name="id", in="path", required=true, @OA\Schema(type="integer")),
     *
     *   @OA\Response(response=200, description="Template"),
     *   @OA\Response(response=404, description="Non trovato o di un altro cliente")
     * )
     */
    public function show(int $id): EquipmentTemplateResource
    {
        // Another tenant's template is a 404, not a 403: its existence isn't ours to reveal.
        $template = EquipmentTemplate::query()->visibleTo(TenantContext::id())->findOrFail($id);
        $this->authorize('view', $template);

        return new EquipmentTemplateResource($template->load('interfaces')->loadCount('interfaces'));
    }
}
