<?php

declare(strict_types=1);

namespace App\Actions\Interfaces;

use App\Enums\EquipmentType;
use App\Enums\InterfaceMedia;
use App\Enums\InterfaceSide;
use App\Enums\InterfaceType;
use App\Models\Equipment;
use App\Models\NetworkInterface;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * Creates the two NetworkInterface rows that together represent a single
 * keystone port on a patch panel or wall outlet: a `front` and a `rear`
 * cross-linked via `paired_interface_id`. The two rows share descriptive
 * attributes (name/index/connector/etc.) but each has its own connection
 * surface so a port can be cabled on both sides independently.
 *
 * @phpstan-type Payload array{
 *   name: string,
 *   index?: int|null,
 *   media?: InterfaceMedia|string|null,
 *   connector?: string|null,
 *   description?: string|null,
 *   status?: string|null,
 * }
 */
class CreateKeystonePair
{
    /**
     * @param  Payload  $payload
     * @return array{0: NetworkInterface, 1: NetworkInterface} [front, rear]
     */
    public function execute(Equipment $equipment, array $payload): array
    {
        $this->assertPassthrough($equipment);

        $name = trim((string) ($payload['name'] ?? ''));
        if ($name === '') {
            throw new InvalidArgumentException('Port name is required.');
        }

        $base = [
            'equipment_id' => $equipment->getKey(),
            'name' => $name,
            'type' => InterfaceType::Keystone,
            'index' => $payload['index'] ?? 0,
            'media' => $this->media($payload['media'] ?? null),
            'connector' => $payload['connector'] ?? null,
            'status' => $payload['status'] ?? 'unknown',
            'poe' => 'none',
            'description' => $payload['description'] ?? null,
        ];

        return DB::transaction(function () use ($base): array {
            $front = NetworkInterface::create($base + ['side' => InterfaceSide::Front]);
            $rear = NetworkInterface::create($base + ['side' => InterfaceSide::Rear]);

            $front->update(['paired_interface_id' => $rear->getKey()]);
            $rear->update(['paired_interface_id' => $front->getKey()]);

            return [$front->refresh(), $rear->refresh()];
        });
    }

    /**
     * Turns an existing, unpaired port of a patch panel / wall outlet into the
     * front half of a keystone pair and creates its rear sibling. Used when a
     * port was first created with another type (e.g. `fiber`): converting it
     * in place keeps any cable already plugged into the front.
     */
    public function pairExisting(NetworkInterface $front): NetworkInterface
    {
        $equipment = $front->equipment;
        if ($equipment === null) {
            throw new InvalidArgumentException('Interface has no equipment.');
        }
        $this->assertPassthrough($equipment);

        if ($front->paired_interface_id !== null) {
            throw new InvalidArgumentException('Interface is already paired.');
        }

        return DB::transaction(function () use ($front): NetworkInterface {
            $front->update([
                'type' => InterfaceType::Keystone,
                'side' => InterfaceSide::Front,
            ]);

            $rear = NetworkInterface::create([
                'equipment_id' => $front->equipment_id,
                'name' => $front->name,
                'type' => InterfaceType::Keystone,
                'index' => $front->index ?? 0,
                'media' => $front->media ?? InterfaceMedia::Copper,
                'connector' => $front->connector,
                'status' => $front->status ?? 'unknown',
                'poe' => 'none',
                'description' => $front->description,
                'side' => InterfaceSide::Rear,
                'paired_interface_id' => $front->getKey(),
            ]);

            $front->update(['paired_interface_id' => $rear->getKey()]);

            return $rear;
        });
    }

    private function assertPassthrough(Equipment $equipment): void
    {
        if (! in_array($equipment->type, [EquipmentType::PatchPanel, EquipmentType::WallOutlet], true)) {
            throw new InvalidArgumentException('Keystone pairs can only be created on patch panels or wall outlets.');
        }
    }

    /**
     * Copper stays the default (RJ45 keystones are the common case); fiber
     * panels/cassettes pass `fiber` so both halves match the media of the
     * cables plugged into them. Wireless/virtual make no sense on a passive
     * port and fall back to copper.
     */
    private function media(InterfaceMedia|string|null $media): InterfaceMedia
    {
        $media = is_string($media) ? InterfaceMedia::tryFrom($media) : $media;

        return $media === InterfaceMedia::Fiber ? InterfaceMedia::Fiber : InterfaceMedia::Copper;
    }
}
