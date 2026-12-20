<?php

namespace App\Filament\Platform\Pages;

use App\Filament\Platform\Widgets\PlatformActionQueue;
use App\Filament\Platform\Widgets\PlatformKeyStats;
use App\Filament\Platform\Widgets\PlatformRevenueChart;
use App\Filament\Platform\Widgets\PlatformRevenueHero;
use App\Filament\Platform\Widgets\PlatformSsbGrowthChart;
use App\Filament\Platform\Widgets\PlatformSubscriptionChart;
use App\Filament\Platform\Widgets\PlatformTransactionChart;
use App\Filament\Platform\Widgets\PlatformWatchlists;
use App\Queries\PlatformDashboardQuery;
use Filament\Forms\Components\Select;
use Filament\Pages\Dashboard as BaseDashboard;
use Filament\Pages\Dashboard\Concerns\HasFiltersForm;
use Filament\Schemas\Schema;

class Dashboard extends BaseDashboard
{
    use HasFiltersForm;

    protected static ?string $title = 'Dashboard';

    public function filtersForm(Schema $schema): Schema
    {
        return $schema->components([
            Select::make('period')
                ->label('Periode')
                ->options(PlatformDashboardQuery::PERIODS)
                ->default(PlatformDashboardQuery::DEFAULT_PERIOD)
                ->selectablePlaceholder(false)
                ->native(false)
                ->live(),
        ]);
    }

    /** @return array<class-string> */
    public function getWidgets(): array
    {
        return [
            PlatformRevenueHero::class,
            PlatformActionQueue::class,
            PlatformKeyStats::class,
            PlatformRevenueChart::class,
            PlatformSubscriptionChart::class,
            PlatformTransactionChart::class,
            PlatformSsbGrowthChart::class,
            PlatformWatchlists::class,
        ];
    }

    /** @return array<string, int> */
    public function getColumns(): int | array
    {
        return ['default' => 1, 'xl' => 3];
    }
}
