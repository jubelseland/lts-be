<?php

namespace App\Filament\App\Resources\MarketplaceOrders\Pages;

use App\Filament\App\Resources\MarketplaceOrders\MarketplaceOrderResource;
use App\Filament\App\Resources\Pages\ManageTenantRecords;
use App\Filament\App\Widgets\MarketplaceOrderSummaryStats;
use Filament\Actions\Action;
use Filament\Pages\Concerns\ExposesTableToWidgets;
use Filament\Support\Icons\Heroicon;

class ManageMarketplaceOrders extends ManageTenantRecords
{
    use ExposesTableToWidgets;

    protected static string $resource = MarketplaceOrderResource::class;

    /** @return array<class-string> */
    protected function getHeaderWidgets(): array
    {
        return [MarketplaceOrderSummaryStats::class];
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('exportMarketplaceOrders')
                ->label('Export Excel')
                ->icon(Heroicon::OutlinedArrowDownTray)
                ->url(fn (): string => route('marketplace-orders.export', ['filters' => $this->getExportFilters()]), shouldOpenInNewTab: true)
                ->visible(fn (): bool => MarketplaceOrderResource::canViewAny()),
        ];
    }

    /** @return array<string, array<string, mixed>> */
    protected function getExportFilters(): array
    {
        $filters = [];

        if (filled(data_get($this->tableFilters, 'date_range.date_from')) || filled(data_get($this->tableFilters, 'date_range.date_until'))) {
            $filters['date_range'] = [
                'date_from' => data_get($this->tableFilters, 'date_range.date_from'),
                'date_until' => data_get($this->tableFilters, 'date_range.date_until'),
            ];
        }

        if (filled(data_get($this->tableFilters, 'status.value'))) {
            $filters['status'] = ['value' => data_get($this->tableFilters, 'status.value')];
        }

        if (filled(data_get($this->tableFilters, 'payment_method.value'))) {
            $filters['payment_method'] = ['value' => data_get($this->tableFilters, 'payment_method.value')];
        }

        if (filled(data_get($this->tableFilters, 'product.value'))) {
            $filters['product'] = ['value' => data_get($this->tableFilters, 'product.value')];
        }

        return $filters;
    }
}
