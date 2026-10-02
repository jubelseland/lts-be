<?php

namespace App\Filament\App\Widgets;

use App\Filament\App\Resources\FinancePaymentAttempts\Pages\ManageFinancePaymentAttempts;
use Filament\Support\Icons\Heroicon;
use Filament\Widgets\Concerns\InteractsWithPageTable;

class FinancePaymentAttemptSummaryStats extends ModuleSummaryStats
{
    use InteractsWithPageTable;

    protected function getTablePage(): string
    {
        return ManageFinancePaymentAttempts::class;
    }

    protected function getStats(): array
    {
        $tenantId = $this->tenantId();

        if ($tenantId === null) {
            return [];
        }

        $query = $this->getPageTableQuery()
            ->where('finance_payment_attempts.tenant_id', $tenantId);
        $total = (clone $query)->count();
        $pending = (clone $query)->where('status', 'pending')->count();
        $pendingAmount = (clone $query)->where('status', 'pending')->sum('amount');
        $approved = (clone $query)->where('status', 'paid')->count();
        $approvedAmount = (clone $query)->where('status', 'paid')->sum('amount');
        $totalAmount = (clone $query)->sum('amount');
        $unsuccessful = (clone $query)->whereIn('status', ['failed', 'expired', 'cancelled'])->count();
        $hasStatusFilter = filled(data_get($this->tableFilters, 'status.value'))
            || filled(data_get($this->tableFilters, 'status'));
        $periodDescription = $hasStatusFilter ? 'Sesuai filter status' : 'Seluruh periode';

        return [
            $this->stat('Total pengajuan', $this->countValue($total), $periodDescription, Heroicon::OutlinedReceiptPercent, 'primary'),
            $this->stat(
                'Menunggu verifikasi',
                $this->countValue($pending),
                $this->moneyValue($pendingAmount) . ' perlu ditinjau',
                Heroicon::OutlinedClock,
                $pending > 0 ? 'warning' : 'success',
            ),
            $this->stat(
                'Disetujui',
                $this->countValue($approved),
                $this->moneyValue($approvedAmount) . ' berhasil dibayar',
                Heroicon::OutlinedCheckCircle,
                'success',
            ),
            $this->stat('Total nominal', $this->moneyValue($totalAmount), $this->countValue($unsuccessful) . ' tidak berhasil', Heroicon::OutlinedBanknotes, 'info'),
        ];
    }

    private function moneyValue(mixed $value): string
    {
        return 'Rp' . number_format((float) $value, 0, ',', '.');
    }
}
