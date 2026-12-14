<?php

namespace App\Filament\Lts\Resources\Tenants\Pages;

use App\Filament\Lts\Resources\Tenants\TenantResource;
use Filament\Actions\EditAction;
use Filament\Resources\Pages\ViewRecord;

class ViewTenant extends ViewRecord
{
    protected static string $resource = TenantResource::class;

    /** @return array<EditAction> */
    protected function getHeaderActions(): array
    {
        return [
            EditAction::make()
                ->label('Kelola SSB')
                ->visible(fn (): bool => static::getResource()::canEdit($this->getRecord())),
        ];
    }
}
