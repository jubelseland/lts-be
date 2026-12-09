<?php

namespace App\Filament\Lts\Resources\Matches\CompetitionMatches\Widgets;

use App\Enums\CompetitionMatchStatus;
use App\Filament\Lts\Resources\Matches\CompetitionMatches\Pages\ListCompetitionMatches;
use Filament\Widgets\Concerns\InteractsWithPageTable;
use Filament\Widgets\StatsOverviewWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;
use Illuminate\Database\Eloquent\Builder;

class CompetitionMatchSummaryStats extends StatsOverviewWidget
{
    use InteractsWithPageTable;

    protected static bool $isLazy = false;

    protected ?string $heading = 'Ringkasan pertandingan';

    protected ?string $description = 'Jumlah pertandingan menurut status dan filter aktif.';

    protected int | string | array $columnSpan = 'full';

    protected int | array | null $columns = ['default' => 2, 'md' => 3, 'xl' => 6];

    protected function getTablePage(): string
    {
        return ListCompetitionMatches::class;
    }

    protected function getPageTableQuery(): Builder
    {
        $page = $this->getTablePageInstance();
        $page->activeTab = null;

        return $page->getFilteredSortedTableQuery();
    }

    /** @return array<Stat> */
    protected function getStats(): array
    {
        $counts = (clone $this->getPageTableQuery())
            ->setEagerLoads([])
            ->reorder()
            ->select([])
            ->selectRaw('COUNT(*) as total')
            ->selectRaw('SUM(CASE WHEN matches.status = ? THEN 1 ELSE 0 END) as draft', [CompetitionMatchStatus::Draft->value])
            ->selectRaw('SUM(CASE WHEN matches.status = ? THEN 1 ELSE 0 END) as scheduled', [CompetitionMatchStatus::Scheduled->value])
            ->selectRaw('SUM(CASE WHEN matches.status IN (?, ?) THEN 1 ELSE 0 END) as running', [
                CompetitionMatchStatus::Live->value,
                CompetitionMatchStatus::AwaitingResult->value,
            ])
            ->selectRaw('SUM(CASE WHEN matches.status = ? THEN 1 ELSE 0 END) as completed', [CompetitionMatchStatus::Completed->value])
            ->selectRaw('SUM(CASE WHEN matches.status IN (?, ?) THEN 1 ELSE 0 END) as disrupted', [
                CompetitionMatchStatus::Postponed->value,
                CompetitionMatchStatus::Cancelled->value,
            ])
            ->toBase()
            ->first();

        return [
            Stat::make('Total pertandingan', $this->formatCount($counts?->total))
                ->description('Sesuai filter aktif')
                ->icon('heroicon-o-trophy')
                ->color('primary'),
            Stat::make('Draf', $this->formatCount($counts?->draft))
                ->description('Belum dijadwalkan')
                ->icon('heroicon-o-pencil-square')
                ->color('gray'),
            Stat::make('Terjadwal', $this->formatCount($counts?->scheduled))
                ->description('Menunggu kickoff')
                ->icon('heroicon-o-calendar-days')
                ->color('info'),
            Stat::make('Berlangsung', $this->formatCount($counts?->running))
                ->description('Live atau menunggu hasil')
                ->icon('heroicon-o-play-circle')
                ->color('danger'),
            Stat::make('Selesai', $this->formatCount($counts?->completed))
                ->description('Hasil resmi tersimpan')
                ->icon('heroicon-o-check-circle')
                ->color('success'),
            Stat::make('Ditunda / batal', $this->formatCount($counts?->disrupted))
                ->description('Perlu tindak lanjut')
                ->icon('heroicon-o-exclamation-triangle')
                ->color('warning'),
        ];
    }

    private function formatCount(mixed $count): string
    {
        return number_format((int) $count, 0, ',', '.');
    }
}
