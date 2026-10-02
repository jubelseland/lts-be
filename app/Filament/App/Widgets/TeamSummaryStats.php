<?php

namespace App\Filament\App\Widgets;

use App\Models\Squad;
use App\Models\StudentSquadMembership;
use Filament\Support\Icons\Heroicon;
use Illuminate\Database\Eloquent\Builder;

class TeamSummaryStats extends ModuleSummaryStats
{
    protected function getStats(): array
    {
        $tenantId = $this->tenantId();

        if ($tenantId === null) {
            return [];
        }

        $query = Squad::query()->where('tenant_id', $tenantId);
        $summary = (clone $query)
            ->reorder()
            ->select([])
            ->selectRaw(
                'COALESCE(SUM(CASE WHEN squads.is_active = ? THEN 1 ELSE 0 END), 0) as active_teams,
                COALESCE(SUM(CASE WHEN squads.is_active = ? THEN 1 ELSE 0 END), 0) as inactive_teams,
                COALESCE(SUM(CASE WHEN squads.is_active = ? AND NOT EXISTS (
                    SELECT 1 FROM student_squad_memberships
                    WHERE student_squad_memberships.squad_id = squads.id
                    AND student_squad_memberships.status = ?
                ) THEN 1 ELSE 0 END), 0) as empty_teams',
                [true, false, true, StudentSquadMembership::STATUS_ACTIVE],
            )
            ->first();
        $activeTeams = (int) ($summary?->active_teams ?? 0);
        $inactiveTeams = (int) ($summary?->inactive_teams ?? 0);
        $emptyTeams = (int) ($summary?->empty_teams ?? 0);
        $activeStudents = StudentSquadMembership::query()
            ->where('tenant_id', $tenantId)
            ->where('status', StudentSquadMembership::STATUS_ACTIVE)
            ->whereHas('squad', fn (Builder $squadQuery): Builder => $squadQuery->where('is_active', true))
            ->distinct('student_id')
            ->count('student_id');

        return [
            $this->stat('Tim aktif', $this->countValue($activeTeams), 'Sedang berjalan', Heroicon::OutlinedUserGroup, 'primary'),
            $this->stat('Siswa dalam tim', $this->countValue($activeStudents), 'Siswa dengan keanggotaan aktif', Heroicon::OutlinedUsers, 'success'),
            $this->stat('Tim nonaktif', $this->countValue($inactiveTeams), 'Tidak digunakan sementara', Heroicon::OutlinedArchiveBox, 'gray'),
            $this->stat('Tim tanpa siswa', $this->countValue($emptyTeams), 'Perlu dilengkapi', Heroicon::OutlinedExclamationTriangle, $emptyTeams > 0 ? 'warning' : 'success'),
        ];
    }
}
