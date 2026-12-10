<?php

namespace App\Filament\Lts\Resources\Players\Transfers\PlayerTransfers\Tables;

use App\Enums\PlayerTransferStatus;
use Filament\Actions\ViewAction;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;

class PlayerTransfersTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('player.name')->label('Pemain')->searchable()->sortable()->wrap(),
                TextColumn::make('fromMembership.club.name')->label('Klub asal')->searchable()->wrap(),
                TextColumn::make('toClub.name')->label('Klub tujuan')->searchable()->wrap(),
                TextColumn::make('effective_date')->label('Tanggal efektif')->date('d M Y')->sortable(),
                TextColumn::make('status')->label('Status')->badge()->sortable(),
                TextColumn::make('created_at')->label('Diminta')->dateTime('d M Y H:i')->sortable(),
                TextColumn::make('reviewed_at')->label('Ditinjau')->dateTime('d M Y H:i')->placeholder('—')->sortable(),
            ])
            ->filters([
                SelectFilter::make('status')->label('Status')->options(PlayerTransferStatus::class),
                SelectFilter::make('fromMembership.club')->label('Klub asal')
                    ->relationship('fromMembership.club', 'name')->searchable(),
                SelectFilter::make('toClub')->label('Klub tujuan')
                    ->relationship('toClub', 'name')->searchable(),
            ])
            ->recordActions([
                ViewAction::make()->label('Lihat'),
            ])
            ->defaultSort('created_at', 'desc')
            ->paginated([10, 25, 50])
            ->defaultPaginationPageOption(25);
    }
}
