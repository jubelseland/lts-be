<?php

namespace App\Filament\Platform\Resources\TenantSubscriptions\Pages;

use App\Filament\Platform\Resources\TenantSubscriptions\TenantSubscriptionResource;
use App\Filament\Platform\Resources\TenantSubscriptions\Widgets\SubscriptionSummaryStats;
use Filament\Resources\Pages\ListRecords;

class ListTenantSubscriptions extends ListRecords
{
    protected static string $resource = TenantSubscriptionResource::class;

    /** @return array<class-string> */
    protected function getHeaderWidgets(): array
    {
        return [SubscriptionSummaryStats::class];
    }
}
