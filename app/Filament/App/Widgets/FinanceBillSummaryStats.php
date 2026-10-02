<?php

namespace App\Filament\App\Widgets;

use App\Filament\App\Resources\FinanceBills\Pages\ManageFinanceBills;
use Filament\Support\Icons\Heroicon;
use Filament\Widgets\Concerns\InteractsWithPageTable;
use Illuminate\Database\Eloquent\Builder;

class FinanceBillSummaryStats extends ModuleSummaryStats
{
    use InteractsWithPageTable;

    protected function getTablePage(): string
    {
        return ManageFinanceBills::class;
    }

    protected function getStats(): array
    {
        $tenantId = $this->tenantId();

        if ($tenantId === null) {
            return [];
        }

        $query = $this->getPageTableQuery()
            ->where('finance_bills.tenant_id', $tenantId);
        $withoutPaymentAttempt = (clone $query)->whereDoesntHave('paymentAttempts');
        $overdueWithoutPaymentAttempt = (clone $withoutPaymentAttempt)
            ->whereIn('status', ['issued', 'partially_paid', 'overdue'])
            ->where(function (Builder $query): void {
                $query
                    ->where('status', 'overdue')
                    ->orWhereDate('due_date', '<', today());
            });
        $withoutPaymentAttemptCount = $withoutPaymentAttempt->count();
        $overdueWithoutPaymentAttemptCount = $overdueWithoutPaymentAttempt->count();
        $overdueWithoutPaymentAttemptAmount = (clone $overdueWithoutPaymentAttempt)->sum('amount_due');
        $paidBillCount = (clone $query)->where('status', 'paid')->count();

        return [
            $this->stat('Total tagihan', $this->countValue((clone $query)->count()), 'Seluruh data tagihan', Heroicon::OutlinedRectangleStack, 'primary'),
            $this->stat('Yang Sudah Bayar Tagihan', $this->countValue($paidBillCount), 'Tagihan yang sudah lunas', Heroicon::OutlinedCheckCircle, 'success'),
            $this->stat(
                'Belum bayar Tagihan',
                $this->countValue($withoutPaymentAttemptCount),
                'Belum ada pengajuan pembayaran',
                Heroicon::OutlinedClock,
                $withoutPaymentAttemptCount > 0 ? 'warning' : 'success',
            ),
            $this->stat(
                'Jatuh tempo belum dibayar',
                $this->countValue($overdueWithoutPaymentAttemptCount),
                $this->moneyValue($overdueWithoutPaymentAttemptAmount) . ' perlu ditindaklanjuti',
                Heroicon::OutlinedExclamationTriangle,
                $overdueWithoutPaymentAttemptCount > 0 ? 'danger' : 'success',
            ),
        ];
    }

    private function moneyValue(mixed $value): string
    {
        return 'Rp' . number_format((float) $value, 0, ',', '.');
    }
}
