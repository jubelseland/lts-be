<?php

namespace App\Filament\Lts\Resources\CompetitionAgeGroups\Tables;

use Filament\Actions\EditAction;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;

class CompetitionAgeGroupsTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('name')->label('Nama')->searchable()->sortable(),
                TextColumn::make('age')->label('Usia')->formatStateUsing(fn (int $state): string => $state . ' tahun')->sortable(),
                TextColumn::make('competition_categories_count')->counts('competitionCategories')->label('Dipakai di kompetisi')->sortable(),
                TextColumn::make('is_active')->label('Status')->badge()
                    ->formatStateUsing(fn (bool $state): string => $state ? 'Aktif' : 'Nonaktif')
                    ->color(fn (bool $state): string => $state ? 'success' : 'gray'),
            ])
            ->filters([
                TernaryFilter::make('is_active')->label('Status aktif'),
            ])
            ->defaultSort('age')
            ->recordActions([
                EditAction::make()
                    ->label('Ubah')
                    ->modalHeading('Ubah Kelompok Usia')
                    ->modalWidth('lg')
                    ->modalSubmitActionLabel('Simpan')
                    ->modalCancelActionLabel('Batal'),
            ])
            ->emptyStateHeading('Belum ada kelompok usia')
            ->emptyStateDescription('Tambahkan kelompok usia agar bisa dipakai pada kategori kompetisi.');
    }
}
