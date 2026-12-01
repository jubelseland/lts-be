<?php

namespace App\Filament\Platform\Pages;

use App\Models\BtnProviderStateChange;
use BackedEnum;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Concerns\InteractsWithTable;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Table;
use Illuminate\Support\Facades\Schema;
use UnitEnum;

class BtnProviderHistory extends Page implements HasTable
{
    use InteractsWithTable;

    protected static string | BackedEnum | null $navigationIcon = Heroicon::OutlinedBolt;

    protected static string | UnitEnum | null $navigationGroup = 'Operasional Platform';

    protected static ?string $navigationLabel = 'Riwayat Provider BTN';

    protected static ?string $title = 'Riwayat Provider BTN';

    protected static ?int $navigationSort = 3;

    protected string $view = 'filament.platform.pages.btn-provider-history';

    public static function canAccess(): bool
    {
        return DeploymentModeSettings::canAccess();
    }

    public function table(Table $table): Table
    {
        $table = $table
            ->columns([
                TextColumn::make('new_state')
                    ->label('Perubahan')
                    ->formatStateUsing(fn (bool $state): string => $state ? 'Diaktifkan' : 'Dinonaktifkan')
                    ->badge()
                    ->color(fn (bool $state): string => $state ? 'success' : 'gray'),
                TextColumn::make('created_at')
                    ->label('Waktu')
                    ->dateTime('Y-m-d H:i:s')
                    ->sortable(),
                TextColumn::make('deployment_mode')
                    ->label('Mode')
                    ->formatStateUsing(fn ($state): string => $state?->label() ?? 'Mode belum dipilih')
                    ->badge(),
                TextColumn::make('actor.name')
                    ->label('Oleh')
                    ->placeholder('Akun Platform tidak tersedia')
                    ->searchable(),
            ])
            ->defaultSort('created_at', 'desc')
            ->paginated([10, 25, 50])
            ->defaultPaginationPageOption(10);

        if (! Schema::hasTable('btn_provider_state_changes')) {
            return $table
                ->records(fn (): array => [])
                ->emptyStateHeading('Audit Provider BTN belum tersedia')
                ->emptyStateDescription('Tabel riwayat belum dibuat oleh migrasi aplikasi.');
        }

        return $table
            ->query(BtnProviderStateChange::query()->with('actor'))
            ->emptyStateHeading('Belum ada perubahan status Provider BTN')
            ->emptyStateDescription('Riwayat aktivasi dan penonaktifan akan muncul di sini.');
    }
}
