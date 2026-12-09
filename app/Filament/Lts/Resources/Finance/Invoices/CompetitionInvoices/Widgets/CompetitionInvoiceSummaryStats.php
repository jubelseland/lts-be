<?php

namespace App\Filament\Lts\Resources\Finance\Invoices\CompetitionInvoices\Widgets;

use App\Enums\CompetitionPaymentStatus;
use App\Models\CompetitionInvoice;
use App\Models\CompetitionPayment;
use App\Support\RupiahFormatter;
use Filament\Widgets\StatsOverviewWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;
use Illuminate\Database\Eloquent\Builder;
use Livewire\Attributes\On;

class CompetitionInvoiceSummaryStats extends StatsOverviewWidget
{
    protected int | string | array $columnSpan = 'full';

    protected int | array | null $columns = ['default' => 1, 'sm' => 2, 'xl' => 3];

    #[On('competition-payment-proof-reviewed')]
    public function refreshSummary(): void {}

    /** @return array<Stat> */
    protected function getStats(): array
    {
        $invoices = CompetitionInvoice::query()
            ->whereNull('cancelled_at')
            ->selectRaw('COUNT(*) as invoice_count')
            ->selectRaw('COALESCE(SUM(amount), 0) as invoiced_amount')
            ->first();

        $payments = CompetitionPayment::query()
            ->whereNull('voided_at')
            ->whereHas('invoice', fn (Builder $query): Builder => $query->whereNull('cancelled_at'))
            ->selectRaw(
                'COALESCE(SUM(CASE WHEN status = ? THEN amount ELSE 0 END), 0) as received_amount',
                [CompetitionPaymentStatus::Verified->value],
            )
            ->selectRaw(
                'COALESCE(SUM(CASE WHEN status = ? THEN 1 ELSE 0 END), 0) as pending_count',
                [CompetitionPaymentStatus::PendingVerification->value],
            )
            ->selectRaw(
                'COALESCE(SUM(CASE WHEN status = ? THEN COALESCE(receiver_net_amount, amount) ELSE 0 END), 0) as net_amount',
                [CompetitionPaymentStatus::Verified->value],
            )
            ->selectRaw(
                'COALESCE(SUM(CASE WHEN status = ? THEN platform_fee_amount ELSE 0 END), 0) as platform_fee_amount',
                [CompetitionPaymentStatus::Verified->value],
            )
            ->first();

        $invoiceCount = (int) ($invoices?->invoice_count ?? 0);
        $invoicedAmount = (int) ($invoices?->invoiced_amount ?? 0);
        $receivedAmount = (int) ($payments?->received_amount ?? 0);
        $pendingCount = (int) ($payments?->pending_count ?? 0);
        $netAmount = (int) ($payments?->net_amount ?? 0);
        $platformFeeAmount = (int) ($payments?->platform_fee_amount ?? 0);
        $outstanding = max($invoicedAmount - $receivedAmount, 0);

        return [
            Stat::make('Tagihan aktif', number_format($invoiceCount, 0, ',', '.'))
                ->description('Tagihan yang belum dibatalkan')
                ->icon('heroicon-o-document-text')
                ->color('primary'),
            Stat::make('Total ditagihkan', RupiahFormatter::format($invoicedAmount))
                ->description('Nilai seluruh tagihan aktif')
                ->icon('heroicon-o-banknotes')
                ->color('primary'),
            Stat::make('Pembayaran terverifikasi', RupiahFormatter::format($receivedAmount))
                ->description('Dana yang sudah diterima')
                ->icon('heroicon-o-check-circle')
                ->color('success'),
            Stat::make('Dana bersih diterima', RupiahFormatter::format($netAmount))
                ->description($platformFeeAmount > 0
                    ? 'Setelah MDR QRIS; fee platform ' . RupiahFormatter::format($platformFeeAmount) . ' terutang'
                    : 'Setelah MDR QRIS yang ditanggung LTS')
                ->icon('heroicon-o-wallet')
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
