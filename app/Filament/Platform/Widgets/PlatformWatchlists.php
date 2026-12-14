<?php

namespace App\Filament\Platform\Widgets;

use App\Filament\Platform\Resources\TenantSubscriptions\TenantSubscriptionResource;
use App\Queries\PlatformDashboardQuery;
use App\Support\RupiahFormatter;
use Filament\Widgets\Concerns\InteractsWithPageFilters;
use Filament\Widgets\Widget;

class PlatformWatchlists extends Widget
{
    use InteractsWithPageFilters;

    protected static bool $isLazy = false;

    protected int | string | array $columnSpan = 'full';

    protected string $view = 'filament.platform.widgets.watchlists';

    /** @return array<string, mixed> */
    protected function getViewData(): array
    {
        $query = app(PlatformDashboardQuery::class);
        $period = $query::normalizePeriod($this->pageFilters['period'] ?? null);
        $top = $query->topTenants($period);
        $highest = max(1, ...[0, ...array_column($top, 'revenue')]);
        $sources = $query->sources();
        $subscriptions = $query->hasSubscriptions();

        return [
            'periodLabel' => $query::PERIODS[$period],
            'top' => array_map(fn (array $tenant): array => [
                'name' => $tenant['name'],
                'revenue' => RupiahFormatter::format($tenant['revenue']),
                'volume' => RupiahFormatter::format($tenant['volume']),
                'share' => round($tenant['revenue'] / $highest * 100, 1),
            ], $top),
            'recent' => array_map(fn (array $row): array => [
                'time' => $row['at']->locale('id')->translatedFormat('j M, H:i'),
                'name' => $row['name'],
                'source' => $sources[$row['source']]['label'],
                'color' => $sources[$row['source']]['color'],
                'volume' => RupiahFormatter::format($row['volume']),
                'revenue' => RupiahFormatter::format($row['revenue']),
            ], $query->recentTransactions($period)),
            'subscriptions' => $subscriptions,
            'ending' => $subscriptions ? array_map(fn (array $row): array => [
                'name' => $row['name'],
                'plan' => $row['plan'] . ($row['trial'] ? ', uji coba' : ''),
                'date' => $row['date']->locale('id')->translatedFormat('j M Y'),
                'remaining' => $row['days'] === 0 ? 'Hari ini' : $row['days'] . ' hari lagi',
                'urgent' => $row['days'] <= 7,
            ], $query->endingSoon()) : [],
            'plans' => $subscriptions ? $query->saas()['plans'] : [],
            'subscriptionsUrl' => $subscriptions ? TenantSubscriptionResource::getUrl() : null,
        ];
    }
}
