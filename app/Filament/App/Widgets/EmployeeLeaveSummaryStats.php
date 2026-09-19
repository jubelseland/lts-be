<?php

namespace App\Filament\App\Widgets;

use App\Filament\App\Resources\EmployeeLeaves\Pages\ManageEmployeeLeaves;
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
        $periodDescription = filled(data_get($this->tableFilters, 'date_range.date_from'))
            || filled(data_get($this->tableFilters, 'date_range.date_until'))
            ? 'Sesuai rentang tanggal'
            : 'Seluruh periode';

        return [
            $this->stat('Total pengajuan', $this->countValue((clone $query)->count()), $periodDescription, Heroicon::OutlinedDocumentText, 'primary'),
            $this->stat('Menunggu persetujuan', $this->countValue((clone $query)->where('status', 'submitted')->count()), 'Perlu ditinjau', Heroicon::OutlinedClock, 'warning'),
            $this->stat('Disetujui', $this->countValue((clone $query)->where('status', 'approved')->count()), 'Pengajuan diterima', Heroicon::OutlinedCheckCircle, 'success'),
            $this->stat('Izin aktif hari ini', $this->countValue((clone $query)->where('status', 'approved')->whereDate('start_date', '<=', $today)->whereDate('end_date', '>=', $today)->count()), 'Sedang berlangsung', Heroicon::OutlinedCalendarDays, 'info'),
        ];
    }
}
