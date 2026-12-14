<?php

namespace App\Filament\Platform\Resources\Tenants\Pages;

use App\Filament\Lts\Resources\Tenants\Pages\EditTenant as LtsEditTenant;
use App\Filament\Platform\Resources\Tenants\TenantResource;

class EditTenant extends LtsEditTenant
{
    protected static string $resource = TenantResource::class;
}
