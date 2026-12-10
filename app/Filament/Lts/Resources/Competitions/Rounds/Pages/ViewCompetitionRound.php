<?php

namespace App\Filament\Lts\Resources\Competitions\Rounds\Pages;

use App\Filament\Lts\Resources\Competitions\Rounds\CompetitionRoundResource;
use App\Models\CompetitionRound;
use Filament\Actions\EditAction;
use Filament\Resources\Pages\ViewRecord;

class ViewCompetitionRound extends ViewRecord
{
    protected static string $resource = CompetitionRoundResource::class;

    protected function getHeaderActions(): array
    {
        return [
            EditAction::make()->visible(fn (CompetitionRound $record): bool => CompetitionRoundResource::canEdit($record)),
        ];
    }
}
