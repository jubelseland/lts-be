<?php

namespace App\Filament\Lts\Resources\Users\Pages;

use App\Filament\Lts\Resources\Users\LtsUserResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;

class ListLtsUsers extends ListRecords
{
    protected static string $resource = LtsUserResource::class;

    protected function getHeaderActions(): array
    {
        return [CreateAction::make()->visible(fn (): bool => LtsUserResource::canCreate())];
    }
}
