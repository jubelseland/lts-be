<?php

namespace App\Filament\Platform\Resources\CompetitionPayments\Widgets;

use App\Enums\CompetitionPaymentStatus;
use App\Filament\App\Widgets\ModuleSummaryStats;
use App\Filament\Platform\Resources\CompetitionPayments\Pages\ListCompetitionPayments;
use App\Support\RupiahFormatter;
use Filament\Support\Icons\Heroicon;
use Filament\Widgets\Concerns\InteractsWithPageTable;
use stdClass;

class CompetitionPaymentSummaryStats extends ModuleSummaryStats
{
    use InteractsWithPageTable;

    protected function getTablePage(): string
    {
        return ListCompetitionPayments::class;
    }

    protected function getStats(): array
    {
        $page = $this->getTablePageInstance();
        $page->activeTab = null;

        $totals = $page->getFilteredSortedTableQuery()
            ->reorder()
            ->toBase()
            ->whereNull('voided_at')
            ->selectRaw('status, count(*) as total, sum(amount) as principal, sum(payer_fee_amount) as payer_fee, sum(coalesce(receiver_net_amount, amount)) as net, sum(mdr_amount) as mdr, sum(platform_fee_amount) as platform_fee')
            ->groupBy('status')
            ->get()
            ->keyBy('status');

        $pending = $totals->get(CompetitionPaymentStatus::PendingVerification->value);
        $verified = $totals->get(CompetitionPaymentStatus::Verified->value);
        $rejected = $totals->get(CompetitionPaymentStatus::Rejected->value);

        return [
            $this->stat('Menunggu verifikasi', $this->countValue($this->count($pending)), RupiahFormatter::format($this->gross($pending)) . ' menunggu keputusan LTS', Heroicon::OutlinedClock, 'warning'),
            $this->stat('Terverifikasi', $this->countValue($this->count($verified)), 'Total dibayar SSB ' . RupiahFormatter::format($this->gross($verified)), Heroicon::OutlinedCheckCircle, 'success'),
            $this->stat('Ditolak', $this->countValue($this->count($rejected)), 'Bukti ditolak petugas LTS', Heroicon::OutlinedXCircle, 'danger'),
            $this->stat('Diterima bersih LTS', RupiahFormatter::format($this->sum($verified, 'net')), 'Dari pembayaran terverifikasi', Heroicon::OutlinedBanknotes, 'info'),
            $this->stat(
                'Fee platform terutang',
                RupiahFormatter::format($this->sum($verified, 'platform_fee')),
                'MDR QRIS ' . RupiahFormatter::format($this->sum($verified, 'mdr')) . ' · piutang platform ke LTS',
                Heroicon::OutlinedReceiptPercent,
                'primary',
            ),
        ];
    }

    private function count(?stdClass $row): int
    {
        return $row instanceof stdClass ? (int) $row->total : 0;
    }

    private function sum(?stdClass $row, string $column): int
    {
        return $row instanceof stdClass ? (int) round((float) $row->{$column}) : 0;
    }

    private function gross(?stdClass $row): int
    {
        return $this->sum($row, 'principal') + $this->sum($row, 'payer_fee');
    }
}
