<?php

namespace App\Actions\Promotion;

use App\Exceptions\ApiException;
use App\Models\Squad;
use App\Models\SquadProgressionRule;
use App\Models\Student;
use App\Models\StudentSquadMembership;
use App\Models\User;

final class PreviewPromotion
{
    /** @param array<string, mixed> $data */
    public function __invoke(User $user, array $data): array
    {
        $this->ensureAccess($user, 'promotion.preview');
        $overrides = collect($data['overrides'] ?? [])
            ->mapWithKeys(fn (array $override): array => [$override['student_id'] => $override['squad_id']])
            ->all();

        if ($overrides !== [] && ! $user->hasRole('admin') && ! $user->hasPermission('promotion.override_destination')) {
            throw new ApiException('FORBIDDEN_PERMISSION', 'Anda tidak memiliki izin mengubah tujuan promotion', 403);
        }

        foreach ($overrides as $studentId => $squadId) {
            if (! Student::query()->where('tenant_id', $user->tenant_id)->whereKey($studentId)->exists()
                || ! Squad::query()->where('tenant_id', $user->tenant_id)->whereKey($squadId)->exists()) {
                throw new ApiException('PROMOTION_OVERRIDE_INVALID', 'Override promotion tidak valid untuk tenant ini', 422);
            }
        }
        $rows = [];
        $memberships = StudentSquadMembership::query()
            ->where('tenant_id', $user->tenant_id)
            ->where('status', StudentSquadMembership::STATUS_ACTIVE)
            ->with(['student', 'squad.ageClass', 'squad.progressionRulesFrom.toSquad.ageClass'])
            ->get();

        foreach ($memberships as $membership) {
            $override = $overrides[(string) $membership->student_id] ?? null;
            $rule = $membership->squad->progressionRulesFrom->first(fn (SquadProgressionRule $candidate): bool => $candidate->is_active);
            $targetSquadId = $override ?? $rule?->to_squad_id;
            $targetSquad = $targetSquadId === null ? null : Squad::query()
                ->where('tenant_id', $user->tenant_id)
                ->whereKey($targetSquadId)
                ->with('ageClass')
                ->first();

            $isValidDestination = $targetSquad !== null
                && $this->isValidDestination($membership->squad, $targetSquad);

            $rows[] = [
                'student_id' => $membership->student_id,
                'student_name' => $membership->student?->name,
                'from_squad_id' => $membership->squad_id,
                'from_squad_name' => $membership->squad?->name,
                'from_age_class' => $this->ageClassLabel($membership->squad?->ageClass?->age),
                'to_squad_id' => $isValidDestination ? $targetSquad->id : null,
                'to_squad_name' => $targetSquad?->name,
                'to_age_class' => $this->ageClassLabel($targetSquad?->ageClass?->age),
                'status' => ! $isValidDestination ? 'skipped' : ($override === null ? 'ready' : 'overridden'),
            ];
        }

        return $rows;
    }

    private function ensureAccess(User $user, string $permission): void
    {
        if ($user->tenant_id === null || (! $user->hasRole('admin') && ! $user->hasPermission($permission))) {
            throw new ApiException('FORBIDDEN_PERMISSION', 'Anda tidak memiliki izin menjalankan promotion', 403);
        }
    }

    private function isValidDestination(Squad $fromSquad, Squad $toSquad): bool
    {
        $fromAge = $fromSquad->ageClass?->age;
        $toAge = $toSquad->ageClass?->age;

        return $fromAge !== null
            && $toSquad->is_active
            && $toAge === $fromAge + 1;
    }

    private function ageClassLabel(?int $age): ?string
    {
        return $age === null ? null : 'U-' . $age;
    }
}
