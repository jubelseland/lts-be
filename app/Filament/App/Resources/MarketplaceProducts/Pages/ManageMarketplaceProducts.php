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
            Action::make('createProduct')
                ->label('Tambah Produk')
                ->icon(Heroicon::OutlinedPlus)
                ->url(MarketplaceProductResource::getUrl('create'))
                ->visible(fn (): bool => MarketplaceProductResource::canCreate()),
        ];
    }
}
