<?php

namespace App\Filament\Platform\Resources\SsbWallets;

use App\Filament\Platform\Resources\PlatformResource;
use App\Filament\Platform\Resources\SsbWallets\Pages\ListSsbWallets;
use App\Filament\Platform\Resources\SsbWallets\Pages\ViewSsbWallet;
use App\Filament\Platform\Resources\SsbWallets\RelationManagers\EntriesRelationManager;
use App\Models\SsbWallet;
use App\Models\Tenant;
use App\Support\RupiahFormatter;
use App\Support\TenantTimezone;
use BackedEnum;
use Filament\Actions\ViewAction;
use Filament\Infolists\Components\TextEntry;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\Summarizers\Sum;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Enums\FiltersLayout;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use UnitEnum;

class SsbWalletResource extends PlatformResource
{
    protected static ?string $slug = 'ssb-wallets';

    protected static ?string $model = SsbWallet::class;

    protected static string | BackedEnum | null $navigationIcon = Heroicon::OutlinedWallet;

    protected static string | UnitEnum | null $navigationGroup = 'Dompet & Pembayaran';

    protected static ?string $navigationLabel = 'Dompet SSB';

    protected static ?string $modelLabel = 'dompet SSB';

    protected static ?string $pluralModelLabel = 'dompet SSB';

    protected static ?int $navigationSort = 4;

    public static function form(Schema $schema): Schema
    {
        return $schema->components([]);
    }

    public static function infolist(Schema $schema): Schema
    {
        return $schema->components([
            TextEntry::make('tenant.name')->label('SSB'),
            TextEntry::make('balance_amount')->label('Saldo')->formatStateUsing(fn (int $state): string => RupiahFormatter::format($state)),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->description('Saldo dompet berasal dari pembayaran tagihan siswa yang sudah diverifikasi, setelah dikurangi biaya yang ditanggung SSB.')
            ->columns([
                TextColumn::make('tenant.name')->label('SSB')->searchable(),
                TextColumn::make('balance_amount')->label('Saldo')
                    ->formatStateUsing(fn (int $state): string => RupiahFormatter::format($state))
                    ->sortable()
                    ->summarize(Sum::make('sum')->label('Total saldo')->formatStateUsing(fn (mixed $state): string => RupiahFormatter::format((int) $state))),
                TextColumn::make('updated_at')->label('Mutasi terakhir')->dateTime('d M Y H:i')->timezone(TenantTimezone::DEFAULT)->sortable(),
            ])
            ->deferFilters(false)
            ->filtersLayout(FiltersLayout::AboveContent)
            ->filtersFormColumns(['default' => 1, 'md' => 2])
            ->filters([
                SelectFilter::make('tenant_id')
                    ->label('SSB')
                    ->placeholder('Semua SSB')
                    ->options(fn (): array => Tenant::query()->orderBy('name')->pluck('name', 'id')->all())
                    ->searchable(),
                SelectFilter::make('balance_state')
                    ->label('Kondisi saldo')
                    ->placeholder('Semua saldo')
                    ->options(['funded' => 'Ada saldo', 'empty' => 'Saldo kosong'])
                    ->query(fn (Builder $query, array $data): Builder => match ($data['value'] ?? null) {
                        'funded' => $query->where('balance_amount', '>', 0),
                        'empty' => $query->where('balance_amount', '<=', 0),
                        default => $query,
                    }),
            ])
            ->recordActions([ViewAction::make()->label('Lihat mutasi')])
            ->defaultSort('balance_amount', 'desc')
            ->emptyStateHeading('Belum ada dompet SSB');
    }

    /** @return Builder<SsbWallet> */
    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()->with('tenant:id,name');
    }

    public static function getRelations(): array
    {
        return [EntriesRelationManager::class];
    }

    public static function canCreate(): bool
    {
        return false;
    }

    public static function canEdit(Model $record): bool
    {
        return false;
    }

    public static function canDelete(Model $record): bool
    {
        return false;
    }

    public static function getPages(): array
    {
        return [
            'index' => ListSsbWallets::route('/'),
            'view' => ViewSsbWallet::route('/{record}'),
        ];
    }
}
