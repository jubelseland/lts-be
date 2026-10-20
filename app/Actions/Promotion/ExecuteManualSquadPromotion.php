<?php

namespace App\Actions\Promotion;

use App\Exceptions\ApiException;
use App\Models\Squad;
use App\Models\SquadProgressionRule;
use App\Models\StudentSquadMembership;
use App\Models\User;
use App\Support\StudentAge;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

final class ExecuteManualSquadPromotion
{
    /**
     * @param  array<string, mixed>  $data
     */
    public function __invoke(User $user, Squad $fromSquad, SquadProgressionRule $rule, array $data): int
    {
        $this->ensureAccess($user, $fromSquad, $rule);

        $studentIds = collect($data['student_ids'] ?? [])
            ->map(static fn (string | int $studentId): string => (string) $studentId)
            ->filter()
            ->unique()
            ->values()
            ->all();

        if ($studentIds === []) {
            throw new ApiException('PROMOTION_STUDENTS_REQUIRED', 'Pilih minimal satu siswa untuk dinaikkan', 422);
        }

        $startsAt = Carbon::parse((string) ($data['starts_at'] ?? ''));

        return DB::transaction(function () use ($user, $fromSquad, $rule, $studentIds, $startsAt, $data): int {
            $lockedFromSquad = Squad::query()
                ->where('tenant_id', $user->tenant_id)
                ->whereKey($fromSquad->getKey())
                ->with('ageClass')
                ->lockForUpdate()
                ->first();
            $lockedRule = SquadProgressionRule::query()
                ->where('tenant_id', $user->tenant_id)
                ->whereKey($rule->getKey())
                ->where('from_squad_id', $fromSquad->getKey())
                ->where('is_active', true)
                ->first();

            if ($lockedFromSquad === null || $lockedRule === null) {
                throw new ApiException('PROMOTION_RULE_INVALID', 'Jalur kenaikan sudah tidak aktif atau tidak ditemukan', 422);
            }

            $targetSquad = Squad::query()
                ->where('tenant_id', $user->tenant_id)
                ->whereKey($lockedRule->to_squad_id)
                ->with('ageClass')
                ->lockForUpdate()
                ->first();

            if ($targetSquad === null || ! $this->isValidDestination($lockedFromSquad, $targetSquad)) {
                throw new ApiException('PROMOTION_DESTINATION_INVALID', 'Tim tujuan harus aktif dan satu tingkat usia di atas Tim asal', 422);
            }

            $memberships = StudentSquadMembership::query()
                ->where('tenant_id', $user->tenant_id)
                ->whereIn('student_id', $studentIds)
                ->where('status', StudentSquadMembership::STATUS_ACTIVE)
                ->with('student')
                ->lockForUpdate()
                ->get();

            if ($memberships->count() !== count($studentIds)
                || $memberships->contains(fn (StudentSquadMembership $membership): bool => (string) $membership->squad_id !== (string) $lockedFromSquad->getKey())) {
                throw new ApiException('PROMOTION_STUDENT_NOT_IN_SOURCE', 'Sebagian siswa sudah tidak aktif di tim asal. Muat ulang halaman lalu coba lagi.', 409);
            }

            $targetAge = $targetSquad->ageClass?->age;

            if ($targetAge === null || $memberships->contains(fn (StudentSquadMembership $membership): bool => StudentAge::fromBirthDate($membership->student?->birth_date) !== $targetAge)) {
                throw new ApiException('PROMOTION_STUDENT_AGE_INVALID', 'Sebagian siswa belum sesuai usia tim tujuan. Muat ulang halaman lalu coba lagi.', 422);
            }

            foreach ($memberships as $membership) {
                if ($startsAt->lt($membership->starts_at)) {
                    throw new ApiException('PROMOTION_INVALID_DATE', 'Tanggal efektif tidak boleh mendahului tanggal mulai keanggotaan siswa', 422);
                }

                $membership->update([
                    'status' => StudentSquadMembership::STATUS_ENDED,
                    'ends_at' => $startsAt->toDateString(),
                ]);

                StudentSquadMembership::query()->create([
                    'tenant_id' => $user->tenant_id,
                    'student_id' => $membership->student_id,
                    'squad_id' => $targetSquad->getKey(),
                    'starts_at' => $startsAt->toDateString(),
                    'status' => StudentSquadMembership::STATUS_ACTIVE,
                    'source' => StudentSquadMembership::SOURCE_PROMOTION,
                    'notes' => filled($data['notes'] ?? null)
                        ? trim((string) $data['notes'])
                        : 'Kenaikan Tim manual melalui Jalur Kenaikan.',
                ]);
            }

            return $memberships->count();
        });
    }

    private function ensureAccess(User $user, Squad $fromSquad, SquadProgressionRule $rule): void
    {
        if ($user->tenant_id === null
            || (string) $fromSquad->tenant_id !== (string) $user->tenant_id
            || (string) $rule->tenant_id !== (string) $user->tenant_id
            || (! $user->hasRole('admin') && ! $user->hasPermission('promotion.execute'))) {
            throw new ApiException('FORBIDDEN_PERMISSION', 'Anda tidak memiliki izin menjalankan kenaikan manual', 403);
        }
    }

    private function isValidDestination(Squad $fromSquad, Squad $toSquad): bool
    {
        $fromAge = $fromSquad->ageClass?->age;
        $toAge = $toSquad->ageClass?->age;

        return $toSquad->is_active
            && $fromAge !== null
            && $toAge !== null
            && $toAge === $fromAge + 1;
    }
}
