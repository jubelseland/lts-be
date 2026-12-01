<?php

namespace App\Filament\Lts\Widgets;

use App\Models\Club;
use App\Models\Player;
use App\Models\Tenant;
use App\Queries\LtsDashboardAnalyticsQuery;

class EcosystemGrowthChart extends LtsDashboardChartWidget
{
    protected ?string $heading = 'Pertumbuhan ekosistem';

    protected ?string $description = 'SSB, klub, dan pemain baru per bulan sesuai periode yang dipilih.';

    protected int | string | array $columnSpan = 1;

    protected static ?int $sort = 1;

    protected function getData(): array
    {
        $analytics = app(LtsDashboardAnalyticsQuery::class);
        $period = $this->selectedPeriod($analytics);
        $ssb = $analytics->monthlyCounts(Tenant::query(), 'created_at', $period);
        $clubs = $analytics->monthlyCounts(Club::query(), 'created_at', $period);
        $players = $analytics->monthlyCounts(Player::query(), 'created_at', $period);

        return [
            'datasets' => [
                ['label' => 'SSB baru', 'data' => $ssb['values'], 'borderColor' => '#293b91', 'backgroundColor' => '#293b91', 'tension' => 0.35],
                ['label' => 'Klub baru', 'data' => $clubs['values'], 'borderColor' => '#c91d2e', 'backgroundColor' => '#c91d2e', 'tension' => 0.35],
                ['label' => 'Pemain baru', 'data' => $players['values'], 'borderColor' => '#16845b', 'backgroundColor' => '#16845b', 'tension' => 0.35],
            ],
            'labels' => $ssb['labels'],
        ];
    }

    protected function getType(): string
    {
        return 'line';
    }
}
