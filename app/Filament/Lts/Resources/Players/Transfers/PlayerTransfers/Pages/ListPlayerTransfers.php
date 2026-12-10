<?php

namespace App\Filament\Lts\Resources\Players\Transfers\PlayerTransfers\Pages;

use App\Filament\Lts\Resources\Players\Transfers\PlayerTransfers\PlayerTransferResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;

class ListPlayerTransfers extends ListRecords
{
    protected static string $resource = PlayerTransferResource::class;

    protected function getHeaderActions(): array
    {
        return [CreateAction::make()->label('Ajukan Transfer')];
    }
}
