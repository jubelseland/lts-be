<?php

namespace App\Filament\Lts\Resources\Matches\CompetitionMatches\Pages;

use App\Filament\Lts\Resources\Matches\CompetitionMatches\CompetitionMatchResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;

class ListCompetitionMatches extends ListRecords
{
    protected static string $resource = CompetitionMatchResource::class;

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make(),
        ];
    }
}
