<?php

namespace App\Filament\Platform\Widgets;

use App\Queries\PlatformDashboardQuery;
use Filament\Support\RawJs;
use Filament\Widgets\ChartWidget;
use Filament\Widgets\Concerns\InteractsWithPageFilters;

abstract class PlatformChartWidget extends ChartWidget
{
    use InteractsWithPageFilters;

    protected ?string $maxHeight = '300px';

    public function updatedPageFilters(): void
    {
        $this->cachedData = null;
    }

    protected function period(): string
    {
        return PlatformDashboardQuery::normalizePeriod($this->pageFilters['period'] ?? null);
    }

    /** Options of a money chart: rupiah on the axis and in the tooltip, read across all series at once. */
    protected function rupiahOptions(bool $stacked): RawJs
    {
        $stacked = $stacked ? 'true' : 'false';

        return RawJs::make(<<<JS
            {
                maintainAspectRatio: false,
                interaction: { mode: 'index', intersect: false },
                scales: {
                    x: { stacked: {$stacked}, grid: { display: false } },
                    y: {
                        stacked: {$stacked},
                        beginAtZero: true,
                        border: { display: false },
                        ticks: { callback: (value) => 'Rp' + new Intl.NumberFormat('id-ID', { notation: 'compact' }).format(value) },
                    },
                },
                plugins: {
                    legend: { position: 'bottom', labels: { usePointStyle: true, boxWidth: 8 } },
                    tooltip: { callbacks: { label: (context) => context.dataset.label + ': Rp' + context.parsed.y.toLocaleString('id-ID') } },
                },
            }
        JS);
    }
}
