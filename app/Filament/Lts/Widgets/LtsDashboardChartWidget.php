<?php

namespace App\Filament\Lts\Widgets;

use App\Queries\LtsDashboardAnalyticsQuery;
use Filament\Widgets\ChartWidget;
use Filament\Widgets\Concerns\InteractsWithPageFilters;

abstract class LtsDashboardChartWidget extends ChartWidget
{
    use InteractsWithPageFilters;

    public function updatedPageFilters(): void
    {
        $this->cachedData = null;
    }

    protected function selectedPeriod(LtsDashboardAnalyticsQuery $analytics): int
    {
        return $analytics->normalizePeriod($this->pageFilters['period'] ?? null);
    }
}
