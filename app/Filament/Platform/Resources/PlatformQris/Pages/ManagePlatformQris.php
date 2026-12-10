<?php

namespace App\Filament\Platform\Resources\PlatformQris\Pages;

use App\Filament\Platform\Resources\PlatformQris\PlatformQrisResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ManageRecords;
use Filament\Support\Enums\Width;

class ManagePlatformQris extends ManageRecords
{
    protected static string $resource = PlatformQrisResource::class;

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make()
                ->label('Tambah QRIS')
                ->modalHeading('Tambah QRIS platform')
                ->modalWidth(Width::TwoExtraLarge)
                ->modalSubmitActionLabel('Simpan QRIS')
                ->createAnother(false)
                ->visible(fn (): bool => PlatformQrisResource::canCreate()),
        ];
    }
}
