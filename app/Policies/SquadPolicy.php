<?php

namespace App\Policies;

use App\Models\Squad;
use App\Models\User;

class SquadPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->hasRole('admin')
            || $user->hasPermission('squad.view');
    }

    public function view(User $user, Squad $squad): bool
    {
        if ($user->tenant_id === null || $user->tenant_id !== $squad->tenant_id) {
            return false;
        }

        if ($user->hasRole('admin')) {
            return true;
        }

        return $user->hasPermission('squad.view')
            && (! $user->hasRole('pelatih')
                || $user->coachProfile?->squadAssignments()->active()->where('squad_id', $squad->getKey())->exists());
    }

    public function viewPlayers(User $user, Squad $squad): bool
    {
        if ($user->tenant_id === null || $user->tenant_id !== $squad->tenant_id) {
            return false;
        }

        return $this->view($user, $squad);
    }

    public function manage(User $user): bool
    {
        return $user->hasRole('admin') || $user->hasPermission('squad.update');
    }

    public function promote(User $user): bool
    {
        return $user->hasRole('admin') || $user->hasPermission('promotion.execute');
    }
}
