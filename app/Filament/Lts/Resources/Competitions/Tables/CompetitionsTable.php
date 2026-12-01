<?php

namespace App\Filament\Lts\Resources\Competitions\Tables;

use App\Enums\CompetitionStatus;
use App\Enums\CompetitionType;
use App\Filament\Lts\Resources\Competitions\CompetitionResource;
use App\Models\Competition;
use Filament\Actions\EditAction;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;

class CompetitionsTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('name')->label('Kompetisi')->searchable()->sortable()->wrap(),
                TextColumn::make('season_label')->label('Musim')->placeholder('—')->searchable(),
                TextColumn::make('type')->label('Jenis')->badge()->formatStateUsing(fn (CompetitionType $state): string => $state->getLabel())->color('info'),
                TextColumn::make('status')->label('Status')->badge()->formatStateUsing(fn (CompetitionStatus $state): string => $state->getLabel())->color(fn (CompetitionStatus $state): string => $state->getColor()),
                TextColumn::make('region.name')->label('Wilayah LTS')->placeholder('Pusat')->sortable(),
                TextColumn::make('zone.name')->label('Zona LTS')->placeholder('—')->sortable(),
                TextColumn::make('starts_on')->label('Mulai')->date('d M Y')->sortable(),
                TextColumn::make('ends_on')->label('Selesai')->date('d M Y')->sortable(),
            ])
            ->filters([
                SelectFilter::make('type')->label('Jenis')->options(CompetitionType::class),
                SelectFilter::make('status')->label('Status')->options(CompetitionStatus::class),
            ])
            ->recordActions([
                EditAction::make()->visible(fn (Competition $record): bool => CompetitionResource::canEdit($record)),
            ])
            ->emptyStateHeading('Belum ada kompetisi')
            ->emptyStateDescription('Buat kompetisi untuk menentukan jenis, periode, cakupan, dan kategori.')
            ->defaultSort('starts_on');
    }
}
