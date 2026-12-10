<?php

namespace App\Filament\Platform\Resources\StudentPaymentVerifications\Widgets;

use App\Filament\App\Widgets\ModuleSummaryStats;
use App\Filament\Platform\Resources\StudentPaymentVerifications\Pages\ListStudentPaymentVerifications;
use App\Support\RupiahFormatter;
use Filament\Support\Icons\Heroicon;
use Filament\Widgets\Concerns\InteractsWithPageTable;
use stdClass;

class StudentPaymentSummaryStats extends ModuleSummaryStats
{
    use InteractsWithPageTable;

    protected function getTablePage(): string
    {
        return ListStudentPaymentVerifications::class;
    }

    protected function getStats(): array
    {
        $page = $this->getTablePageInstance();
        $page->activeTab = null;

        $totals = $page->getFilteredSortedTableQuery()
            ->reorder()
            ->toBase()
            ->selectRaw('status, count(*) as total, sum(amount) as principal, sum(payer_fee_amount) as payer_fee, sum(coalesce(receiver_net_amount, amount)) as net, sum(mdr_amount) as mdr, sum(platform_fee_amount) as platform_fee')
            ->groupBy('status')
            ->get()
            ->keyBy('status');

        $pending = $totals->get('pending');
        $approved = $totals->get('paid');
        $rejected = $totals->get('failed');

        return [
            $this->stat('Perlu diverifikasi', $this->countValue($this->count($pending)), RupiahFormatter::format($this->gross($pending)) . ' menunggu keputusan', Heroicon::OutlinedClock, 'warning'),
            $this->stat('Disetujui', $this->countValue($this->count($approved)), 'Total dibayar siswa ' . RupiahFormatter::format($this->gross($approved)), Heroicon::OutlinedCheckCircle, 'success'),
            $this->stat('Ditolak', $this->countValue($this->count($rejected)), 'Siswa perlu mengunggah bukti baru', Heroicon::OutlinedXCircle, 'danger'),
            $this->stat('Masuk dompet SSB', RupiahFormatter::format($this->sum($approved, 'net')), 'Dari pembayaran yang disetujui', Heroicon::OutlinedWallet, 'info'),
            $this->stat(
                'MDR + fee platform',
                RupiahFormatter::format($this->sum($approved, 'mdr') + $this->sum($approved, 'platform_fee')),
                'MDR ' . RupiahFormatter::format($this->sum($approved, 'mdr')) . ' · Fee platform ' . RupiahFormatter::format($this->sum($approved, 'platform_fee')),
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
