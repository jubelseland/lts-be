<?php

namespace App\Filament\Lts\Resources\Tenants\Pages;

use App\Filament\Lts\Resources\Tenants\TenantResource;
use App\Filament\Lts\Resources\Tenants\Widgets\TenantSummaryStats;
use Filament\Pages\Concerns\ExposesTableToWidgets;
use Filament\Resources\Pages\ListRecords;

class ListTenants extends ListRecords
{
    use ExposesTableToWidgets;

    protected static string $resource = TenantResource::class;

    /** @return array<class-string> */
    protected function getHeaderWidgets(): array
    {
        return [TenantSummaryStats::class];
    }

    /** @return array<never> */
    protected function getHeaderActions(): array
    {
        return [];
    }
}
