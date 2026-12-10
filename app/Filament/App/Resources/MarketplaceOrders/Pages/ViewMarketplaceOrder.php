<?php

namespace App\Filament\App\Resources\MarketplaceOrders\Pages;

use App\Filament\App\Resources\MarketplaceOrders\MarketplaceOrderResource;
use Filament\Resources\Pages\ViewRecord;

class ViewMarketplaceOrder extends ViewRecord
{
    protected static string $resource = MarketplaceOrderResource::class;

    protected function getHeaderActions(): array
    {
        return [
            MarketplaceOrderResource::completeAction(),
        ];
    }
}
