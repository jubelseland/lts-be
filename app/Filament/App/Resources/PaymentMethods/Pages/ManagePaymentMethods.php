<?php

namespace App\Filament\App\Resources\PaymentMethods\Pages;

use App\Filament\App\Resources\Pages\ManageTenantRecords;
use App\Filament\App\Resources\PaymentMethods\PaymentMethodResource;

class ManagePaymentMethods extends ManageTenantRecords
{
    protected static string $resource = PaymentMethodResource::class;
}
