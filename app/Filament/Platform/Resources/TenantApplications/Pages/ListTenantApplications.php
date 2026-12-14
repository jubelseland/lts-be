<?php

namespace App\Filament\Platform\Resources\TenantApplications\Pages;

use App\Filament\Lts\Resources\TenantApplications\Pages\ListTenantApplications as LtsListTenantApplications;
use App\Filament\Platform\Resources\TenantApplications\TenantApplicationResource;

class ListTenantApplications extends LtsListTenantApplications
{
    protected static string $resource = TenantApplicationResource::class;
}
