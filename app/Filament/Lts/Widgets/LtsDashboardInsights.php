<?php

namespace App\Filament\Lts\Widgets;

use App\Models\Competition;
use App\Queries\LtsDashboardAnalyticsQuery;
use Filament\Widgets\Concerns\InteractsWithPageFilters;
use Filament\Widgets\Widget;

class LtsDashboardInsights extends Widget
{
    use InteractsWithPageFilters;

    protected static ?int $sort = -1;

    protected int | string | array $columnSpan = 'full';

    protected string $view = 'filament.lts.widgets.dashboard-insights';

    public ?string $selectedCompetitionId = null;

    public string $selectedFinancePeriod = 'all';

    /** @return array{periodLabel: string, queue: list<array{label: string, count: string}>, hasQueue: bool, financeTotals: list<array{label: string, amount: string, key: string}>, financeRows: list<array{competition: string, invoiceCount: string, invoiced: string, paymentCount: string, paid: string, expenses: string, balance: string, balanceIsPositive: bool}>, competitionOptions: array<string, string>, upcomingMatches: list<array{kickoff: string, competition: string, category: string, home: string, away: string, venue: string}>} */
    protected function getViewData(): array
    {
        $analytics = app(LtsDashboardAnalyticsQuery::class);
        $summary = $analytics->summaryCounts();
        $period = $this->selectedFinancePeriod === 'all'
            ? null
            : $analytics->normalizePeriod($this->selectedFinancePeriod);
        $finance = $analytics->financialSummaryByCompetition($period, $this->selectedCompetitionId);
        $queue = [
            ['label' => 'Pengajuan SSB menunggu tinjauan', 'count' => $summary['pending_tenant_applications']],
            ['label' => 'Pendaftaran perlu ditinjau', 'count' => $summary['pending_entries']],
            ['label' => 'Pertandingan menunggu hasil', 'count' => $summary['awaiting_results']],
            ['label' => 'Pembayaran menunggu verifikasi', 'count' => $summary['pending_payments']],
        ];
        $hasQueue = collect($queue)->contains(fn (array $item): bool => $item['count'] > 0);

        return [
            'periodLabel' => $period === null ? 'seluruh periode' : "{$period} bulan terakhir",
            'queue' => array_map(fn (array $item): array => [
                'label' => $item['label'],
                'count' => number_format($item['count'], 0, ',', '.'),
            ], $queue),
            'hasQueue' => $hasQueue,
            'financeTotals' => collect($finance['totals'])->map(fn (int $amount, string $key): array => [
                'key' => $key,
                'label' => match ($key) {
                    'invoiced' => 'Tagihan diterbitkan',
                    'paid' => 'Pembayaran terverifikasi',
                    'expenses' => 'Pengeluaran kompetisi',
                    default => 'Saldo bersih',
                },
                'amount' => $this->formatCurrency($amount),
            ])->values()->all(),
            'financeRows' => array_map(fn (array $row): array => [
                'competition' => $row['competition'],
                'invoiceCount' => number_format($row['invoice_count'], 0, ',', '.'),
                'invoiced' => $this->formatCurrency($row['invoiced']),
                'paymentCount' => number_format($row['payment_count'], 0, ',', '.'),
                'paid' => $this->formatCurrency($row['paid']),
                'expenses' => $this->formatCurrency($row['expenses']),
                'balance' => $this->formatCurrency($row['balance']),
                'balanceIsPositive' => $row['balance'] >= 0,
            ], $finance['rows']),
            'competitionOptions' => Competition::query()->orderBy('name')->pluck('name', 'id')->all(),
            'upcomingMatches' => $analytics->upcomingMatches(),
        ];
    }

    private function formatCurrency(int $amount): string
    {
        return 'Rp ' . number_format($amount, 0, ',', '.');
    }
}
