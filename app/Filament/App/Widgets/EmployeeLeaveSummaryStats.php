<?php

namespace App\Filament\App\Widgets;

use App\Filament\App\Resources\EmployeeLeaves\Pages\ManageEmployeeLeaves;
use App\Models\TrainingPeriod;
use App\Models\User;
use App\Support\TenantTimezone;
use Filament\Support\Icons\Heroicon;
use Filament\Widgets\Concerns\InteractsWithPageTable;

class EmployeeLeaveSummaryStats extends ModuleSummaryStats
{
    use InteractsWithPageTable;

    protected function getTablePage(): string
    {
        return ManageEmployeeLeaves::class;
    }

    protected function getStats(): array
    {
        $tenantId = $this->tenantId();

        if ($tenantId === null) {
            return [];
        }

        $query = $this->getPageTableQuery()
            ->where('employee_leave_requests.tenant_id', $tenantId);
        $user = auth()->user();
        $today = TenantTimezone::todayForUser($user instanceof User ? $user : null);
        $hasDateRange = filled(data_get($this->tableFilters, 'date_range.date_from'))
            || filled(data_get($this->tableFilters, 'date_range.date_until'));
        $periodId = data_get($this->tableFilters, 'training_period_id.value');
        $period = filled($periodId)
            ? TrainingPeriod::query()->where('tenant_id', $tenantId)->find($periodId)
            : null;
        $periodDescription = match (true) {
            $period !== null && $hasDateRange => "Periode: {$period->name} · sesuai rentang tanggal",
            $period !== null => "Periode: {$period->name}",
            $hasDateRange => 'Sesuai rentang tanggal',
            default => 'Seluruh periode',
        };

        $summary = (clone $query)
            ->without(['employee', 'employee.user.roles', 'employee.coachProfile', 'reviewedBy'])
            ->reorder()
            ->selectRaw(
                'COUNT(*) as total,
                COALESCE(SUM(CASE WHEN employee_leave_requests.status = ? THEN 1 ELSE 0 END), 0) as submitted,
                COALESCE(SUM(CASE WHEN employee_leave_requests.status = ? THEN 1 ELSE 0 END), 0) as approved,
                COALESCE(SUM(CASE WHEN employee_leave_requests.status = ? AND employee_leave_requests.start_date <= ? AND employee_leave_requests.end_date >= ? THEN 1 ELSE 0 END), 0) as active_today',
                ['submitted', 'approved', 'approved', $today, $today],
            )
            ->first();

        return [
            $this->stat('Total pengajuan', $this->countValue((int) ($summary?->total ?? 0)), $periodDescription, Heroicon::OutlinedDocumentText, 'primary'),
            $this->stat('Menunggu persetujuan', $this->countValue((int) ($summary?->submitted ?? 0)), 'Perlu ditinjau', Heroicon::OutlinedClock, 'warning'),
            $this->stat('Disetujui', $this->countValue((int) ($summary?->approved ?? 0)), 'Pengajuan diterima', Heroicon::OutlinedCheckCircle, 'success'),
            $this->stat('Izin aktif hari ini', $this->countValue((int) ($summary?->active_today ?? 0)), 'Sedang berlangsung', Heroicon::OutlinedCalendarDays, 'info'),
        ];
    }
}
