<?php

namespace App\Filament\Lts\Resources\Cms\NewsCategories\Pages;

use App\Filament\Lts\Resources\Cms\NewsCategories\NewsCategoryResource;
use Filament\Resources\Pages\CreateRecord;

class CreateNewsCategory extends CreateRecord
{
    protected static string $resource = NewsCategoryResource::class;
}
