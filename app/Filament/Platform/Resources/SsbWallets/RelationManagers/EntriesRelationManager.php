<?php

namespace App\Filament\Platform\Resources\SsbWallets\RelationManagers;

use App\Models\SsbWalletEntry;
use App\Support\RupiahFormatter;
use App\Support\TenantTimezone;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

class EntriesRelationManager extends RelationManager
{
    protected static string $relationship = 'entries';

    protected static ?string $title = 'Mutasi dompet';

    public function isReadOnly(): bool
    {
        return true;
    }

    public function table(Table $table): Table
    {
        return $table
            ->recordTitleAttribute('description')
            ->columns([
                TextColumn::make('created_at')->label('Waktu')->dateTime('d M Y H:i')->timezone(TenantTimezone::DEFAULT)->sortable(),
                TextColumn::make('description')->label('Keterangan')->wrap(),
                TextColumn::make('direction')->label('Jenis')->badge()
                    ->formatStateUsing(fn (string $state): string => $state === SsbWalletEntry::DIRECTION_CREDIT ? 'Masuk' : 'Keluar')
                    ->color(fn (string $state): string => $state === SsbWalletEntry::DIRECTION_CREDIT ? 'success' : 'danger'),
                TextColumn::make('amount')->label('Nominal')->formatStateUsing(fn (int $state): string => RupiahFormatter::format($state)),
                TextColumn::make('balance_after')->label('Saldo setelahnya')->formatStateUsing(fn (int $state): string => RupiahFormatter::format($state)),
            ])
            ->defaultSort('created_at', 'desc');
    }
}
