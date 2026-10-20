<?php

namespace App\Filament\App\Widgets;

use App\Filament\App\Resources\PlayerReports\Pages\ManagePlayerReports;
use App\Filament\App\Resources\PlayerReports\PlayerReportResource;
use App\Models\TrainingPeriod;
use Filament\Support\Icons\Heroicon;
use Filament\Widgets\Concerns\InteractsWithPageTable;
use Illuminate\Database\Eloquent\Builder;

class PlayerReportSummaryStats extends ModuleSummaryStats
{
    use InteractsWithPageTable;

    protected function getStats(): array
    {
        $tenantId = $this->tenantId();

        if ($tenantId === null) {
            return [];
        }

        $filters = PlayerReportResource::normalizeRosterFilters(
            data_get($this->tableFilters, 'training_period_id.value'),
            data_get($this->tableFilters, 'age_class_id.value'),
            data_get($this->tableFilters, 'squad_id.value'),
        );
        $periodId = $filters['period_id'];

        if (blank($periodId)) {
            return [
                $this->stat('Total siswa', '0', 'Belum ada periode akademik aktif', Heroicon::OutlinedUsers, 'primary'),
                $this->stat('Sudah upload', '0', 'Pilih periode akademik', Heroicon::OutlinedCheckCircle, 'success'),
                $this->stat('Belum upload', '0', 'Pilih periode akademik', Heroicon::OutlinedClock, 'warning'),
                $this->stat('Kelengkapan rapor', '-', 'Pilih periode akademik', Heroicon::OutlinedChartPie, 'info'),
            ];
        }

        $period = TrainingPeriod::query()
            ->where('tenant_id', $tenantId)
            ->find($periodId);
        $periodLabel = $period?->name ?? 'Periode terpilih';
        $query = PlayerReportResource::studentRosterQuery(
            $periodId,
            $filters['age_class_id'],
            $filters['squad_id'],
        );
        $total = (clone $query)->count();
        $uploaded = (clone $query)
            ->whereHas('reports', fn (Builder $reportQuery): Builder => $reportQuery->where('training_period_id', $periodId))
            ->count();
        $missing = max(0, $total - $uploaded);

        return [
            $this->stat('Total siswa', $this->countValue($total), "Roster periode {$periodLabel}", Heroicon::OutlinedUsers, 'primary'),
            $this->stat('Sudah upload', $this->countValue($uploaded), $this->percentValue($uploaded, $total) . " dari roster periode {$periodLabel}", Heroicon::OutlinedCheckCircle, 'success'),
            $this->stat('Belum upload', $this->countValue($missing), "Perlu ditindaklanjuti pada {$periodLabel}", Heroicon::OutlinedClock, $missing > 0 ? 'warning' : 'success'),
            $this->stat('Kelengkapan rapor', $this->percentValue($uploaded, $total), "Rapor yang sudah tersedia pada {$periodLabel}", Heroicon::OutlinedChartPie, $missing > 0 ? 'info' : 'success'),
        ];
    }

    protected function getTablePage(): string
    {
        return ManagePlayerReports::class;
    }
}
