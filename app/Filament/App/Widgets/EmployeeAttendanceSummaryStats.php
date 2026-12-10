<?php

namespace App\Filament\App\Widgets;

use App\Filament\App\Resources\EmployeeAttendances\Pages\ManageEmployeeAttendances;
use App\Models\User;
use App\Support\TenantTimezone;
use Carbon\Carbon;
use Filament\Support\Icons\Heroicon;
use Filament\Widgets\Concerns\InteractsWithPageTable;

class EmployeeAttendanceSummaryStats extends ModuleSummaryStats
{
    use InteractsWithPageTable;

    protected function getTablePage(): string
    {
        return ManageEmployeeAttendances::class;
    }

    protected function getStats(): array
    {
        $tenantId = $this->tenantId();

        if ($tenantId === null) {
            return [];
        }

        $user = auth()->user();
        $today = TenantTimezone::todayForUser($user instanceof User ? $user : null);

        $attendanceEntries = $this->getPageTableQuery()
            ->where('employee_attendance_entries.tenant_id', $tenantId)
            ->whereNotNull('employee_attendance_entries.check_in_at');
        $dateFrom = data_get($this->tableFilters, 'date_range.date_from');
        $dateUntil = data_get($this->tableFilters, 'date_range.date_until');
        $hasDateRange = filled($dateFrom) || filled($dateUntil);

        if (! $hasDateRange) {
            $attendanceEntries->whereDate('employee_attendance_entries.attendance_date', $today);
        }

        $summary = (clone $attendanceEntries)
            ->without('employee')
            ->reorder()
            ->selectRaw(
                'COUNT(*) as total,
                COALESCE(SUM(CASE WHEN employee_attendance_entries.status = ? THEN 1 ELSE 0 END), 0) as on_time,
                COALESCE(SUM(CASE WHEN employee_attendance_entries.status = ? THEN 1 ELSE 0 END), 0) as late,
                COALESCE(SUM(CASE WHEN employee_attendance_entries.check_out_at IS NULL THEN 1 ELSE 0 END), 0) as pending_checkout',
                ['present', 'late'],
            )
            ->first();
        $total = (int) ($summary?->total ?? 0);
        $onTime = (int) ($summary?->on_time ?? 0);
        $late = (int) ($summary?->late ?? 0);
        $pendingCheckout = (int) ($summary?->pending_checkout ?? 0);
        $formatDate = fn (mixed $date): string => filled($date)
            ? Carbon::parse((string) $date)->format('d/m/Y')
            : '-';
        $rangeLabel = $hasDateRange
            ? $formatDate($dateFrom) . ' - ' . $formatDate($dateUntil)
            : $today->format('d/m/Y');

        return [
            $this->stat('Check-in hari ini', $this->countValue($total), "Official dan pelatih • {$rangeLabel}", Heroicon::OutlinedIdentification, 'primary'),
            $this->stat('Tepat waktu', $this->countValue($onTime), "Status hadir • {$rangeLabel}", Heroicon::OutlinedCheckCircle, 'success'),
            $this->stat('Terlambat', $this->countValue($late), "Perlu perhatian • {$rangeLabel}", Heroicon::OutlinedClock, $late > 0 ? 'warning' : 'success'),
            $this->stat('Belum check-out', $this->countValue($pendingCheckout), "Masih aktif • {$rangeLabel}", Heroicon::OutlinedArrowPath, $pendingCheckout > 0 ? 'warning' : 'success'),
        ];
    }
}
