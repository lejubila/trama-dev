<?php

declare(strict_types=1);

namespace App\Livewire\Connections\Concerns;

/**
 * Return trip to the page the wizard or the edit page was opened from.
 */
trait ReturnsToOrigin
{
    /**
     * Back to the originating equipment's Connessioni tab when the page was
     * opened from a device, otherwise to the global connections list.
     */
    private function redirectAfterExit(): void
    {
        if ($this->fromEquipmentId !== null) {
            $this->redirectRoute('equipment.show', [
                'equipment' => $this->fromEquipmentId,
                'tab' => 'connections',
            ], navigate: true);

            return;
        }

        $this->redirectRoute('connections.index', navigate: true);
    }
}
