<?php

namespace App\Filament\Platform\Widgets;

use App\Queries\PlatformDashboardQuery;
use Filament\Support\RawJs;

class PlatformSubscriptionChart extends PlatformChartWidget
{
    protected ?string $heading = 'Status langganan SSB';

    protected ?string $description = 'Keadaan seluruh SSB saat ini.';

    protected int | string | array $columnSpan = 1;

    public static function canView(): bool
    {
        return app(PlatformDashboardQuery::class)->hasSubscriptions();
    }

    protected function getData(): array
    {
        $saas = app(PlatformDashboardQuery::class)->saas();
        $slices = [
            ['Aktif', $saas['active'], '#12976f'],
            ['Uji coba', $saas['trial'], '#1f5fbf'],
            ['Terkunci', $saas['locked'], '#c33d4f'],
            ['Tanpa langganan', $saas['unsubscribed'], '#94a3b8'],
        ];

        return [
            'datasets' => [[
                'label' => 'SSB',
                'data' => array_column($slices, 1),
                'backgroundColor' => array_column($slices, 2),
                'borderColor' => '#ffffff',
                'borderWidth' => 2,
            ]],
            // The count sits in the legend, so a slice is never told apart by colour alone.
            'labels' => array_map(fn (array $slice): string => $slice[0] . ' (' . $slice[1] . ')', $slices),
        ];
    }

    protected function getOptions(): RawJs
    {
        return RawJs::make(<<<'JS'
            {
                maintainAspectRatio: false,
                cutout: '68%',
                scales: { x: { display: false }, y: { display: false } },
                plugins: { legend: { position: 'bottom', labels: { usePointStyle: true, boxWidth: 8 } } },
            }
        JS);
    }

    protected function getType(): string
    {
        return 'doughnut';
    }
}
