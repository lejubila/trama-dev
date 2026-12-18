<?php

declare(strict_types=1);

namespace App\Mcp\Tools;

use App\Enums\EquipmentType;
use App\Mcp\TramaTool;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;

#[IsReadOnly]
class ListEquipmentTemplates extends TramaTool
{
    protected string $name = 'list_equipment_templates';

    protected string $description = 'List the device templates usable for a customer (global ones and the customer\'s own): a template is a device model with its ports, to pass as template_id to create_equipment. Pass template_id here to see its ports.';

    protected string $ability = 'equipment:read';

    protected function arguments(JsonSchema $schema): array
    {
        return [
            'query' => $schema->string()->description('Name, vendor or model contains.'),
            'type' => $schema->string()->enum(EquipmentType::class),
            'template_id' => $schema->integer()->description('Show this one template with all its ports.'),
            'page' => $schema->integer()->min(1),
        ];
    }

    protected function execute(Request $request): array
    {
        $tenant = $this->tenant($request);
        $id = $request->integer('template_id');
        if ($id > 0) {
            return $this->api('GET', "equipment-templates/{$id}", $tenant);
        }

        return $this->api('GET', 'equipment-templates', $tenant, [
            'q' => $request->get('query'),
            'type' => $request->get('type'),
            'page' => $request->get('page'),
            'per_page' => 100,
        ]);
    }
}
