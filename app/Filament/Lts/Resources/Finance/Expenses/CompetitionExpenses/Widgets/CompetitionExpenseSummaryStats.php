<?php

namespace App\Filament\Lts\Resources\Finance\Expenses\CompetitionExpenses\Widgets;

use App\Filament\Lts\Resources\Finance\Expenses\CompetitionExpenses\Pages\ListCompetitionExpenses;
use App\Support\RupiahFormatter;
use Filament\Widgets\Concerns\InteractsWithPageTable;
use Filament\Widgets\StatsOverviewWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;
use Livewire\Attributes\On;

class CompetitionExpenseSummaryStats extends StatsOverviewWidget
{
    use InteractsWithPageTable;

    protected int | string | array $columnSpan = 'full';

    protected int | array | null $columns = ['default' => 1, 'sm' => 3];

    #[On('competition-expense-voided')]
    public function refreshSummary(): void {}

    protected function getTablePage(): string
    {
        return ListCompetitionExpenses::class;
    }

    /** @return array<Stat> */
    protected function getStats(): array
    {
        $query = $this->getPageTableQuery()->reorder();
        $active = (clone $query)->whereNull('voided_at');
        $thisMonth = (clone $active)
            ->where('occurred_on', '>=', today()->startOfMonth()->toDateString())
            ->where('occurred_on', '<', today()->startOfMonth()->addMonth()->toDateString());
        $voided = (clone $query)->whereNotNull('voided_at');

        return [
            Stat::make('Total pengeluaran', RupiahFormatter::format((int) (clone $active)->sum('amount')))
                ->description(number_format((clone $active)->count(), 0, ',', '.') . ' pengeluaran aktif')
                ->icon('heroicon-o-banknotes')
                ->color('primary'),
            Stat::make('Pengeluaran bulan ini', RupiahFormatter::format((int) (clone $thisMonth)->sum('amount')))
                ->description(number_format((clone $thisMonth)->count(), 0, ',', '.') . ' pengeluaran bulan berjalan')
                ->icon('heroicon-o-calendar-days')
                ->color('warning'),
            Stat::make('Dibatalkan', RupiahFormatter::format((int) (clone $voided)->sum('amount')))
                ->description(number_format((clone $voided)->count(), 0, ',', '.') . ' pengeluaran, tidak masuk total')
                ->icon('heroicon-o-x-circle')
                ->color('gray'),
        ];
    }
}
