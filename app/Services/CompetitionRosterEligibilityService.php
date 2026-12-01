<?php

namespace App\Services;

use App\Enums\CompetitionEntryStatus;
use App\Enums\CompetitionRosterStatus;
use App\Enums\CompetitionStatus;
use App\Models\CompetitionEntry;
use App\Models\CompetitionRoster;
use App\Models\Student;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;

class CompetitionRosterEligibilityService
{
    public function check(CompetitionEntry $entry, Student $student, ?CompetitionRoster $ignoreRoster = null): CompetitionRosterEligibilityResult
    {
        $entry = CompetitionEntry::query()->with(['category.competition', 'category.ageGroup', 'tenant', 'tournamentTeam.squad.ageClass'])->whereKey((string) $entry->getKey())->firstOrFail();
        $student = $student->fresh() ?? $student;
        $category = $entry->category;
        $competition = $category->competition;
        $referenceDate = $competition->starts_on
            ? CarbonImmutable::instance($competition->starts_on)->startOfDay()
            : CarbonImmutable::today(config('app.timezone'));
        $failures = [];

        if ($entry->status !== CompetitionEntryStatus::Approved) {
            $failures[] = 'entry_not_approved';
        }

        if ($competition->status !== CompetitionStatus::Registration) {
            $failures[] = 'competition_not_accepting_rosters';
        }

        if ($student->registration_status !== 'accepted' || $student->player_status !== 'active') {
            $failures[] = 'student_inactive';
        }

        $isTeamMember = $entry->tenant_id !== null
            && $entry->tournamentTeam !== null
            && (string) $student->tenant_id === (string) $entry->tenant_id
            && $entry->tournamentTeam->rosters()->where('student_id', $student->getKey())->exists()
            && $student->squadMemberships()->active()
                ->where('squad_id', $entry->tournamentTeam->squad_id)
                ->whereDate('starts_at', '<=', $referenceDate)
                ->where(fn (Builder $query): Builder => $query->whereNull('ends_at')->orWhereDate('ends_at', '>=', $referenceDate))
                ->exists();

        if (! $isTeamMember) {
            $failures[] = 'team_roster_missing';
        }

        if (! $category->is_active) {
            $failures[] = 'category_inactive';
        }

        if (! $category->ageGroup?->is_active) {
            $failures[] = 'age_group_inactive';
        }

        if ($entry->tournamentTeam?->squad?->ageClass?->age !== $category->ageGroup?->age) {
            $failures[] = 'team_age_mismatch';
        }

        if ($category->max_roster_size !== null) {
            $ignoreRosterId = $ignoreRoster?->getKey();
            $activeRosterCount = CompetitionRoster::query()
                ->where('competition_entry_id', $entry->getKey())
                ->whereIn('status', [CompetitionRosterStatus::Pending, CompetitionRosterStatus::Verified])
                ->when($ignoreRosterId !== null, fn ($query) => $query->whereKeyNot((string) $ignoreRosterId))
                ->count();
            $rosterCountIncludingCurrent = $activeRosterCount + ($ignoreRoster === null ? 0 : 1);

            if (($rosterCountIncludingCurrent >= $category->max_roster_size && $ignoreRoster === null)
                || $rosterCountIncludingCurrent > $category->max_roster_size) {
                $failures[] = 'roster_size_limit_reached';
            }
        }

        return new CompetitionRosterEligibilityResult($failures === [], array_values(array_unique($failures)), $referenceDate);
    }
}
