<?php

namespace App\Filament\Lts\Resources\Competitions\Rounds\Tables;

use App\Filament\Lts\Resources\Competitions\Rounds\CompetitionRoundResource;
use Filament\Actions\EditAction;
use Filament\Actions\ViewAction;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

class CompetitionRoundsTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('category.competition.name')->label('Kompetisi')->searchable()->sortable(),
                TextColumn::make('category.name')->label('Kelompok usia')->searchable()->sortable(),
                TextColumn::make('name')->label('Babak')->searchable()->sortable(),
                TextColumn::make('kind')->label('Jenis')->badge(),
                TextColumn::make('sort_order')->label('Urutan')->sortable(),
            ])
            ->filters([])
            ->recordActions([
                ViewAction::make(),
                EditAction::make()->visible(fn ($record): bool => CompetitionRoundResource::canEdit($record)),
            ])
            ->emptyStateHeading('Belum ada babak')
            ->emptyStateDescription('Buat babak dari baris kelompok usia pada halaman edit kompetisi.');
    }
}
