<?php

namespace App\Filament\Lts\Resources\Finance\Expenses\CompetitionExpenses\Pages;

use App\Filament\Lts\Resources\Finance\Expenses\CompetitionExpenses\CompetitionExpenseResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;

class ListCompetitionExpenses extends ListRecords
{
    protected static string $resource = CompetitionExpenseResource::class;

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make(),
        ];
    }
}
