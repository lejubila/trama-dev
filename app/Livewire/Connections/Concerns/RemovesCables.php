<?php

declare(strict_types=1);

namespace App\Livewire\Connections\Concerns;

use App\Enums\ConnectionStatus;
use App\Models\Connection;

/**
 * Taking a cable away: for good, or keeping it as decommissioned.
 */
trait RemovesCables
{
    public function delete(int $id): void
    {
        $c = Connection::query()->findOrFail($id);
        $this->authorize('delete', $c);
        $c->delete();
        $this->dispatch('cables-changed');
        $this->dispatch('toast', type: 'success', message: __('connections.toast_deleted'));
    }

    public function decommission(int $id): void
    {
        $c = Connection::query()->findOrFail($id);
        $this->authorize('update', $c);
        $c->update(['status' => ConnectionStatus::Decommissioned]);
        $this->dispatch('cables-changed');
        $this->dispatch('toast', type: 'success', message: __('connections.toast_decommissioned'));
    }
}
