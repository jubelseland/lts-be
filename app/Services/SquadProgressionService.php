<?php

namespace App\Services;

use App\Exceptions\ApiException;
use App\Models\Squad;
use App\Models\SquadProgressionRule;
use App\Models\User;

final class SquadProgressionService
{
    /** @param array<string, mixed> $attributes */
    public function save(User $user, Squad $fromSquad, array $attributes, ?SquadProgressionRule $rule = null): SquadProgressionRule
    {
        $this->ensureAccess($user, $fromSquad);

        $toSquad = Squad::query()
            ->where('tenant_id', $user->tenant_id)
            ->whereKey($attributes['to_squad_id'])
            ->first();

        if ($toSquad === null) {
            throw new ApiException('RESOURCE_NOT_FOUND', 'Squad tujuan tidak ditemukan', 404);
        }

        $fromSquad->loadMissing('ageClass');
        $toSquad->loadMissing('ageClass');

        if (! $toSquad->is_active
            || $fromSquad->ageClass?->age === null
            || $toSquad->ageClass?->age !== $fromSquad->ageClass->age + 1) {
            throw new ApiException('PROGRESSION_DESTINATION_INVALID', 'Tim tujuan harus aktif dan satu tingkat usia di atas Tim asal', 422);
        }

        $duplicate = SquadProgressionRule::query()
            ->where('tenant_id', $user->tenant_id)
            ->where('from_squad_id', $fromSquad->getKey())
            ->where('is_active', true)
            ->when($rule !== null, fn ($query) => $query->where('id', '!=', $rule->getKey()))
            ->exists();

        if ($duplicate && ($rule === null || $rule->is_active)) {
            throw new ApiException('PROGRESSION_RULE_EXISTS', 'Squad ini sudah memiliki progression rule aktif', 409);
        }

        $data = [
            'tenant_id' => $user->tenant_id,
            'from_squad_id' => $fromSquad->getKey(),
            'to_squad_id' => $toSquad->getKey(),
            'is_active' => (bool) ($attributes['is_active'] ?? true),
        ];

        if ($rule === null) {
            return SquadProgressionRule::query()->create($data);
        }

        $rule->update($data);

        return $rule->refresh();
    }

    public function delete(User $user, SquadProgressionRule $rule): void
    {
        if ($user->tenant_id === null
            || (string) $rule->tenant_id !== (string) $user->tenant_id
            || (! $user->hasRole('admin') && ! $user->hasPermission('squad.progression.manage'))) {
            throw new ApiException('FORBIDDEN_PERMISSION', 'Anda tidak memiliki izin mengelola progression rule', 403);
        }

        $rule->delete();
    }

    private function ensureAccess(User $user, Squad $squad): void
    {
        if ($user->tenant_id === null
            || (string) $squad->tenant_id !== (string) $user->tenant_id
            || (! $user->hasRole('admin') && ! $user->hasPermission('squad.progression.manage'))) {
            throw new ApiException('FORBIDDEN_PERMISSION', 'Anda tidak memiliki izin mengelola progression rule', 403);
        }
    }
}
