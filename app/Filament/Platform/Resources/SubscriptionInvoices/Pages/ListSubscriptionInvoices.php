<?php

namespace App\Filament\Platform\Resources\SubscriptionInvoices\Pages;

use App\Filament\Platform\Resources\SubscriptionInvoices\SubscriptionInvoiceResource;
use Filament\Resources\Pages\ListRecords;

class ListSubscriptionInvoices extends ListRecords
{
    protected static string $resource = SubscriptionInvoiceResource::class;
}
