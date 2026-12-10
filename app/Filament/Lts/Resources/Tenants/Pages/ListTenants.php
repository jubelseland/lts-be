<?php

namespace App\Filament\Lts\Resources\Tenants\Pages;

use App\Filament\Lts\Resources\Tenants\TenantResource;
use App\Filament\Lts\Resources\Tenants\Widgets\TenantSummaryStats;
use Filament\Actions\CreateAction;
use Filament\Pages\Concerns\ExposesTableToWidgets;
use Filament\Resources\Pages\ListRecords;
use Filament\Support\Icons\Heroicon;

class ListTenants extends ListRecords
{
    use ExposesTableToWidgets;

    protected static string $resource = TenantResource::class;

    /** @return array<class-string> */
    protected function getHeaderWidgets(): array
    {
        return [TenantSummaryStats::class];
    }

    /** @return array<int, CreateAction> */
    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make()
                ->label('Tambah SSB')
                ->icon(Heroicon::OutlinedPlus),
        ];
    }
}
