<?php

namespace App\Filament\App\Resources\Galleries\Tables;

use App\Filament\App\Resources\Galleries\GalleryResource;
use App\Models\Gallery;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

class GalleriesTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('title')->label('Judul')->searchable()->sortable(),
                TextColumn::make('slug')->label('Slug')->searchable()->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('items_count')->label('Jumlah foto')->counts('items')->sortable(),
                TextColumn::make('status')->label('Status')->badge(),
                TextColumn::make('published_at')->label('Jadwal terbit')->dateTime()->sortable(),
            ])
            ->defaultSort('updated_at', 'desc')
            ->recordActions([
                EditAction::make(),
                DeleteAction::make()
                    ->label('Hapus')
                    ->visible(fn (Gallery $record): bool => GalleryResource::canDelete($record))
                    ->modalDescription(fn (Gallery $record): string => GalleryResource::deleteConfirmationDescription($record)),
            ]);
    }
}
