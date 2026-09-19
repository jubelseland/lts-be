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

        $total = (clone $attendanceEntries)->count();
        $onTime = (clone $attendanceEntries)->where('status', 'present')->count();
        $late = (clone $attendanceEntries)->where('status', 'late')->count();
        $pendingCheckout = (clone $attendanceEntries)->whereNull('check_out_at')->count();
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
