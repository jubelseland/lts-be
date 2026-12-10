<?php

namespace App\Filament\Lts\Resources\Competitions\Groups\Pages;

use App\Filament\Lts\Resources\Competitions\Groups\CompetitionGroupResource;
use App\Models\CompetitionGroup;
use Filament\Actions\EditAction;
use Filament\Resources\Pages\ViewRecord;

class ViewCompetitionGroup extends ViewRecord
{
    protected static string $resource = CompetitionGroupResource::class;

    protected function getHeaderActions(): array
    {
        return [
            EditAction::make()->visible(fn (CompetitionGroup $record): bool => CompetitionGroupResource::canEdit($record)),
        ];
    }
}
