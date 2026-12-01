<?php

namespace App\Filament\Lts\Resources\Competitions\Groups\Tables;

use App\Filament\Lts\Resources\Competitions\Groups\CompetitionGroupResource;
use Filament\Actions\EditAction;
use Filament\Actions\ViewAction;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

class CompetitionGroupsTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('category.competition.name')->label('Kompetisi')->searchable()->sortable(),
                TextColumn::make('category.name')->label('Kelompok usia')->searchable()->sortable(),
                TextColumn::make('name')->label('Grup')->searchable()->sortable(),
                TextColumn::make('group_entries_count')->label('Peserta')->sortable(),
            ])
            ->filters([])
            ->recordActions([
                ViewAction::make(),
                EditAction::make()->visible(fn ($record): bool => CompetitionGroupResource::canEdit($record)),
            ])
            ->emptyStateHeading('Belum ada grup')
            ->emptyStateDescription('Buat grup dari baris kelompok usia pada halaman edit kompetisi.');
    }
}
