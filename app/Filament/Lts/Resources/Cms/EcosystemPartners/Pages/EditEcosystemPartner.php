<?php

namespace App\Filament\Lts\Resources\Cms\EcosystemPartners\Pages;

use App\Filament\Lts\Resources\Cms\EcosystemPartners\EcosystemPartnerResource;
use App\Models\EcosystemPartner;
use Filament\Actions\DeleteAction;
use Filament\Resources\Pages\EditRecord;

class EditEcosystemPartner extends EditRecord
{
    protected static string $resource = EcosystemPartnerResource::class;

    protected function getHeaderActions(): array
    {
        return [DeleteAction::make()->label('Hapus')->visible(fn (EcosystemPartner $record): bool => EcosystemPartnerResource::canDelete($record))];
    }
}
