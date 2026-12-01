<?php

namespace App\Filament\Lts\Resources\Cms\Banners\Pages;

use App\Filament\Lts\Resources\Cms\Banners\BannerResource;
use App\Models\Banner;
use Filament\Actions\DeleteAction;
use Filament\Resources\Pages\EditRecord;

class EditBanner extends EditRecord
{
    protected static string $resource = BannerResource::class;

    protected function getHeaderActions(): array
    {
        return [DeleteAction::make()->label('Hapus')->visible(fn (Banner $record): bool => BannerResource::canDelete($record))];
    }
}
