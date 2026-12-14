<?php

namespace App\Filament\Platform\Widgets;

use App\Queries\PlatformDashboardQuery;
use Filament\Support\RawJs;

class PlatformRevenueChart extends PlatformChartWidget
{
    protected ?string $heading = 'Pendapatan per sumber';

    protected ?string $description = 'Bagian Platform dari setiap uang yang disetujui.';

    protected int | string | array $columnSpan = ['default' => 1, 'xl' => 2];

    protected function getData(): array
    {
        $query = app(PlatformDashboardQuery::class);
        $trend = $query->trend($this->period());
        $datasets = [];

        foreach ($query->sources() as $key => $source) {
            $datasets[] = [
                'label' => $source['label'],
                'data' => $trend['revenue'][$key],
                'backgroundColor' => $source['color'],
                'borderColor' => '#ffffff',
                'borderWidth' => ['top' => 2],
                'borderRadius' => 4,
                'maxBarThickness' => 34,
            ];
        }

        return ['datasets' => $datasets, 'labels' => $trend['labels']];
    }

    protected function getOptions(): RawJs
    {
        return $this->rupiahOptions(stacked: true);
    }

    protected function getType(): string
    {
        return 'bar';
    }
}
