<?php

namespace App\Filament\Lts\Resources\Entries\CompetitionEntries\Widgets;

use App\Enums\CompetitionEntryStatus;
use App\Filament\Lts\Resources\Entries\CompetitionEntries\Pages\ListCompetitionEntries;
use Filament\Widgets\Concerns\InteractsWithPageTable;
use Filament\Widgets\StatsOverviewWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;
use Livewire\Attributes\On;

class CompetitionEntrySummaryStats extends StatsOverviewWidget
{
    use InteractsWithPageTable;

    protected static bool $isLazy = false;

    protected ?string $heading = 'Ringkasan pendaftaran';

    protected ?string $description = 'Jumlah pendaftaran menurut status dan filter aktif.';

    protected int | string | array $columnSpan = 'full';

    protected int | array | null $columns = ['default' => 1, 'sm' => 2, 'lg' => 3, 'xl' => 5];

    protected function getTablePage(): string
    {
        return ListCompetitionEntries::class;
    }

    #[On('competition-payment-proof-reviewed')]
    public function refreshSummary(): void {}

    /** @return array<Stat> */
    protected function getStats(): array
    {
        $counts = (clone $this->getPageTableQuery())
            ->setEagerLoads([])
            ->reorder()
            ->select([])
            ->selectRaw('COUNT(*) as total')
            ->selectRaw('SUM(CASE WHEN competition_entries.status IN (?, ?) THEN 1 ELSE 0 END) as pending', [
                CompetitionEntryStatus::Submitted->value,
                CompetitionEntryStatus::UnderReview->value,
            ])
            ->selectRaw('SUM(CASE WHEN competition_entries.status = ? THEN 1 ELSE 0 END) as approved', [CompetitionEntryStatus::Approved->value])
            ->selectRaw('SUM(CASE WHEN competition_entries.status = ? THEN 1 ELSE 0 END) as rejected', [CompetitionEntryStatus::Rejected->value])
            ->selectRaw('SUM(CASE WHEN competition_entries.status = ? THEN 1 ELSE 0 END) as withdrawn', [CompetitionEntryStatus::Withdrawn->value])
            ->toBase()
            ->first();

        return [
            Stat::make('Total pendaftaran', $this->formatCount($counts?->total))
                ->description('Semua peserta kompetisi')
                ->icon('heroicon-o-clipboard-document-list')
                ->color('primary'),
            Stat::make('Menunggu proses', $this->formatCount($counts?->pending))
                ->description('Diajukan atau sedang ditinjau')
                ->icon('heroicon-o-clock')
                ->color('warning'),
            Stat::make('Disetujui', $this->formatCount($counts?->approved))
                ->description('Peserta diterima')
                ->icon('heroicon-o-check-circle')
                ->color('success'),
            Stat::make('Ditolak', $this->formatCount($counts?->rejected))
                ->description('Pendaftaran tidak diterima')
                ->icon('heroicon-o-x-circle')
                ->color('danger'),
            Stat::make('Ditarik', $this->formatCount($counts?->withdrawn))
                ->description('Pendaftaran dibatalkan oleh pengaju')
                ->icon('heroicon-o-arrow-uturn-left')
                ->color('gray'),
        ];
    }

    private function formatCount(mixed $count): string
    {
        return number_format((int) $count, 0, ',', '.');
    }
}
