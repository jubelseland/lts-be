<?php

namespace App\Filament\Platform\Resources\Tenants\Pages;

use App\Filament\Platform\Resources\Pages\ManagePlatformRecords;
use App\Filament\Platform\Resources\Tenants\TenantResource;

class ManageTenants extends ManagePlatformRecords
{
    protected static string $resource = TenantResource::class;
}
