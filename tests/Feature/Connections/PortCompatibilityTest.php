<?php

declare(strict_types=1);

use App\Enums\EquipmentType;
use App\Models\Equipment;
use App\Models\NetworkInterface;
use App\Models\Rack;
use App\Services\Connections\PortCompatibility;

/** Unsaved port: the rules only read the models. */
function port(string $media = 'copper', ?string $side = null, ?Equipment $on = null): NetworkInterface
{
    return (new NetworkInterface(['media' => $media, 'side' => $side]))->setRelation('equipment', $on);
}

function placed(EquipmentType $type, ?int $rack, ?int $room): Equipment
{
    $equipment = new Equipment(['type' => $type, 'rack_id' => $rack, 'room_id' => $rack === null ? $room : null]);

    return $equipment->setRelation('rack', $rack === null ? null : new Rack(['room_id' => $room]));
}

it('matches media and side in both directions', function (array $a, array $b, bool $expected): void {
    $rules = new PortCompatibility;

    expect($rules->compatible(port(...$a), port(...$b)))->toBe($expected)
        ->and($rules->compatible(port(...$b), port(...$a)))->toBe($expected)
        // The browser compares the kinds instead.
        ->and($rules->kind(port(...$a)) === $rules->kind(port(...$b)))->toBe($expected);
})->with([
    'copper ports' => [['copper'], ['copper'], true],
    'fiber ports' => [['fiber'], ['fiber'], true],
    'copper with fiber' => [['copper'], ['fiber'], false],
    'port with front' => [['copper'], ['copper', 'front'], true],
    'front with front' => [['copper', 'front'], ['copper', 'front'], true],
    'port with rear' => [['copper'], ['copper', 'rear'], false],
    'front with rear' => [['copper', 'front'], ['copper', 'rear'], false],
    'rear with rear' => [['fiber', 'rear'], ['fiber', 'rear'], true],
    'rear copper with rear fiber' => [['copper', 'rear'], ['fiber', 'rear'], false],
]);

it('calls nearby the same rack, or the same room outside a rack', function (
    EquipmentType $type, ?int $rack, ?string $side, ?int $toRack, ?int $toRoom, bool $expected,
): void {
    $from = port(side: $side, on: placed($type, $rack, 10));
    $to = port(side: $side, on: placed(EquipmentType::PatchPanel, $toRack, $toRoom));

    expect((new PortCompatibility)->nearby($from, $to))->toBe($expected);
})->with([
    'same rack' => [EquipmentType::Switch, 1, null, 1, 10, true],
    'another rack of the room' => [EquipmentType::Switch, 1, null, 2, 10, false],
    'racked to unracked, same room' => [EquipmentType::Switch, 1, null, null, 10, true],
    'racked to unracked, other room' => [EquipmentType::Switch, 1, null, null, 11, false],
    'unracked to unracked, same room' => [EquipmentType::Switch, null, null, null, 10, true],
    'unracked to racked, same room' => [EquipmentType::Switch, null, null, 1, 10, false],
    'target without a place' => [EquipmentType::Switch, 1, null, null, null, false],
    'patch panel rear, other rack' => [EquipmentType::PatchPanel, 1, 'rear', 2, 10, false],
    'wall outlet rear, anywhere' => [EquipmentType::WallOutlet, null, 'rear', 2, 11, true],
    'wall outlet front, other room' => [EquipmentType::WallOutlet, null, 'front', null, 11, false],
]);
