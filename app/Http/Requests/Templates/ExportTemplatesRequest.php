<?php

declare(strict_types=1);

namespace App\Http\Requests\Templates;

use App\Livewire\Templates\Index;
use App\Models\EquipmentTemplate;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Download of a template package: either the given ids (one template or a
 * selection) or a whole scope (all globals, all of the active tenant).
 */
class ExportTemplatesRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('viewAny', EquipmentTemplate::class) ?? false;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'ids' => 'required_without:scope|array|max:500',
            'ids.*' => 'integer',
            'scope' => 'required_without:ids|in:'.Index::SCOPE_GLOBAL.','.Index::SCOPE_TENANT,
        ];
    }
}
