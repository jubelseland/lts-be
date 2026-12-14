<?php

namespace App\Filament\Platform\Resources\Tenants\Pages;

use App\Filament\Lts\Resources\Tenants\Pages\ViewTenant as LtsViewTenant;
use App\Filament\Platform\Resources\Tenants\TenantResource;

class ViewTenant extends LtsViewTenant
{
    protected static string $resource = TenantResource::class;
}
