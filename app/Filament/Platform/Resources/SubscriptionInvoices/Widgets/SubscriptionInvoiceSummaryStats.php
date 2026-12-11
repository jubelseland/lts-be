<?php

namespace App\Filament\Platform\Resources\SubscriptionInvoices\Widgets;

use App\Enums\SubscriptionInvoiceStatus;
use App\Filament\App\Widgets\ModuleSummaryStats;
use App\Filament\Platform\Resources\SubscriptionInvoices\Pages\ListSubscriptionInvoices;
use App\Support\RupiahFormatter;
use Filament\Support\Icons\Heroicon;
use Filament\Widgets\Concerns\InteractsWithPageTable;
use Illuminate\Support\Collection;

/** Counts and amounts of the invoices left by the filters above, whichever tab is open. */
class SubscriptionInvoiceSummaryStats extends ModuleSummaryStats
{
    use InteractsWithPageTable;

    protected function getTablePage(): string
    {
        return ListSubscriptionInvoices::class;
    }

    protected function getStats(): array
    {
        $page = $this->getTablePageInstance();
        $page->activeTab = null;

        $totals = $page->getFilteredSortedTableQuery()
            ->reorder()
            ->toBase()
            ->selectRaw('status, count(*) as total, sum(total_amount) as amount')
            ->groupBy('status')
            ->get()
            ->keyBy('status');

        [$pending, $pendingAmount] = $this->totalsOf($totals, SubscriptionInvoiceStatus::PendingVerification);
        [$open, $openAmount] = $this->totalsOf($totals, SubscriptionInvoiceStatus::Open);
        [$paid, $paidAmount] = $this->totalsOf($totals, SubscriptionInvoiceStatus::Paid);
        [$cancelled] = $this->totalsOf($totals, SubscriptionInvoiceStatus::Cancelled);

        return [
            $this->stat('Perlu diverifikasi', $this->countValue($pending), RupiahFormatter::format($pendingAmount) . ' menunggu keputusan', Heroicon::OutlinedClock, 'warning'),
            $this->stat('Belum dibayar', $this->countValue($open), RupiahFormatter::format($openAmount) . ' belum ditransfer SSB', Heroicon::OutlinedExclamationTriangle, 'danger'),
            $this->stat('Lunas', RupiahFormatter::format($paidAmount), $this->countValue($paid) . ' invoice disetujui', Heroicon::OutlinedCheckCircle, 'success'),
            $this->stat('Dibatalkan', $this->countValue($cancelled), 'Diganti atau dibatalkan', Heroicon::OutlinedXCircle, 'gray'),
        ];
    }

    /**
     * @param  Collection<array-key, mixed>  $totals
     * @return array{int, int}
     */
    private function totalsOf(Collection $totals, SubscriptionInvoiceStatus $status): array
    {
        $row = $totals->get($status->value);

        return [(int) ($row->total ?? 0), (int) ($row->amount ?? 0)];
    }
}
