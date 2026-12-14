<?php

namespace App\Filament\Platform\Resources\Tenants\Widgets;

use App\Filament\Lts\Resources\Tenants\Widgets\TenantSummaryStats as LtsTenantSummaryStats;
use App\Filament\Platform\Resources\Tenants\Pages\ListTenants;

class TenantSummaryStats extends LtsTenantSummaryStats
{
    protected function getTablePage(): string
    {
        return ListTenants::class;
    }
}
