<?php

namespace App\Filament\Lts\Resources\Cms\NewsCategories\Pages;

use App\Filament\Lts\Resources\Cms\NewsCategories\NewsCategoryResource;
use App\Models\NewsCategory;
use Filament\Actions\DeleteAction;
use Filament\Resources\Pages\EditRecord;

class EditNewsCategory extends EditRecord
{
    protected static string $resource = NewsCategoryResource::class;

    protected function getHeaderActions(): array
    {
        return [
            DeleteAction::make()->label('Hapus')
                ->visible(fn (NewsCategory $record): bool => NewsCategoryResource::canDelete($record))
                ->disabled(fn (NewsCategory $record): bool => NewsCategoryResource::isDeleteBlocked($record))
                ->tooltip(fn (NewsCategory $record): ?string => NewsCategoryResource::deleteBlockerDescription($record) ?? 'Hapus kategori berita.'),
        ];
    }
}
