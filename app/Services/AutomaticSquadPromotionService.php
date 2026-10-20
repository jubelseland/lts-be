<?php

namespace App\Services;

use App\Models\PromotionRun;
use App\Models\SquadProgressionRule;
use App\Models\StudentSquadMembership;
use App\Models\Tenant;
use App\Models\User;
use App\Support\StudentAge;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

final class AutomaticSquadPromotionService
{
    public function runForYear(Tenant $tenant, int $year): ?PromotionRun
    {
        $effectiveDate = Carbon::create($year, 1, 1);

        return DB::transaction(function () use ($tenant, $effectiveDate): ?PromotionRun {
            $existing = PromotionRun::query()
                ->where('tenant_id', $tenant->getKey())
                ->whereDate('effective_date', $effectiveDate->toDateString())
                ->lockForUpdate()
                ->first();

            if ($existing !== null) {
                return $existing;
            }

            $actor = $this->systemActor($tenant);

            if ($actor === null) {
                return null;
            }

            $summary = ['promoted' => [], 'skipped' => []];
            $memberships = StudentSquadMembership::query()
                ->where('tenant_id', $tenant->getKey())
                ->where('status', StudentSquadMembership::STATUS_ACTIVE)
                ->with([
                    'student',
                    'squad.ageClass',
                    'squad.progressionRulesFrom.toSquad.ageClass',
                ])
                ->lockForUpdate()
                ->get();

            foreach ($memberships as $membership) {
                $rule = $membership->squad?->progressionRulesFrom
                    ?->first(fn (SquadProgressionRule $candidate): bool => $candidate->is_active);
                $target = $rule?->toSquad;
                $fromAge = $membership->squad?->ageClass?->age;
                $toAge = $target?->ageClass?->age;
                if ($target === null) {
                    $summary['skipped'][] = [
                        'student_id' => $membership->student_id,
                        'reason' => 'rule_not_found',
                    ];

                    continue;
                }

                if ((string) $target->tenant_id !== (string) $tenant->getKey()
                    || ! $target->is_active
                    || $fromAge === null
                    || $toAge === null
                    || $toAge !== $fromAge + 1) {
                    $summary['skipped'][] = [
                        'student_id' => $membership->student_id,
                        'reason' => 'destination_age_invalid',
                        'to_squad_id' => $target->getKey(),
                    ];

                    continue;
                }

                if (StudentAge::fromBirthDate($membership->student?->birth_date, $effectiveDate) !== $toAge) {
                    $summary['skipped'][] = [
                        'student_id' => $membership->student_id,
                        'reason' => 'student_age_invalid',
                        'to_squad_id' => $target->getKey(),
                    ];

                    continue;
                }

                $membership->update([
                    'status' => StudentSquadMembership::STATUS_ENDED,
                    'ends_at' => $effectiveDate->toDateString(),
                ]);
                StudentSquadMembership::query()->create([
                    'tenant_id' => $tenant->getKey(),
                    'student_id' => $membership->student_id,
                    'squad_id' => $target->getKey(),
                    'starts_at' => $effectiveDate->toDateString(),
                    'status' => StudentSquadMembership::STATUS_ACTIVE,
                    'source' => StudentSquadMembership::SOURCE_PROMOTION,
                    'notes' => 'Kenaikan Tim otomatis pada awal tahun ' . $effectiveDate->year,
                ]);
                $summary['promoted'][] = [
                    'student_id' => $membership->student_id,
                    'from_squad_id' => $membership->squad_id,
                    'to_squad_id' => $target->getKey(),
                ];
            }

            return PromotionRun::query()->create([
                'tenant_id' => $tenant->getKey(),
                'effective_date' => $effectiveDate->toDateString(),
                'executed_by' => $actor->getKey(),
                'executed_at' => now(),
                'promoted_count' => count($summary['promoted']),
                'summary' => $summary,
                'created_at' => now(),
            ]);
        });
    }

    private function systemActor(Tenant $tenant): ?User
    {
        return $tenant->users()
            ->where('is_active', true)
            ->whereHas('roles', fn (Builder $query): Builder => $query->where('code', 'admin'))
            ->orderBy('created_at')
            ->first()
            ?? $tenant->users()->where('is_active', true)->orderBy('created_at')->first();
    }
}
