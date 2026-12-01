<?php

namespace App\Filament\Lts\Widgets;

use App\Queries\LtsDashboardAnalyticsQuery;
use Filament\Widgets\StatsOverviewWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;

class LtsDashboardSummaryStats extends StatsOverviewWidget
{
    protected static ?int $sort = -2;

    protected int | string | array $columnSpan = 'full';

    protected int | array | null $columns = ['default' => 1, 'sm' => 2, 'xl' => 5];

    /** @return array<Stat> */
    protected function getStats(): array
    {
        $counts = app(LtsDashboardAnalyticsQuery::class)->summaryCounts();
        $followUpCount = $counts['pending_tenant_applications'] + $counts['pending_entries'] + $counts['awaiting_results'] + $counts['pending_payments'];

        return [
            Stat::make('SSB aktif', $this->formatCount($counts['ssb']))
                ->description($this->contextCount($counts['pending_tenant_applications'], 'pengajuan menunggu tinjauan'))
                ->icon('heroicon-o-building-office-2')
                ->color('primary')
                ->descriptionIcon('heroicon-m-clock'),
            Stat::make('Klub aktif', $this->formatCount($counts['clubs']))
                ->description('Bagian dari ekosistem LTS')
                ->icon('heroicon-o-rectangle-stack')
                ->color('primary'),
            Stat::make('Pemain aktif', $this->formatCount($counts['players']))
                ->description('Pemain terdaftar')
                ->icon('heroicon-o-users')
                ->color('success')
                ->descriptionIcon('heroicon-m-user-group'),
            Stat::make('Kompetisi berjalan', $this->formatCount($counts['active_competitions']))
                ->description($this->contextCount($counts['pending_entries'], 'pendaftaran perlu ditinjau'))
                ->icon('heroicon-o-trophy')
                ->color('warning')
                ->descriptionIcon('heroicon-m-clipboard-document-list'),
            Stat::make('Perlu tindak lanjut', $this->formatCount($followUpCount))
                ->description(sprintf(
                    'SSB %s · daftar %s · hasil %s · bayar %s',
                    $this->formatCount($counts['pending_tenant_applications']),
                    $this->formatCount($counts['pending_entries']),
                    $this->formatCount($counts['awaiting_results']),
                    $this->formatCount($counts['pending_payments']),
                ))
                ->icon('heroicon-o-clipboard-document-check')
                ->color($followUpCount > 0 ? 'warning' : 'success'),
        ];
    }

    private function formatCount(int $count): string
    {
        return number_format($count, 0, ',', '.');
    }

    private function contextCount(int $count, string $label): string
    {
        return sprintf('%s %s', $this->formatCount($count), $label);
    }
}
