<?php

namespace App\Filament\App\Widgets;

use App\Filament\App\Resources\MarketplaceOrders\Pages\ManageMarketplaceOrders;
use App\Models\MarketplaceOrderItem;
use Filament\Support\Icons\Heroicon;
use Filament\Widgets\Concerns\InteractsWithPageTable;

class MarketplaceOrderSummaryStats extends ModuleSummaryStats
{
    use InteractsWithPageTable;

    protected function getTablePage(): string
    {
        return ManageMarketplaceOrders::class;
    }

    protected function getStats(): array
    {
        $tenantId = $this->tenantId();

        if ($tenantId === null) {
            return [];
        }

        $query = $this->getPageTableQuery()
            ->where('marketplace_orders.tenant_id', $tenantId);
        $total = (clone $query)->count();
        $pending = (clone $query)->where('marketplace_orders.status', 'pending')->count();
        $completed = (clone $query)->where('marketplace_orders.status', 'completed')->count();
        $completedOrderIds = (clone $query)
            ->where('marketplace_orders.status', 'completed')
            ->select('marketplace_orders.id')
            ->pluck('marketplace_orders.id');
        $revenue = MarketplaceOrderItem::query()
            ->where('tenant_id', $tenantId)
            ->whereIn('marketplace_order_id', $completedOrderIds)
            ->selectRaw('COALESCE(SUM(unit_price_snapshot * quantity), 0) as total')
            ->value('total');
        $hasDateRange = filled(data_get($this->tableFilters, 'date_range.date_from'))
            || filled(data_get($this->tableFilters, 'date_range.date_until'));
        $periodDescription = $hasDateRange ? 'Sesuai range tanggal' : 'Seluruh periode';

        return [
            $this->stat('Total pesanan', $this->countValue($total), $periodDescription, Heroicon::OutlinedReceiptPercent, 'primary'),
            $this->stat('Menunggu pembayaran', $this->countValue($pending), 'Belum diselesaikan', Heroicon::OutlinedClock, $pending > 0 ? 'warning' : 'success'),
            $this->stat('Selesai', $this->countValue($completed), 'Pesanan yang sudah dibayar', Heroicon::OutlinedCheckCircle, 'success'),
            $this->stat('Total penjualan', $this->moneyValue($revenue), 'Akumulasi pesanan selesai', Heroicon::OutlinedBanknotes, 'info'),
        ];
    }

    private function moneyValue(mixed $value): string
    {
        return 'Rp' . number_format((float) $value, 0, ',', '.');
    }
}
