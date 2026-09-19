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
        $active = (clone $query)->whereIn('status', [Injury::STATUS_PENDING, Injury::STATUS_APPROVED])->distinct('student_id')->count('student_id');
        $approved = (clone $query)->where('status', Injury::STATUS_APPROVED)->distinct('student_id')->count('student_id');
        $rejected = (clone $query)->where('status', Injury::STATUS_REJECTED)->distinct('student_id')->count('student_id');

        return [
            $this->stat('Siswa cedera aktif', $this->countValue($active), 'Menunggu atau sedang ditangani', Heroicon::OutlinedHeart, $active > 0 ? 'warning' : 'success'),
            $this->stat('Total siswa tercatat', $this->countValue((clone $query)->distinct('student_id')->count('student_id')), 'Siswa unik dengan riwayat cedera', Heroicon::OutlinedUsers, 'primary'),
            $this->stat('Disetujui', $this->countValue($approved), 'Laporan cedera yang disetujui', Heroicon::OutlinedCheckCircle, 'success'),
            $this->stat('Ditolak', $this->countValue($rejected), 'Laporan cedera yang ditolak', Heroicon::OutlinedExclamationTriangle, $rejected > 0 ? 'danger' : 'success'),
        ];
    }
}
