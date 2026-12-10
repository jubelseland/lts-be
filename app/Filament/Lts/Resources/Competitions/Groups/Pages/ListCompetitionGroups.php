<?php

namespace App\Filament\Lts\Resources\Competitions\Groups\Pages;

use App\Filament\Lts\Resources\Competitions\Groups\CompetitionGroupResource;
use Filament\Resources\Pages\ListRecords;

class ListCompetitionGroups extends ListRecords
{
    protected static string $resource = CompetitionGroupResource::class;

    protected function getHeaderActions(): array
    {
        return [];
    }
}
