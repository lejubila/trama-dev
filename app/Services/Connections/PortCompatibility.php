<?php

declare(strict_types=1);

namespace App\Services\Connections;

use App\Enums\EquipmentType;
use App\Models\NetworkInterface;

/**
 * Which ports make sense at the two ends of a cable. Advice for the UI, not
 * a constraint: the user may still confirm an unusual cable. What can never
 * be saved is checked by ConnectionService and the Connection model.
 */
class PortCompatibility
{
    /**
     * Same media, and a rear only with a rear: backbone cables run between
     * the backs of patch panels and wall outlets, patch cords never do.
     */
    public function compatible(NetworkInterface $a, NetworkInterface $b): bool
    {
        return $a->media === $b->media && $a->isRear() === $b->isRear();
    }

    /**
     * Same rack, or standing outside a rack in the room of $from. Only keeps
     * a long list of destinations short: it says nothing about the cable,
     * since backbones link different racks and rooms.
     */
    public function nearby(NetworkInterface $from, NetworkInterface $to): bool
    {
        $origin = $from->equipment;

        // The back of a wall outlet always goes somewhere else.
        if ($from->isRear() && $origin?->type !== EquipmentType::PatchPanel) {
            return true;
        }

        $target = $to->equipment;
        if ($origin === null || $target === null) {
            return false;
        }
        if ($target->rack_id !== null) {
            return $target->rack_id === $origin->rack_id;
        }

        return $target->room_id !== null && $target->room_id === $origin->locationRoomId();
    }
}
