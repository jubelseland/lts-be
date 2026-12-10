<?php

namespace App\Filament\App\Widgets;

use App\Filament\App\Resources\Squads\StudentAttendances\Pages\ManageStudentAttendances;
use App\Models\TrainingSession;
use App\Models\User;
use App\Support\TenantTimezone;
use Filament\Support\Icons\Heroicon;
use Filament\Widgets\Concerns\InteractsWithPageTable;
use Illuminate\Database\Eloquent\Builder;

class StudentAttendanceSummaryStats extends ModuleSummaryStats
{
    use InteractsWithPageTable;

    protected function getTablePage(): string
    {
        return ManageStudentAttendances::class;
    }

    protected function getStats(): array
    {
        $tenantId = $this->tenantId();

        if ($tenantId === null) {
            return [];
        }

        $user = auth()->user();
        $today = TenantTimezone::todayForUser($user instanceof User ? $user : null);

        $query = $this->getPageTableQuery();
        $query->whereHas('trainingSession', fn (Builder $sessionQuery): Builder => $sessionQuery->where('status', '!=', TrainingSession::STATUS_CANCELLED));
        $dateFrom = data_get($this->tableFilters, 'date_range.date_from');
        $dateUntil = data_get($this->tableFilters, 'date_range.date_until');
        $hasDateRange = filled($dateFrom) || filled($dateUntil);

        if (! $hasDateRange) {
            $query->whereHas('trainingSession', fn (Builder $sessionQuery): Builder => $sessionQuery->whereDate('session_date', $today));
        }

        $summary = (clone $query)
            ->setEagerLoads([])
            ->reorder()
            ->select([])
            ->selectRaw(
                'COUNT(*) as total,
                COALESCE(SUM(CASE WHEN student_attendance_entries.status = ? THEN 1 ELSE 0 END), 0) as present,
                COALESCE(SUM(CASE WHEN student_attendance_entries.status = ? THEN 1 ELSE 0 END), 0) as late,
                COALESCE(SUM(CASE WHEN student_attendance_entries.status IN (?, ?, ?) THEN 1 ELSE 0 END), 0) as absent',
                ['hadir', 'terlambat', 'izin', 'sakit', 'alpa'],
            )
            ->first();
        $total = (int) ($summary?->total ?? 0);
        $present = (int) ($summary?->present ?? 0);
        $late = (int) ($summary?->late ?? 0);
        $absent = (int) ($summary?->absent ?? 0);
        $rangeLabel = $hasDateRange
            ? ($dateFrom ?: 'awal') . ' - ' . ($dateUntil ?: 'akhir')
            : $today->format('d/m/Y');

        return [
            $this->stat($hasDateRange ? 'Catatan periode' : 'Catatan hari ini', $this->countValue($total), "Absensi yang sudah dicatat • {$rangeLabel}", Heroicon::OutlinedClipboardDocumentCheck, 'primary'),
            $this->stat('Hadir', $this->countValue($present), $this->percentValue($present, $total) . " dari total catatan • {$rangeLabel}", Heroicon::OutlinedCheckCircle, 'success'),
            $this->stat('Terlambat', $this->countValue($late), "Perlu pembinaan • {$rangeLabel}", Heroicon::OutlinedClock, $late > 0 ? 'warning' : 'success'),
            $this->stat('Tidak hadir', $this->countValue($absent), "Izin, sakit, atau alpa • {$rangeLabel}", Heroicon::OutlinedExclamationTriangle, $absent > 0 ? 'warning' : 'success'),
        ];
    }
}
