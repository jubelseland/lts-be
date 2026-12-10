<?php

namespace App\Filament\Lts\Pages;

use App\Filament\Lts\Widgets\EcosystemGrowthChart;
use App\Filament\Lts\Widgets\LtsActivityChart;
use App\Filament\Lts\Widgets\LtsDashboardInsights;
use App\Filament\Lts\Widgets\LtsDashboardSummaryStats;
use App\Models\LtsUser;
use BackedEnum;
use Filament\Facades\Filament;
use Filament\Forms\Components\Select;
use Filament\Pages\Dashboard\Concerns\HasFiltersForm;
use Filament\Pages\Page;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;

class Overview extends Page
{
    use HasFiltersForm;

    protected static ?string $slug = 'dashboard';

    protected static ?string $navigationLabel = 'Dashboard';

    protected static string | BackedEnum | null $navigationIcon = Heroicon::OutlinedHome;

    protected static ?int $navigationSort = -2;

    protected static ?string $title = 'Dashboard';

    protected string $view = 'filament.lts.pages.overview';

    public static function canAccess(): bool
    {
        $user = Filament::auth()->user();

        return $user instanceof LtsUser && $user->is_active && $user->hasPermission('dashboard.view');
    }

    public function filtersForm(Schema $schema): Schema
    {
        return $schema->components([
            Select::make('period')
                ->label('Periode data')
                ->options([
                    '3' => '3 bulan terakhir',
                    '6' => '6 bulan terakhir',
                    '12' => '12 bulan terakhir',
                    '24' => '24 bulan terakhir',
                ])
                ->default('12')
                ->native(false)
                ->columnSpanFull()
                ->live(),
        ]);
    }

    /** @return array<class-string> */
    protected function getFooterWidgets(): array
    {
        return [
            LtsDashboardSummaryStats::class,
            LtsDashboardInsights::class,
            EcosystemGrowthChart::class,
            LtsActivityChart::class,
        ];
    }

    public function getFooterWidgetsColumns(): int | array
    {
        return ['default' => 1, 'xl' => 2];
    }
}
