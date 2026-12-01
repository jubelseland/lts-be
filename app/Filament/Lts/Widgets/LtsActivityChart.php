<?php

namespace App\Filament\Lts\Widgets;

use App\Models\Competition;
use App\Models\CompetitionEntry;
use App\Queries\LtsDashboardAnalyticsQuery;

class LtsActivityChart extends LtsDashboardChartWidget
{
    protected ?string $heading = 'Aktivitas kompetisi dan pendaftaran';

    protected ?string $description = 'Kompetisi dibuat dan pendaftaran diajukan per bulan pada periode terpilih.';

    protected int | string | array $columnSpan = 1;

    protected static ?int $sort = 2;

    protected function getData(): array
    {
        $analytics = app(LtsDashboardAnalyticsQuery::class);
        $period = $this->selectedPeriod($analytics);
        $competitions = $analytics->monthlyCounts(Competition::query(), 'created_at', $period);
        $entries = $analytics->monthlyCounts(CompetitionEntry::query()->whereNotNull('submitted_at'), 'submitted_at', $period);

        return [
            'datasets' => [
                ['label' => 'Kompetisi dibuat', 'data' => $competitions['values'], 'backgroundColor' => '#293b91', 'borderRadius' => 5],
                ['label' => 'Pendaftaran diajukan', 'data' => $entries['values'], 'backgroundColor' => '#16845b', 'borderRadius' => 5],
            ],
            'labels' => $competitions['labels'],
        ];
    }

    protected function getType(): string
    {
        return 'bar';
    }
}
