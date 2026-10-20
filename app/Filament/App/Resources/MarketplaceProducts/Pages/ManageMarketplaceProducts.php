<?php

namespace App\Filament\App\Resources\MarketplaceProducts\Pages;

use App\Filament\App\Resources\MarketplaceProducts\MarketplaceProductResource;
use App\Filament\App\Resources\Pages\ManageTenantRecords;
use Filament\Actions\Action;
use Filament\Support\Icons\Heroicon;

class ManageMarketplaceProducts extends ManageTenantRecords
{
    protected static string $resource = MarketplaceProductResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Action::make('exportMarketplaceProducts')
                ->label('Export Excel')
                ->icon(Heroicon::OutlinedArrowDownTray)
                ->url(fn (): string => route('marketplace-products.export', ['filters' => $this->getExportFilters()]), shouldOpenInNewTab: true)
                ->visible(fn (): bool => MarketplaceProductResource::canViewAny()),
            Action::make('createProduct')
                ->label('Tambah Produk')
                ->icon(Heroicon::OutlinedPlus)
                ->url(MarketplaceProductResource::getUrl('create'))
                ->visible(fn (): bool => MarketplaceProductResource::canCreate()),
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

        if (filled(data_get($this->tableFilters, 'category.value'))) {
            $filters['category'] = ['value' => data_get($this->tableFilters, 'category.value')];
        }

        if (filled(data_get($this->tableFilters, 'status.value'))) {
            $filters['status'] = ['value' => data_get($this->tableFilters, 'status.value')];
        }

        if (filled(data_get($this->tableFilters, 'stock_availability.value'))) {
            $filters['stock_availability'] = ['value' => data_get($this->tableFilters, 'stock_availability.value')];
        }

        return $filters;
    }
}
