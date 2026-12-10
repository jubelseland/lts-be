<?php

namespace App\Filament\Lts\Resources\CompetitionAgeGroups\Pages;

use App\Filament\Lts\Resources\CompetitionAgeGroups\CompetitionAgeGroupResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ManageRecords;

class ListCompetitionAgeGroups extends ManageRecords
{
    protected static string $resource = CompetitionAgeGroupResource::class;

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make()
                ->label('Tambah Kelompok Usia')
                ->modalHeading('Tambah Kelompok Usia')
                ->modalWidth('lg')
                ->modalSubmitActionLabel('Simpan')
                ->modalCancelActionLabel('Batal'),
        ];
    }
}
