<?php

namespace App\Filament\Platform\Widgets;

use App\Queries\PlatformDashboardQuery;
use App\Support\RupiahFormatter;
use Filament\Widgets\Concerns\InteractsWithPageFilters;
use Filament\Widgets\Widget;

class PlatformRevenueHero extends Widget
{
    use InteractsWithPageFilters;

    protected static bool $isLazy = false;

    protected int | string | array $columnSpan = 'full';

    protected string $view = 'filament.platform.widgets.revenue-hero';

    /** @return array{periodLabel: string, total: string, change: ?float, previous: string, sources: list<array{key: string, label: string, color: string, amount: string, detail: string, share: float}>, receivable: ?string} */
    protected function getViewData(): array
    {
        $query = app(PlatformDashboardQuery::class);
        $period = $query::normalizePeriod($this->pageFilters['period'] ?? null);
        $revenue = $query->revenue($period);
        $details = [
            'subscription' => 'invoice lunas, setelah MDR QRIS',
            'student_bill' => 'pembayaran siswa disetujui',
            'competition' => 'pembayaran kompetisi disetujui',
        ];
        $sources = [];

        foreach ($query->sources() as $key => $source) {
            $own = $revenue['sources'][$key];
            $sources[] = [
                'key' => $key,
                ...$source,
                'amount' => RupiahFormatter::format($own['revenue']),
                'detail' => number_format($own['count'], 0, ',', '.') . ' ' . $details[$key],
                'share' => $revenue['total'] === 0 ? 0.0 : round($own['revenue'] / $revenue['total'] * 100, 1),
            ];
        }

        $receivable = $revenue['sources']['competition']['revenue'];

        return [
            'periodLabel' => $query::PERIODS[$period],
            'total' => RupiahFormatter::format($revenue['total']),
            'change' => $revenue['change'],
            'previous' => RupiahFormatter::format($revenue['previous']),
            'sources' => $sources,
            'receivable' => $receivable > 0 ? RupiahFormatter::format($receivable) : null,
        ];
    }
}
