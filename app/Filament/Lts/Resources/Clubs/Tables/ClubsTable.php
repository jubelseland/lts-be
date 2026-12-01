<?php

namespace App\Filament\Lts\Resources\Clubs\Tables;

use App\Contracts\AdministrativeRegionProvider;
use App\Filament\Lts\Resources\Clubs\ClubResource;
use App\Models\Club;
use App\Models\LtsZone;
use Filament\Actions\EditAction;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;

class ClubsTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('name')->label('Klub')->searchable()->sortable()->wrap(),
                TextColumn::make('short_name')->label('Nama singkat')->placeholder('â€”')->searchable(),
                TextColumn::make('zone.name')->label('Zona LTS')->placeholder('Belum ditetapkan')->sortable(),
                TextColumn::make('regency_code')->label('Kabupaten / Kota')->placeholder('â€”')
                    ->formatStateUsing(fn (?string $state, AdministrativeRegionProvider $regions): string => $state === null
                        ? 'â€”'
                        : ($regions->findRegency($state)['name'] ?? 'Wilayah tidak tersedia')),
                TextColumn::make('is_active')->label('Status')->badge()
                    ->formatStateUsing(fn (bool $state): string => $state ? 'Aktif' : 'Nonaktif')
                    ->color(fn (bool $state): string => $state ? 'success' : 'gray'),
            ])
            ->filters([
                SelectFilter::make('lts_zone_id')->label('Zona LTS')->options(fn (): array => LtsZone::query()->with('region')->orderBy('name')->get()
                    ->mapWithKeys(fn (LtsZone $zone): array => [$zone->getKey() => ($zone->region->name ?? 'Wilayah tidak tersedia') . ' / ' . $zone->name])->all()),
                TernaryFilter::make('is_active')->label('Status')->trueLabel('Aktif')->falseLabel('Nonaktif')->placeholder('Semua'),
            ])
            ->recordActions([
                EditAction::make()->visible(fn (Club $record): bool => ClubResource::canEdit($record)),
            ])
            ->emptyStateHeading('Belum ada klub')
            ->emptyStateDescription('Tambahkan klub secara manual setelah informasi dasarnya diverifikasi.')
            ->defaultSort('name');
    }
}
