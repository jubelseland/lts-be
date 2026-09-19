<?php

namespace App\Policies;

use App\Models\Tenant;
use App\Models\User;

class TenantPolicy
{
    public function view(User $user, Tenant $tenant): bool
    {
        return $this->belongsToUser($user, $tenant)
            && ($user->hasRole('admin') || $user->hasPermission('tenant.profile.view'));
    }

    public function update(User $user, Tenant $tenant): bool
    {
        return $this->belongsToUser($user, $tenant)
            && ($user->hasRole('admin')
                || $user->hasPermission('tenant.profile.update')
                || $user->hasPermission('tenant.settings.update')
                || $user->hasPermission('tenant.attendance_settings.update'));
    }

    private function belongsToUser(User $user, Tenant $tenant): bool
    {
        return $user->is_active && (string) $user->tenant_id === (string) $tenant->getKey();
    }
}
