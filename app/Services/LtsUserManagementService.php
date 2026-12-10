<?php

namespace App\Services;

use App\Models\LtsRole;
use App\Models\LtsUser;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class LtsUserManagementService
{
    /** @param array<string, mixed> $data */
    public function create(array $data, LtsUser $actor): LtsUser
    {
        return DB::transaction(function () use ($data, $actor): LtsUser {
            $this->authorizeActor($actor);
            $roleIds = $this->roleIds($data);
            $this->lockSuperAdminRole();
            $this->authorizeSuperAdminAssignment($actor, $roleIds);

            $user = LtsUser::query()->create($this->userAttributes($data));
            $user->roles()->sync($roleIds);

            return $user->refresh();
        });
    }

    /** @param array<string, mixed> $data */
    public function update(LtsUser $user, array $data, LtsUser $actor): LtsUser
    {
        return DB::transaction(function () use ($user, $data, $actor): LtsUser {
            $this->authorizeActor($actor);
            $roleIds = $this->roleIds($data);
            $this->lockSuperAdminRole();
            $this->protectLastActiveSuperAdmin($user, $roleIds, (bool) ($data['is_active'] ?? $user->is_active));
            $this->authorizeSuperAdminAssignment($actor, $roleIds);

            $user->fill($this->userAttributes($data));
            $user->save();
            $user->roles()->sync($roleIds);
            $user->forgetLtsPermissionCache();

            return $user->refresh();
        });
    }

    /** @param array<string, mixed> $data
     * @return array<string, mixed>
     */
    private function userAttributes(array $data): array
    {
        unset($data['role_ids']);

        if (blank($data['password'] ?? null)) {
            unset($data['password']);
        }

        return $data;
    }

    /** @param array<string, mixed> $data
     * @return list<string>
     */
    private function roleIds(array $data): array
    {
        $submittedRoleIds = $data['role_ids'] ?? [];

        if (! is_array($submittedRoleIds)) {
            throw ValidationException::withMessages(['role_ids' => 'Select one or more valid LTS roles.']);
        }

        $ids = array_values(array_unique(array_map('strval', $submittedRoleIds)));
        $found = LtsRole::query()->whereKey($ids)->pluck('id')->map('strval')->all();

        if (count($found) !== count($ids)) {
            throw ValidationException::withMessages(['role_ids' => 'Satu atau lebih peran LTS yang dipilih tidak valid.']);
        }

        return $ids;
    }

    /** @param list<string> $roleIds */
    private function authorizeSuperAdminAssignment(LtsUser $actor, array $roleIds): void
    {
        $superAdminRoleId = LtsRole::query()->where('key', 'superadmin')->value('id');

        if ($superAdminRoleId !== null && in_array((string) $superAdminRoleId, $roleIds, true) && ! $actor->hasRole('superadmin')) {
            throw ValidationException::withMessages(['role_ids' => 'Hanya Super Admin aktif yang dapat memberikan peran Super Admin yang dilindungi.']);
        }
    }

    private function authorizeActor(LtsUser $actor): void
    {
        if (! $actor->is_active || ! $actor->hasPermission('lts-users.manage')) {
            abort(403);
        }
    }

    /** @param list<string> $roleIds */
    private function protectLastActiveSuperAdmin(LtsUser $user, array $roleIds, bool $isActive): void
    {
        $superAdminRole = LtsRole::query()->where('key', 'superadmin')->first();

        if (! $superAdminRole || ! $user->is_active || ! $user->hasRole('superadmin')) {
            return;
        }

        $remainsSuperAdmin = $isActive && in_array((string) $superAdminRole->getKey(), $roleIds, true);

        if (! $remainsSuperAdmin && $this->activeSuperAdminCount() <= 1) {
            throw ValidationException::withMessages(['role_ids' => 'Super Admin LTS aktif terakhir tidak dapat dinonaktifkan atau dicabut perannya.']);
        }
    }

    private function lockSuperAdminRole(): void
    {
        LtsRole::query()->where('key', 'superadmin')->lockForUpdate()->first();
    }

    private function activeSuperAdminCount(): int
    {
        return LtsUser::query()->where('is_active', true)
            ->whereHas('roles', fn ($query) => $query->where('lts_roles.key', 'superadmin'))
            ->count();
    }
}
