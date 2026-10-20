<?php

namespace App\Filament\App\Widgets;

use App\Filament\App\Resources\Injuries\Pages\ManageInjuries;
use App\Models\Injury;
use Filament\Support\Icons\Heroicon;
use Filament\Widgets\Concerns\InteractsWithPageTable;

class InjurySummaryStats extends ModuleSummaryStats
{
    use InteractsWithPageTable;

    protected function getTablePage(): string
    {
        return ManageInjuries::class;
    }

    protected function getStats(): array
    {
        $tenantId = $this->tenantId();

        if ($tenantId === null) {
            return [];
        }

        $query = $this->getPageTableQuery();
        $summary = (clone $query)
            ->without(['student', 'reviewedBy'])
            ->reorder()
            ->select([])
            ->selectRaw(
                'COUNT(DISTINCT injuries.student_id) as total_students,
                COUNT(DISTINCT CASE WHEN injuries.status IN (?, ?) THEN injuries.student_id END) as active_students,
                COUNT(DISTINCT CASE WHEN injuries.status = ? THEN injuries.student_id END) as approved_students,
                COUNT(DISTINCT CASE WHEN injuries.status = ? THEN injuries.student_id END) as rejected_students',
                [Injury::STATUS_PENDING, Injury::STATUS_APPROVED, Injury::STATUS_APPROVED, Injury::STATUS_REJECTED],
            )
            ->first();
        $active = (int) ($summary?->active_students ?? 0);
        $totalStudents = (int) ($summary?->total_students ?? 0);
        $approved = (int) ($summary?->approved_students ?? 0);
        $rejected = (int) ($summary?->rejected_students ?? 0);

        return [
            $this->stat('Siswa cedera aktif', $this->countValue($active), 'Menunggu atau sedang ditangani', Heroicon::OutlinedHeart, $active > 0 ? 'warning' : 'success'),
            $this->stat('Total siswa tercatat', $this->countValue($totalStudents), 'Siswa unik dengan riwayat cedera', Heroicon::OutlinedUsers, 'primary'),
            $this->stat('Disetujui', $this->countValue($approved), 'Laporan cedera yang disetujui', Heroicon::OutlinedCheckCircle, 'success'),
            $this->stat('Ditolak', $this->countValue($rejected), 'Laporan cedera yang ditolak', Heroicon::OutlinedExclamationTriangle, $rejected > 0 ? 'danger' : 'success'),
        ];
    }
}
