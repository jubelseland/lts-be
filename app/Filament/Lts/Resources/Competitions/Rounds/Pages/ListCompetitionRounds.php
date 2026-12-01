<?php

namespace App\Filament\Lts\Resources\Competitions\Rounds\Pages;

use App\Filament\Lts\Resources\Competitions\Rounds\CompetitionRoundResource;
use Filament\Resources\Pages\ListRecords;

class ListCompetitionRounds extends ListRecords
{
    protected static string $resource = CompetitionRoundResource::class;

    protected function getHeaderActions(): array
    {
        return [];
    }
}
