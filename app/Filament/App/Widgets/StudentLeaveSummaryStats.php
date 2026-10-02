<?php

namespace App\Filament\App\Widgets;

use App\Filament\App\Resources\StudentLeaves\Pages\ManageStudentLeaves;
use App\Models\User;
use App\Support\TenantTimezone;
use Filament\Support\Icons\Heroicon;
use Filament\Widgets\Concerns\InteractsWithPageTable;

class StudentLeaveSummaryStats extends ModuleSummaryStats
{
    use InteractsWithPageTable;

    protected function getTablePage(): string
    {
        return ManageStudentLeaves::class;
    }

    protected function getStats(): array
    {
        $tenantId = $this->tenantId();

        if ($tenantId === null) {
            return [];
        }

        $query = $this->getPageTableQuery();
        $user = auth()->user();
        $today = TenantTimezone::todayForUser($user instanceof User ? $user : null);
        $hasDateRange = filled(data_get($this->tableFilters, 'date_range.date_from'))
            || filled(data_get($this->tableFilters, 'date_range.date_until'));
        $activeCondition = 'student_leave_requests.status IN (?, ?)';
        $activeBindings = ['approved', 'auto_approved'];

        if (! $hasDateRange) {
            $activeCondition .= ' AND DATE(student_leave_requests.start_date) <= DATE(?) AND DATE(student_leave_requests.end_date) >= DATE(?)';
            $activeBindings[] = $today->toDateString();
            $activeBindings[] = $today->toDateString();
        }

        $summaryBindings = [
            'submitted',
            'coach_approved',
            'approved',
            'auto_approved',
            ...$activeBindings,
        ];
        $summary = (clone $query)
            ->setEagerLoads([])
            ->reorder()
            ->select([])
            ->selectRaw(
                "COUNT(*) as total,
                COALESCE(SUM(CASE WHEN student_leave_requests.status IN (?, ?) THEN 1 ELSE 0 END), 0) as pending,
                COALESCE(SUM(CASE WHEN student_leave_requests.status IN (?, ?) THEN 1 ELSE 0 END), 0) as approved,
                COALESCE(SUM(CASE WHEN {$activeCondition} THEN 1 ELSE 0 END), 0) as active",
                $summaryBindings,
            )
            ->first();
        $total = (int) ($summary?->total ?? 0);
        $pending = (int) ($summary?->pending ?? 0);
        $approved = (int) ($summary?->approved ?? 0);
        $active = (int) ($summary?->active ?? 0);
        $periodDescription = $hasDateRange ? 'Sesuai range tanggal' : 'Seluruh periode';

        return [
            $this->stat('Total pengajuan', $this->countValue($total), $periodDescription, Heroicon::OutlinedDocumentText, 'primary'),
            $this->stat('Menunggu proses', $this->countValue($pending), 'Persetujuan coach atau admin', Heroicon::OutlinedClock, $pending > 0 ? 'warning' : 'success'),
            $this->stat('Disetujui', $this->countValue($approved), 'Pengajuan diterima', Heroicon::OutlinedCheckCircle, 'success'),
            $this->stat($hasDateRange ? 'Izin dalam periode' : 'Izin aktif hari ini', $this->countValue($active), $hasDateRange ? 'Pengajuan disetujui dalam range' : 'Sedang berlangsung', Heroicon::OutlinedCalendarDays, 'info'),
        ];
    }
}
