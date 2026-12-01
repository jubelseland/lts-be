<?php

namespace App\Filament\Lts\Resources\Cms\NewsCategories\Pages;

use App\Filament\Lts\Resources\Cms\NewsCategories\NewsCategoryResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;

class ListNewsCategories extends ListRecords
{
    protected static string $resource = NewsCategoryResource::class;

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make()->visible(fn (): bool => NewsCategoryResource::canCreate()),
        ];
    }
}
