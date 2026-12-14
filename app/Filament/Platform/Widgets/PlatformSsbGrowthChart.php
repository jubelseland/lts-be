<?php

namespace App\Filament\Platform\Widgets;

use App\Queries\PlatformDashboardQuery;
use Filament\Support\RawJs;

class PlatformSsbGrowthChart extends PlatformChartWidget
{
    protected ?string $heading = 'SSB baru';

    protected ?string $description = 'SSB yang mulai bergabung pada periode ini.';

    protected int | string | array $columnSpan = 1;

    protected function getData(): array
    {
        $growth = app(PlatformDashboardQuery::class)->newTenants($this->period());

        return [
            'datasets' => [[
                'label' => 'SSB baru',
                'data' => $growth['values'],
                'backgroundColor' => '#1f5fbf',
                'borderRadius' => 4,
                'maxBarThickness' => 34,
            ]],
            'labels' => $growth['labels'],
        ];
    }

    protected function getOptions(): RawJs
    {
        return RawJs::make(<<<'JS'
            {
                maintainAspectRatio: false,
                interaction: { mode: 'index', intersect: false },
                scales: {
                    x: { grid: { display: false } },
                    y: { beginAtZero: true, border: { display: false }, ticks: { precision: 0 } },
                },
                plugins: { legend: { display: false } },
            }
        JS);
    }

    protected function getType(): string
    {
        return 'bar';
    }
}
