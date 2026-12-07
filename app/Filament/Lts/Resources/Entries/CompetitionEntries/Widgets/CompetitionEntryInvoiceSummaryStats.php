<?php

namespace App\Filament\Lts\Resources\Entries\CompetitionEntries\Widgets;

use App\Enums\CompetitionPaymentStatus;
use App\Filament\Lts\Resources\Entries\CompetitionEntries\Pages\ListCompetitionEntries;
use App\Models\CompetitionInvoice;
use App\Models\CompetitionPayment;
use App\Support\RupiahFormatter;
use Filament\Widgets\Concerns\InteractsWithPageTable;
use Filament\Widgets\StatsOverviewWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;
use Illuminate\Database\Eloquent\Builder;
use Livewire\Attributes\On;

class CompetitionEntryInvoiceSummaryStats extends StatsOverviewWidget
{
    use InteractsWithPageTable;

    protected static bool $isLazy = false;

    protected int | string | array $columnSpan = 'full';

    protected int | array | null $columns = ['default' => 1, 'sm' => 2, 'xl' => 5];

    protected function getTablePage(): string
    {
        return ListCompetitionEntries::class;
    }

    #[On('competition-payment-proof-reviewed')]
    public function refreshSummary(): void {}

    /** @return array<Stat> */
    protected function getStats(): array
    {
        $filteredEntryIds = (clone $this->getPageTableQuery())
            ->setEagerLoads([])
            ->reorder()
            ->select('competition_entries.id')
            ->toBase();

        $invoices = CompetitionInvoice::query()
            ->whereIn('competition_entry_id', clone $filteredEntryIds)
            ->whereNull('cancelled_at')
            ->selectRaw('COUNT(*) as invoice_count')
            ->selectRaw('COALESCE(SUM(amount), 0) as invoiced_amount')
            ->toBase()
            ->first();

        $payments = CompetitionPayment::query()
            ->whereNull('voided_at')
            ->whereHas('invoice', fn (Builder $query): Builder => $query
                ->whereIn('competition_entry_id', clone $filteredEntryIds)
                ->whereNull('cancelled_at'))
            ->selectRaw(
                'COALESCE(SUM(CASE WHEN status = ? THEN amount ELSE 0 END), 0) as received_amount',
                [CompetitionPaymentStatus::Verified->value],
            )
            ->selectRaw(
                'COALESCE(SUM(CASE WHEN status = ? THEN 1 ELSE 0 END), 0) as pending_count',
                [CompetitionPaymentStatus::PendingVerification->value],
            )
            ->toBase()
            ->first();

        $invoiceCount = (int) ($invoices->invoice_count ?? 0);
        $invoicedAmount = (int) ($invoices->invoiced_amount ?? 0);
        $receivedAmount = (int) ($payments->received_amount ?? 0);
        $pendingCount = (int) ($payments->pending_count ?? 0);
        $outstanding = max($invoicedAmount - $receivedAmount, 0);

        return [
            Stat::make('Tagihan aktif', number_format($invoiceCount, 0, ',', '.'))
                ->description('Tagihan sesuai filter aktif')
                ->icon('heroicon-o-document-text')
                ->color('primary'),
            Stat::make('Total ditagihkan', RupiahFormatter::format($invoicedAmount))
                ->description('Nilai tagihan sesuai filter')
                ->icon('heroicon-o-banknotes')
                ->color('primary'),
            Stat::make('Pembayaran terverifikasi', RupiahFormatter::format($receivedAmount))
                ->description('Dana yang sudah diterima')
                ->icon('heroicon-o-check-circle')
                ->color('success'),
            Stat::make('Menunggu verifikasi', number_format($pendingCount, 0, ',', '.'))
                ->description('Bukti pembayaran perlu ditinjau')
                ->icon('heroicon-o-clock')
                ->color($pendingCount > 0 ? 'warning' : 'success'),
            Stat::make('Sisa tagihan', RupiahFormatter::format($outstanding))
                ->description('Nilai yang belum terverifikasi')
                ->icon('heroicon-o-receipt-refund')
                ->color($outstanding > 0 ? 'warning' : 'success'),
        ];
    }
}
