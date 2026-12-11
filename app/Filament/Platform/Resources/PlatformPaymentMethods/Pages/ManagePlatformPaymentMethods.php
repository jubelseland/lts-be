<?php

namespace App\Filament\Platform\Resources\PlatformPaymentMethods\Pages;

use App\Filament\Platform\Resources\PlatformPaymentMethods\PlatformPaymentMethodResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ManageRecords;

class ManagePlatformPaymentMethods extends ManageRecords
{
    protected static string $resource = PlatformPaymentMethodResource::class;

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make()
                ->label('Tambah Metode')
                ->createAnother(false),
        ];
    }
}
