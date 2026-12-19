<?php

declare(strict_types=1);

namespace App\Livewire\Connections\Concerns;

use App\Models\Connection;
use App\Support\CableColors;
use App\Validation\TenantExists;

/**
 * Cable fields shared by the connection wizard, the
 * edit page and the patching bench.
 */
trait EditsCable
{
    public string $cableType = 'utp_cat6';

    public ?string $cableLengthM = null;

    public string $cableLabel = '';

    public string $color = '';

    public string $notes = '';

    public ?string $establishedAt = null;

    /** @var array<int, int|string> */
    public array $selectedTagIds = [];

    /**
     * @return array<string, mixed>
     */
    protected function cableRules(): array
    {
        return [
            'cableType' => 'required|string|max:30',
            'cableLengthM' => 'nullable|numeric|min:0',
            'cableLabel' => 'nullable|string|max:80',
            'color' => ['nullable', 'string', 'regex:'.CableColors::HEX_REGEX],
            'notes' => 'nullable|string|max:5000',
            'establishedAt' => 'nullable|date',
            'selectedTagIds' => 'array',
            'selectedTagIds.*' => ['integer', TenantExists::in('tags', softDeletes: false)],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    protected function cableAttributes(): array
    {
        return [
            'cable_type' => $this->cableType,
            'cable_length_m' => $this->cableLengthM !== null && $this->cableLengthM !== '' ? (float) $this->cableLengthM : null,
            'cable_label' => $this->cableLabel !== '' ? $this->cableLabel : null,
            'color' => $this->color !== '' ? $this->color : null,
            'notes' => $this->notes !== '' ? $this->notes : null,
            'established_at' => $this->establishedAt !== null && $this->establishedAt !== '' ? $this->establishedAt : null,
        ];
    }

    private function fillCable(Connection $connection): void
    {
        $this->cableType = $connection->cable_type;
        $this->cableLengthM = $connection->cable_length_m !== null ? (string) $connection->cable_length_m : null;
        $this->cableLabel = $connection->cable_label ?? '';
        $this->color = $connection->color ?? '';
        $this->notes = $connection->notes ?? '';
        $this->establishedAt = $connection->established_at?->format('Y-m-d');
        $this->selectedTagIds = $connection->tags()->pluck('tags.id')->all();
    }
}
