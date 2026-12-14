<?php

namespace App\Filament\Platform\Resources\Tenants\Pages;

use App\Filament\Lts\Resources\Tenants\Pages\CreateTenant as LtsCreateTenant;
use App\Filament\Platform\Resources\Tenants\TenantResource;

class CreateTenant extends LtsCreateTenant
{
    protected static string $resource = TenantResource::class;
}
