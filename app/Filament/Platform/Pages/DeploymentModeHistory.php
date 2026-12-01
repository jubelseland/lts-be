<?php

namespace App\Filament\Platform\Pages;

use App\Enums\DeploymentMode;
use App\Models\DeploymentModeChange;
use BackedEnum;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Concerns\InteractsWithTable;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Table;
use UnitEnum;

class DeploymentModeHistory extends Page implements HasTable
{
    use InteractsWithTable;

    protected static string | BackedEnum | null $navigationIcon = Heroicon::OutlinedClock;

    protected static string | UnitEnum | null $navigationGroup = 'Operasional Platform';

    protected static ?string $navigationLabel = 'Riwayat perubahan mode';

    protected static ?string $title = 'Riwayat Perubahan Mode Operasional';

    protected static ?int $navigationSort = 4;

    protected string $view = 'filament.platform.pages.deployment-mode-history';

    public static function canAccess(): bool
    {
        return DeploymentModeSettings::canAccess();
    }

    public function table(Table $table): Table
    {
        return $table
            ->query(DeploymentModeChange::query()->with('actor'))
            ->columns([
                TextColumn::make('previous_mode')
                    ->label('Mode sebelumnya')
                    ->formatStateUsing(fn (?DeploymentMode $state): string => $state?->label() ?? 'Belum dipilih'),
                TextColumn::make('new_mode')
                    ->label('Mode baru')
                    ->formatStateUsing(fn (DeploymentMode $state): string => $state->label())
                    ->badge()
                    ->color('primary'),
                TextColumn::make('resulting_version')
                    ->label('Versi')
                    ->numeric()
                    ->sortable(),
                TextColumn::make('created_at')
                    ->label('Waktu')
                    ->dateTime('Y-m-d H:i:s')
                    ->sortable(),
                TextColumn::make('credential_owner_key')
                    ->label('Merchant tujuan')
                    ->placeholder('Belum ditentukan'),
                TextColumn::make('actor.name')
                    ->label('Diubah oleh')
                    ->placeholder('Akun Platform tidak tersedia')
                    ->searchable(),
            ])
            ->defaultSort('created_at', 'desc')
            ->paginated([10, 25, 50])
            ->defaultPaginationPageOption(10)
            ->emptyStateHeading('Belum ada perubahan mode')
            ->emptyStateDescription('Perubahan mode operasional akan dicatat dan ditampilkan di sini.');
    }
}
