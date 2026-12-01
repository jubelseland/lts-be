<?php

namespace App\Filament\Lts\Resources\CompetitionAgeGroups\Pages;

use App\Filament\Lts\Resources\CompetitionAgeGroups\CompetitionAgeGroupResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;

class ListCompetitionAgeGroups extends ListRecords
{
    protected static string $resource = CompetitionAgeGroupResource::class;

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make(),
        ];
    }
}
