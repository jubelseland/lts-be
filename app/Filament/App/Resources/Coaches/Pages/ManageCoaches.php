<?php

namespace App\Filament\App\Resources\Coaches\Pages;

use App\Filament\App\Resources\Coaches\CoachResource;
use App\Filament\App\Resources\Pages\ManageTenantRecords;

class ManageCoaches extends ManageTenantRecords
{
    protected static string $resource = CoachResource::class;

    protected function getHeaderActions(): array
    {
        return [];
    }
}
