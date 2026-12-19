<?php

namespace App\Filament\App\Widgets;

use App\Enums\CompetitionEntryStatus;
use App\Enums\TournamentTeamReadinessState;
use App\Models\TournamentTeam;
use App\Models\User;
use App\Services\TournamentTeamReadiness;
use App\Support\TenantTimezone;
use Filament\Support\Icons\Heroicon;
use Filament\Widgets\StatsOverviewWidget\Stat;
use Illuminate\Database\Eloquent\Builder;

class TournamentTeamSummaryStats extends ModuleSummaryStats
{
    /** @return array<int, Stat> */
    protected function getStats(): array
    {
        $tenantId = $this->tenantId();

        if ($tenantId === null) {
            return [];
        }

        $user = auth()->user();
        $today = TenantTimezone::todayForUser($user instanceof User ? $user : null);
        $readiness = app(TournamentTeamReadiness::class);

        $teams = TournamentTeam::query()
            ->where('tenant_id', $tenantId)
            ->with(['ageClass', 'squad.ageClass', 'rosters.student'])
            ->get();

        $states = $teams->map(fn (TournamentTeam $team): TournamentTeamReadinessState => $readiness->summary($team, $today)['state']);
        $ready = $states->filter(fn (TournamentTeamReadinessState $state): bool => $state === TournamentTeamReadinessState::Ready)->count();
        $needsAttention = $states->count() - $ready;
        $registered = TournamentTeam::query()
            ->where('tenant_id', $tenantId)
            ->whereHas('competitionEntries', fn (Builder $entries): Builder => $entries->whereNotIn('status', [CompetitionEntryStatus::Rejected->value, CompetitionEntryStatus::Withdrawn->value]))
            ->count();

        return [
            $this->stat('Tim kompetisi', $this->countValue($teams->count()), $this->countValue((int) $teams->sum(fn (TournamentTeam $team): int => $team->rosters->count())) . ' pemain di seluruh tim', Heroicon::OutlinedUserGroup, 'primary'),
            $this->stat('Siap didaftarkan', $this->countValue($ready), 'Pemain lengkap dan memenuhi syarat', Heroicon::OutlinedCheckCircle, $ready > 0 ? 'success' : 'gray'),
            $this->stat('Perlu dilengkapi', $this->countValue($needsAttention), 'Belum ada pemain atau ada data bermasalah', Heroicon::OutlinedExclamationTriangle, $needsAttention > 0 ? 'warning' : 'success'),
            $this->stat('Sudah didaftarkan', $this->countValue($registered), 'Tim yang terdaftar di kompetisi', Heroicon::OutlinedTrophy, 'info'),
        ];
    }
}
