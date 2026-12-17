<?php

declare(strict_types=1);

namespace App\Policies;

use App\Models\EquipmentTemplate;
use App\Models\User;

/**
 * Templates are managed by admin (via Gate::before) and tecnico, globals
 * included; clienti never create devices, so they don't see templates.
 * A tenant template is reachable only from its own tenant.
 */
class EquipmentTemplatePolicy
{
    public function viewAny(User $user): bool
    {
        return $user->canManageData();
    }

    public function view(User $user, EquipmentTemplate $template): bool
    {
        return $user->canManageData() && $this->reachable($user, $template);
    }

    /**
     * Using a template to create a device.
     */
    public function use(User $user, EquipmentTemplate $template): bool
    {
        return $this->view($user, $template);
    }

    public function create(User $user): bool
    {
        return $user->canManageData();
    }

    public function update(User $user, EquipmentTemplate $template): bool
    {
        return $this->view($user, $template);
    }

    public function delete(User $user, EquipmentTemplate $template): bool
    {
        return $this->view($user, $template);
    }

    public function export(User $user, EquipmentTemplate $template): bool
    {
        return $this->view($user, $template);
    }

    public function import(User $user): bool
    {
        return $user->canManageData();
    }

    private function reachable(User $user, EquipmentTemplate $template): bool
    {
        return $template->isGlobal()
            || (int) $template->tenant_id === (int) $user->current_tenant_id;
    }
}
