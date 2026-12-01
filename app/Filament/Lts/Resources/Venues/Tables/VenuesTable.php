<?php

namespace App\Filament\Lts\Resources\Venues\Tables;

use App\Contracts\AdministrativeRegionProvider;
use App\Filament\Lts\Forms\AdministrativeAddressFields;
use App\Filament\Lts\Resources\Venues\VenueResource;
use App\Models\Venue;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Actions\ViewAction;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;

class VenuesTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('name')
                    ->label('Venue')
                    ->searchable()
                    ->sortable()
                    ->wrap(),
                TextColumn::make('address_line')
                    ->label('Alamat')
                    ->formatStateUsing(fn (?string $state): string => filled($state) ? $state : 'Alamat belum diisi')
                    ->description(fn (Venue $record, AdministrativeRegionProvider $regions): string => AdministrativeAddressFields::preview(
                        $record->only(['province_code', 'regency_code', 'district_code', 'village_code']),
                        $regions,
                    ) ?: 'Wilayah belum ditentukan')
                    ->searchable(),
                TextColumn::make('regency_code')
                    ->label('Kabupaten / Kota')
                    ->placeholder('—')
                    ->formatStateUsing(fn (?string $state, AdministrativeRegionProvider $regions): string => $state === null
                        ? '—'
                        : ($regions->findRegency($state)['name'] ?? 'Wilayah tidak tersedia')),
                TextColumn::make('is_active')->label('Status')->badge()
                    ->formatStateUsing(fn (bool $state): string => $state ? 'Aktif' : 'Nonaktif')
                    ->color(fn (bool $state): string => $state ? 'success' : 'gray'),
            ])
            ->filters([
                TernaryFilter::make('is_active')->label('Status')->trueLabel('Aktif')->falseLabel('Nonaktif')->placeholder('Semua'),
            ])
            ->recordActions([
                ViewAction::make(),
                EditAction::make()->visible(fn (Venue $record): bool => VenueResource::canEdit($record)),
                DeleteAction::make()
                    ->label('Hapus')
                    ->visible(fn (Venue $record): bool => VenueResource::canDelete($record)),
            ])
            ->emptyStateHeading('Belum ada venue')
            ->emptyStateDescription('Tambahkan lokasi pertandingan dengan alamat administrasi yang terverifikasi.')
            ->defaultSort('name');
    }
}
