<?php

namespace App\Filament\Lts\Resources\Competitions\Qris\Pages;

use App\Filament\Lts\Resources\Competitions\Qris\CompetitionQrisResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ManageRecords;
use Filament\Support\Enums\Width;

class ManageCompetitionQris extends ManageRecords
{
    protected static string $resource = CompetitionQrisResource::class;

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make()
                ->label('Tambah QRIS Statis')
                ->modalHeading('Tambah QRIS Statis')
                ->modalWidth(Width::TwoExtraLarge)
                ->modalSubmitActionLabel('Simpan QRIS')
                ->createAnother(false)
                ->visible(fn (): bool => CompetitionQrisResource::canCreate()),
        ];
    }
}
