<?php

namespace App\Filament\App\Resources\Squads\Pages;

use App\Filament\App\Resources\Squads\SquadResource;
use App\Models\Squad;
use Filament\Actions\EditAction;
use Filament\Resources\Pages\ViewRecord;

class ViewSquad extends ViewRecord
{
    protected static string $resource = SquadResource::class;

    protected function getHeaderActions(): array
    {
        return [
            EditAction::make()
                ->label('Ubah Data Tim')
                ->modalHeading('Ubah Data Tim')
                ->successNotificationTitle('Data Tim berhasil diperbarui')
                ->visible(fn (Squad $record): bool => SquadResource::canEdit($record)),
        ];
    }
}
