<?php

declare(strict_types=1);

namespace App\Mcp\Tools;

use App\Enums\EquipmentStatus;
use App\Enums\EquipmentType;
use App\Mcp\Payloads;
use App\Mcp\TramaTool;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;

class CreateEquipment extends TramaTool
{
    protected string $name = 'create_equipment';

    protected string $description = 'Create a device. To mount it in a rack pass rack_id, u_start and u_height (check free units with get_rack first), or rack_id and on_top to put it on top of the rack; to place it in a room without a rack pass room_id; otherwise it is created without a location. A virtual machine needs host_equipment_id (its hypervisor). With template_id (see list_equipment_templates) the device is created with all the template\'s ports, and type, vendor, model and u_height default to the template\'s.';

    protected string $ability = 'equipment:create';

    protected function arguments(JsonSchema $schema): array
    {
        return [
            'name' => $schema->string()->max(150)->required(),
            'type' => $schema->string()->enum(EquipmentType::class)->description('Required unless template_id is given.'),
            'template_id' => $schema->integer()->description('Device template to start from (list_equipment_templates). Explicit arguments override the template.'),
            'vendor' => $schema->string(),
            'model' => $schema->string(),
            'serial' => $schema->string(),
            'firmware' => $schema->string(),
            'asset_tag' => $schema->string(),
            'status' => $schema->string()->enum(EquipmentStatus::class),
            'management_ip' => $schema->string()->description('Management IP address.'),
            'description' => $schema->string(),
            'rack_id' => $schema->integer()->description('Rack to mount the device in (see get_rack for free units).'),
            'u_start' => $schema->integer()->min(1)->description('Lowest rack unit occupied. Requires rack_id and u_height.'),
            'u_height' => $schema->integer()->min(1)->description('Number of rack units (1 for most switches).'),
            'side' => $schema->string()->enum(['front', 'rear']),
            'on_top' => $schema->boolean()->description('True to put the device ON TOP of the rack: it takes no rack unit, so do not pass u_start or u_height. Requires rack_id.'),
            'room_id' => $schema->integer()->description('Room (list_rooms) to place the device in WITHOUT a rack, e.g. a wall-mounted switch or a desktop firewall. Moves it out of any rack. Leave it out when mounting in a rack: the rack decides the room.'),
            'host_equipment_id' => $schema->integer()->description('Only for type virtual_machine (required there): the hypervisor the VM runs on. VMs are never rack-mounted.'),
        ];
    }

    protected function execute(Request $request): array
    {
        $tenant = $this->tenant($request);

        return $this->api('POST', 'equipment', $tenant, Payloads::equipment($request->all()));
    }
}
