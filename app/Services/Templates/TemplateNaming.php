<?php

declare(strict_types=1);

namespace App\Services\Templates;

use App\Models\EquipmentTemplate;

/**
 * Template names are unique per scope: among globals, and within one tenant.
 * A global and a tenant template may share a name.
 */
final class TemplateNaming
{
    public function isTaken(string $name, ?int $tenantId, ?int $ignoreId = null): bool
    {
        return EquipmentTemplate::query()
            ->when(
                $tenantId === null,
                fn ($q) => $q->whereNull('tenant_id'),
                fn ($q) => $q->where('tenant_id', $tenantId),
            )
            ->where('name', $name)
            ->when($ignoreId !== null, fn ($q) => $q->whereKeyNot($ignoreId))
            ->exists();
    }

    /**
     * $name if free in the target scope, otherwise "$name (copia)",
     * "$name (copia 2)"…
     */
    public function available(string $name, ?int $tenantId): string
    {
        if (! $this->isTaken($name, $tenantId)) {
            return $name;
        }

        $suffix = __('templates.copy_suffix');
        $candidate = "{$name} ({$suffix})";
        for ($i = 2; $this->isTaken($candidate, $tenantId); $i++) {
            $candidate = "{$name} ({$suffix} {$i})";
        }

        return $candidate;
    }
}
