<?php

namespace App\Filament\Lts\Resources\Cms\Sponsors\Pages;

use App\Filament\Lts\Resources\Cms\Sponsors\SponsorResource;
use App\Models\Sponsor;
use Filament\Actions\DeleteAction;
use Filament\Resources\Pages\EditRecord;

class EditSponsor extends EditRecord
{
    protected static string $resource = SponsorResource::class;

    protected function getHeaderActions(): array
    {
        return [DeleteAction::make()->label('Hapus')->visible(fn (Sponsor $record): bool => SponsorResource::canDelete($record))];
    }
}
