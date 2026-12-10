<?php

namespace App\Filament\Platform\Pages;

use App\Models\BtnCredentialOwnershipConfirmation;
use BackedEnum;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Concerns\InteractsWithTable;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Table;
use UnitEnum;

class BtnMerchantConfirmations extends Page implements HasTable
{
    use InteractsWithTable;

    protected static string | BackedEnum | null $navigationIcon = Heroicon::OutlinedShieldCheck;

    protected static string | UnitEnum | null $navigationGroup = 'Operasional Platform';

    protected static ?string $navigationLabel = 'Konfirmasi merchant BTN';

    protected static ?string $title = 'Riwayat Konfirmasi Merchant BTN';

    protected static ?int $navigationSort = 2;

    protected string $view = 'filament.platform.pages.btn-merchant-confirmations';

    public static function canAccess(): bool
    {
        return DeploymentModeSettings::canAccess();
    }

    public function table(Table $table): Table
    {
        return $table
            ->query(BtnCredentialOwnershipConfirmation::query()->with('confirmedBy'))
            ->columns([
                TextColumn::make('deployment_mode')
                    ->label('Mode')
                    ->formatStateUsing(fn ($state): string => $state?->label() ?? 'Mode belum dipilih')
                    ->badge()
                    ->color('primary'),
                TextColumn::make('confirmed_at')
                    ->label('Waktu konfirmasi')
                    ->dateTime('Y-m-d H:i:s')
                    ->sortable(),
                TextColumn::make('confirmedBy.name')
                    ->label('Dikonfirmasi oleh')
                    ->placeholder('Akun Platform tidak tersedia')
                    ->searchable(),
            ])
            ->defaultSort('confirmed_at', 'desc')
            ->paginated([10, 25, 50])
            ->defaultPaginationPageOption(10)
            ->emptyStateHeading('Belum ada konfirmasi merchant BTN')
            ->emptyStateDescription('Konfirmasi yang tercatat akan muncul di sini.');
    }
}
