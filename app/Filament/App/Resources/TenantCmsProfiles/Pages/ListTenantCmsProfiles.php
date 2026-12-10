<?php

namespace App\Filament\App\Resources\TenantCmsProfiles\Pages;

use App\Filament\App\Resources\TenantCmsProfiles\TenantCmsProfileResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;

class ListTenantCmsProfiles extends ListRecords
{
    protected static string $resource = TenantCmsProfileResource::class;

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make()->visible(fn (): bool => TenantCmsProfileResource::canCreate()),
        ];
    }
}
