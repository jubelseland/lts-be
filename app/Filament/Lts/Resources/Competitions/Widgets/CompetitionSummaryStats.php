<?php

namespace App\Filament\Lts\Resources\Competitions\Widgets;

use App\Enums\CompetitionStatus;
use App\Models\Competition;
use Filament\Widgets\StatsOverviewWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;

class CompetitionSummaryStats extends StatsOverviewWidget
{
    protected ?string $heading = 'Ringkasan kompetisi';

    protected ?string $description = 'Jumlah kompetisi menurut status saat ini.';

    protected int | string | array $columnSpan = 'full';

    protected int | array | null $columns = ['default' => 1, 'sm' => 2, 'xl' => 3];

    /** @return array<Stat> */
    protected function getStats(): array
    {
        $counts = Competition::query()
            ->selectRaw('COUNT(*) as total')
            ->selectRaw('SUM(CASE WHEN status = ? THEN 1 ELSE 0 END) as draft', [CompetitionStatus::Draft->value])
            ->selectRaw('SUM(CASE WHEN status = ? THEN 1 ELSE 0 END) as registration', [CompetitionStatus::Registration->value])
            ->selectRaw('SUM(CASE WHEN status = ? THEN 1 ELSE 0 END) as active', [CompetitionStatus::Active->value])
            ->selectRaw('SUM(CASE WHEN status = ? THEN 1 ELSE 0 END) as completed', [CompetitionStatus::Completed->value])
            ->selectRaw('SUM(CASE WHEN status = ? THEN 1 ELSE 0 END) as cancelled', [CompetitionStatus::Cancelled->value])
            ->first();

        return [
            Stat::make('Total kompetisi', $this->formatCount($counts?->total))
                ->description('Seluruh kompetisi')
                ->icon('heroicon-o-trophy')
                ->color('primary'),
            Stat::make('Draf', $this->formatCount($counts?->draft))
                ->description('Belum dibuka')
                ->icon('heroicon-o-pencil-square')
                ->color('gray'),
            Stat::make('Pendaftaran', $this->formatCount($counts?->registration))
                ->description('Pendaftaran dibuka')
                ->icon('heroicon-o-clipboard-document-list')
                ->color('info'),
            Stat::make('Berjalan', $this->formatCount($counts?->active))
                ->description('Sedang berlangsung')
                ->icon('heroicon-o-play')
                ->color('success'),
            Stat::make('Selesai', $this->formatCount($counts?->completed))
                ->description('Kompetisi selesai')
                ->icon('heroicon-o-check-circle')
                ->color('primary'),
            Stat::make('Dibatalkan', $this->formatCount($counts?->cancelled))
                ->description('Tidak dilanjutkan')
                ->icon('heroicon-o-x-circle')
                ->color('danger'),
        ];
    }

    private function formatCount(mixed $count): string
    {
        return number_format((int) $count, 0, ',', '.');
    }
}
