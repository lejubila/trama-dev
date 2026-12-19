<?php

declare(strict_types=1);

namespace App\Livewire\Connections;

use App\Enums\ConnectionStatus;
use App\Livewire\Connections\Concerns\EditsCable;
use App\Livewire\Connections\Concerns\ReturnsToOrigin;
use App\Models\Connection;
use App\Models\Tag;
use App\Services\ConnectionService;
use App\Support\CableColors;
use Illuminate\Contracts\View\View;
use Illuminate\Validation\Rule;
use InvalidArgumentException;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Url;
use Livewire\Component;

#[Layout('layouts.app')]
class Edit extends Component
{
    use EditsCable, ReturnsToOrigin;

    public Connection $connection;

    public string $status = '';

    /** When ?from_equipment=<id> lands on the page, save/cancel returns to
     *  that equipment's Connessioni tab instead of the global list. */
    #[Url(as: 'from_equipment')]
    public ?int $fromEquipmentId = null;

    public function mount(Connection $connection): void
    {
        $this->authorize('update', $connection);

        $this->connection = $connection;
        $this->fillCable($connection);
        $this->status = $connection->status?->value ?? ConnectionStatus::Active->value;
    }

    public function save(ConnectionService $service): void
    {
        $this->resetValidation();

        $this->validate([
            ...$this->cableRules(),
            'status' => ['required', Rule::enum(ConnectionStatus::class)],
        ]);

        try {
            $service->update($this->connection, [...$this->cableAttributes(), 'status' => $this->status]);
        } catch (InvalidArgumentException $e) {
            $this->addError('status', $e->getMessage());

            return;
        }

        $this->connection->tags()->sync($this->selectedTagIds);

        $this->dispatch('toast', type: 'success', message: __('connections.toast_updated'));
        $this->redirectAfterExit();
    }

    public function render(): View
    {
        $this->connection->loadMissing(['fromInterface.equipment', 'toInterface.equipment']);

        return view('livewire.connections.edit', [
            'colorPresets' => CableColors::presets(),
            'statuses' => ConnectionStatus::cases(),
            'allTags' => Tag::query()->orderBy('name')->get(),
        ]);
    }
}
