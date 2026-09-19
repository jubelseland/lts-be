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
        $activeTeams = (clone $query)->where('is_active', true)->count();
        $activeStudents = StudentSquadMembership::query()
            ->where('tenant_id', $tenantId)
            ->where('status', StudentSquadMembership::STATUS_ACTIVE)
            ->whereHas('squad', fn (Builder $squadQuery): Builder => $squadQuery->where('is_active', true))
            ->distinct('student_id')
            ->count('student_id');
        $emptyTeams = (clone $query)
            ->where('is_active', true)
            ->whereDoesntHave('memberships', fn (Builder $membershipQuery): Builder => $membershipQuery->where('status', StudentSquadMembership::STATUS_ACTIVE))
            ->count();

        return [
            $this->stat('Tim aktif', $this->countValue($activeTeams), 'Sedang berjalan', Heroicon::OutlinedUserGroup, 'primary'),
            $this->stat('Siswa dalam tim', $this->countValue($activeStudents), 'Siswa dengan keanggotaan aktif', Heroicon::OutlinedUsers, 'success'),
            $this->stat('Tim nonaktif', $this->countValue((clone $query)->where('is_active', false)->count()), 'Tidak digunakan sementara', Heroicon::OutlinedArchiveBox, 'gray'),
            $this->stat('Tim tanpa siswa', $this->countValue($emptyTeams), 'Perlu dilengkapi', Heroicon::OutlinedExclamationTriangle, $emptyTeams > 0 ? 'warning' : 'success'),
        ];
    }
}
