<?php

namespace App\Filament\Lts\Resources\Rosters\CompetitionRosterResource\Widgets;

use App\Enums\CompetitionRosterStatus;
use App\Models\CompetitionRoster;
use Filament\Widgets\StatsOverviewWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;

class CompetitionRosterSummaryStats extends StatsOverviewWidget
{
    protected ?string $heading = 'Ringkasan roster kompetisi';

    protected ?string $description = 'Jumlah siswa roster berdasarkan status.';

    protected int | string | array $columnSpan = 'full';

    protected int | array | null $columns = ['default' => 1, 'sm' => 2, 'lg' => 3, 'xl' => 5];

    /** @return array<Stat> */
    protected function getStats(): array
    {
        $counts = CompetitionRoster::query()
            ->selectRaw('COUNT(*) as total')
            ->selectRaw('COALESCE(SUM(CASE WHEN status = ? THEN 1 ELSE 0 END), 0) as pending', [CompetitionRosterStatus::Pending->value])
            ->selectRaw('COALESCE(SUM(CASE WHEN status = ? THEN 1 ELSE 0 END), 0) as verified', [CompetitionRosterStatus::Verified->value])
            ->selectRaw('COALESCE(SUM(CASE WHEN status = ? THEN 1 ELSE 0 END), 0) as rejected', [CompetitionRosterStatus::Rejected->value])
            ->selectRaw('COALESCE(SUM(CASE WHEN status = ? THEN 1 ELSE 0 END), 0) as withdrawn', [CompetitionRosterStatus::Withdrawn->value])
            ->first();

        return [
            Stat::make('Total siswa roster', $this->formatCount($counts?->total))
                ->description('Semua entri roster kompetisi')
                ->icon('heroicon-o-users')
                ->color('primary'),
            Stat::make('Menunggu verifikasi', $this->formatCount($counts?->pending))
                ->description('Perlu diperiksa LTS')
                ->icon('heroicon-o-clock')
                ->color('warning'),
            Stat::make('Terverifikasi', $this->formatCount($counts?->verified))
                ->description('Siswa roster disetujui')
                ->icon('heroicon-o-check-circle')
                ->color('success'),
            Stat::make('Ditolak', $this->formatCount($counts?->rejected))
                ->description('Siswa roster tidak lolos')
                ->icon('heroicon-o-x-circle')
                ->color('danger'),
            Stat::make('Ditarik', $this->formatCount($counts?->withdrawn))
                ->description('Siswa roster ditarik')
                ->icon('heroicon-o-arrow-uturn-left')
                ->color('gray'),
        ];
    }

    private function formatCount(mixed $count): string
    {
        return number_format((int) $count, 0, ',', '.');
    }
}
