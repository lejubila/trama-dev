<?php

declare(strict_types=1);

namespace App\Http\Requests\Api\V1;

use App\Enums\EquipmentType;
use App\Models\Equipment;
use App\Validation\EquipmentRules;
use Illuminate\Validation\Rule;

class EquipmentRequest extends ResourceRequest
{
    protected string $model = Equipment::class;

    protected string $routeKey = 'equipment';

    protected function baseRules(): array
    {
        $rules = EquipmentRules::rules();

        // A template only seeds a new device (and supplies its type); an
        // existing device can't be re-templated.
        if ($this->isMethod('POST')) {
            $rules['template_id'] = 'nullable|integer';
            $rules['type'] = ['required_without:template_id', 'nullable', Rule::enum(EquipmentType::class)];
        } else {
            $rules['template_id'] = 'prohibited';
        }

        return $rules;
    }
}
