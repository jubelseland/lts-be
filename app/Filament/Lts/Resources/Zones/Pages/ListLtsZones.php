<?php

namespace App\Filament\Lts\Resources\Zones\Pages;

use App\Filament\Lts\Resources\Zones\LtsZoneResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;

class ListLtsZones extends ListRecords
{
    protected static string $resource = LtsZoneResource::class;

    protected function getHeaderActions(): array
    {
        return [CreateAction::make()->visible(fn (): bool => LtsZoneResource::canCreate())];
    }
}
