<?php

namespace App\Filament\App\Resources\Galleries\Tables;

use App\Enums\CmsPublicationStatus;
use App\Filament\App\Resources\Galleries\GalleryResource;
use App\Models\Gallery;
use App\Support\TenantTimezone;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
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
                TextColumn::make('status')
                    ->label('Status')
                    ->badge()
                    ->formatStateUsing(fn (CmsPublicationStatus $state, Gallery $record): string => self::isScheduled($record) ? 'Terjadwal' : $state->getLabel())
                    ->color(fn (CmsPublicationStatus $state, Gallery $record): string => self::isScheduled($record) ? 'warning' : $state->getColor()),
                TextColumn::make('published_at')
                    ->label('Jadwal terbit')
                    ->dateTime()
                    ->timezone(fn (): string => TenantTimezone::forUser(auth()->user()))
                    ->placeholder('-')
                    ->sortable(),
            ])
            ->defaultSort('updated_at', 'desc')
            ->filters([
                SelectFilter::make('status')->label('Status')->options(CmsPublicationStatus::class),
            ])
            ->emptyStateHeading('Belum ada galeri')
            ->emptyStateDescription('Buat galeri untuk menampilkan foto kegiatan di halaman publik SSB.')
            ->recordActions([
                EditAction::make(),
                DeleteAction::make()
                    ->label('Hapus')
                    ->visible(fn (Gallery $record): bool => GalleryResource::canDelete($record))
                    ->modalDescription(fn (Gallery $record): string => GalleryResource::deleteConfirmationDescription($record)),
            ]);
    }

    private static function isScheduled(Gallery $gallery): bool
    {
        return $gallery->status === CmsPublicationStatus::Published && (bool) $gallery->published_at?->isFuture();
    }
}
