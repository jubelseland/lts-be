<?php

namespace App\Actions\Promotion;

use App\Exceptions\ApiException;
use App\Models\PromotionRun;
use App\Models\Squad;
use App\Models\Student;
use App\Models\StudentSquadMembership;
use App\Models\User;
use Illuminate\Support\Facades\DB;

final class ExecutePromotion
{
    /** @param array<string, mixed> $data */
    public function __invoke(User $user, array $data): PromotionRun
    {
        if ($user->tenant_id === null || (! $user->hasRole('admin') && ! $user->hasPermission('promotion.execute'))) {
            throw new ApiException('FORBIDDEN_PERMISSION', 'Anda tidak memiliki izin menjalankan promotion', 403);
        }

        return DB::transaction(function () use ($user, $data): PromotionRun {
            $existing = PromotionRun::query()
                ->where('tenant_id', $user->tenant_id)
                ->whereDate('effective_date', $data['effective_date'])
                ->lockForUpdate()
                ->first();

            if ($existing !== null) {
                throw new ApiException('PROMOTION_ALREADY_EXECUTED', 'Kenaikan untuk tanggal tersebut sudah pernah dijalankan', 409);
            }

            $overrides = collect($data['overrides'] ?? [])
                ->mapWithKeys(fn (array $override): array => [$override['student_id'] => $override['squad_id']])
                ->all();

            if ($overrides !== [] && ! $user->hasRole('admin') && ! $user->hasPermission('promotion.override_destination')) {
                throw new ApiException('FORBIDDEN_PERMISSION', 'Anda tidak memiliki izin mengubah tujuan promotion', 403);
            }

            foreach ($overrides as $studentId => $squadId) {
                $validStudent = Student::query()
                    ->where('tenant_id', $user->tenant_id)
                    ->whereKey($studentId)
                    ->exists();
                $validSquad = Squad::query()
                    ->where('tenant_id', $user->tenant_id)
                    ->whereKey($squadId)
                    ->exists();

                if (! $validStudent || ! $validSquad) {
                    throw new ApiException('PROMOTION_OVERRIDE_INVALID', 'Override promotion tidak valid untuk tenant ini', 422);
                }
            }
            $summary = ['promoted' => [], 'skipped' => []];
            $memberships = StudentSquadMembership::query()
                ->where('tenant_id', $user->tenant_id)
                ->where('status', StudentSquadMembership::STATUS_ACTIVE)
                ->with(['student', 'squad.ageClass', 'squad.progressionRulesFrom.toSquad.ageClass'])
                ->lockForUpdate()
                ->get();

            foreach ($memberships as $membership) {
                $override = $overrides[(string) $membership->student_id] ?? null;
                $rule = $membership->squad->progressionRulesFrom->first(fn ($candidate): bool => $candidate->is_active);
                $targetId = $override ?? $rule?->to_squad_id;
                $target = $targetId === null ? null : Squad::query()
                    ->where('tenant_id', $user->tenant_id)
                    ->whereKey($targetId)
                    ->with('ageClass')
                    ->first();

                if ($override !== null && ($target === null || ! $this->isValidDestination($membership->squad, $target))) {
                    throw new ApiException('PROMOTION_OVERRIDE_INVALID', 'Tujuan kenaikan harus satu tingkat usia di atas Tim asal', 422);
                }

                if ($target === null || ! $this->isValidDestination($membership->squad, $target)) {
                    $summary['skipped'][] = $membership->student_id;

                    continue;
                }

                $membership->update([
                    'status' => StudentSquadMembership::STATUS_ENDED,
                    'ends_at' => $data['effective_date'],
                ]);
                StudentSquadMembership::query()->create([
                    'tenant_id' => $user->tenant_id,
                    'student_id' => $membership->student_id,
                    'squad_id' => $target->id,
                    'starts_at' => $data['effective_date'],
                    'status' => StudentSquadMembership::STATUS_ACTIVE,
                    'source' => StudentSquadMembership::SOURCE_PROMOTION,
                ]);
                $summary['promoted'][] = ['student_id' => $membership->student_id, 'to_squad_id' => $target->id];
            }

            return PromotionRun::query()->create([
                'tenant_id' => $user->tenant_id,
                'effective_date' => $data['effective_date'],
                'executed_by' => $user->id,
                'executed_at' => now(),
                'promoted_count' => count($summary['promoted']),
                'summary' => $summary,
                'created_at' => now(),
            ]);
        });
    }

    private function isValidDestination(Squad $fromSquad, Squad $toSquad): bool
    {
        $fromAge = $fromSquad->ageClass?->age;
        $toAge = $toSquad->ageClass?->age;

        return $fromAge !== null
            && $toSquad->is_active
            && $toAge === $fromAge + 1;
    }
}
