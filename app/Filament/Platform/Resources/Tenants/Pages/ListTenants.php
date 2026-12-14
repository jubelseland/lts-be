<?php

namespace App\Filament\Platform\Resources\Tenants\Pages;

use App\Filament\Lts\Resources\Tenants\Pages\ListTenants as LtsListTenants;
use App\Filament\Platform\Resources\Tenants\TenantResource;
use App\Filament\Platform\Resources\Tenants\Widgets\TenantSummaryStats;

class ListTenants extends LtsListTenants
{
    protected static string $resource = TenantResource::class;

    /** @return array<class-string> */
    protected function getHeaderWidgets(): array
    {
        return [TenantSummaryStats::class];
    }
}
