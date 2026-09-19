<?php

namespace App\Filament\App\Widgets;

use App\Filament\App\Resources\FinancePayments\Pages\ManageFinancePayments;
use Filament\Support\Icons\Heroicon;
use Filament\Widgets\Concerns\InteractsWithPageTable;

class FinancePaymentSummaryStats extends ModuleSummaryStats
{
    use InteractsWithPageTable;

    protected function getTablePage(): string
    {
        return ManageFinancePayments::class;
    }

    protected function getStats(): array
    {
        $tenantId = $this->tenantId();

        if ($tenantId === null) {
            return [];
        }

        $query = $this->getPageTableQuery()
            ->where('finance_payments.tenant_id', $tenantId);
        $hasDateRange = filled(data_get($this->tableFilters, 'date_range.date_from'))
            || filled(data_get($this->tableFilters, 'date_range.date_until'));
        $periodDescription = $hasDateRange ? 'Sesuai range tanggal' : 'Seluruh periode';

        return [
            $this->stat('Total transaksi', $this->countValue((clone $query)->count()), $periodDescription, Heroicon::OutlinedReceiptPercent, 'primary'),
            $this->stat('Total dibayar', $this->moneyValue((clone $query)->sum('amount_paid')), 'Akumulasi pembayaran', Heroicon::OutlinedBanknotes, 'success'),
            $this->stat('Biaya admin', $this->moneyValue((clone $query)->sum('fee_amount')), 'Total biaya transaksi', Heroicon::OutlinedCalculator, 'warning'),
            $this->stat('Sudah diselesaikan', $this->countValue((clone $query)->whereNotNull('settled_at')->count()), 'Pembayaran berhasil diselesaikan', Heroicon::OutlinedCheckCircle, 'info'),
        ];
    }

    private function moneyValue(mixed $value): string
    {
        return 'Rp' . number_format((float) $value, 0, ',', '.');
    }
}
