<?php

namespace App\Filament\Platform\Widgets;

use App\Queries\PlatformDashboardQuery;
use Filament\Support\RawJs;

class PlatformTransactionChart extends PlatformChartWidget
{
    /** @var array<string, string> */
    private const array FLOW_LABELS = [
        'subscription' => 'Langganan SSB',
        'student_bill' => 'Tagihan siswa',
        'competition' => 'Kompetisi',
    ];

    protected ?string $heading = 'Nilai transaksi yang diproses';

    protected ?string $description = 'Total uang yang ditransfer lewat tiap alur, termasuk milik SSB dan LTS.';

    protected int | string | array $columnSpan = ['default' => 1, 'xl' => 2];

    protected function getData(): array
    {
        $query = app(PlatformDashboardQuery::class);
        $trend = $query->trend($this->period());
        $datasets = [];

        foreach ($query->sources() as $key => $source) {
            $datasets[] = [
                'label' => self::FLOW_LABELS[$key],
                'data' => $trend['volume'][$key],
                'borderColor' => $source['color'],
                'backgroundColor' => $source['color'],
                'borderWidth' => 2,
                'pointRadius' => 3,
                'tension' => 0.3,
            ];
        }

        return ['datasets' => $datasets, 'labels' => $trend['labels']];
    }

    protected function getOptions(): RawJs
    {
        return $this->rupiahOptions(stacked: false);
    }

    protected function getType(): string
    {
        return 'line';
    }
}
