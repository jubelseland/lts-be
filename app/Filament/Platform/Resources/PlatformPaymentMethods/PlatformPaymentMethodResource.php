<?php

namespace App\Filament\Platform\Resources\PlatformPaymentMethods;

use App\Filament\Platform\Resources\PlatformPaymentMethods\Pages\ManagePlatformPaymentMethods;
use App\Filament\Platform\Resources\PlatformResource;
use App\Models\PlatformPaymentMethod;
use BackedEnum;
use Filament\Actions\BulkAction;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;
use UnitEnum;

class PlatformPaymentMethodResource extends PlatformResource
{
    protected static ?string $slug = 'payment-methods';

    protected static ?string $model = PlatformPaymentMethod::class;

    protected static string | BackedEnum | null $navigationIcon = Heroicon::OutlinedCreditCard;

    protected static string | UnitEnum | null $navigationGroup = 'Pengaturan Pembayaran';

    protected static ?string $navigationLabel = 'Metode Pembayaran';

    protected static ?string $modelLabel = 'Metode Pembayaran';

    protected static ?string $pluralModelLabel = 'Metode Pembayaran';

    protected static ?int $navigationSort = 1;

    public static function canDelete(Model $record): bool
    {
        return parent::canDelete($record)
            && $record instanceof PlatformPaymentMethod
            && $record->deletionRestriction() === null;
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            TextInput::make('code')
                ->label('Kode metode')
                ->required()
                ->alphaDash()
                ->maxLength(50)
                ->unique(ignoreRecord: true)
                ->disabledOn('edit')
                ->helperText('Kode tidak dapat diubah setelah disimpan.')
                ->validationMessages(['unique' => 'Kode metode pembayaran sudah digunakan.']),
            TextInput::make('name')
                ->label('Nama metode')
                ->required()
                ->maxLength(100),
            TextInput::make('sort_order')
                ->label('Urutan')
                ->numeric()
                ->integer()
                ->minValue(0)
                ->maxValue(65535)
                ->default(0)
                ->required(),
            Toggle::make('is_active')
                ->label('Status aktif')
                ->default(true),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->description('Berlaku untuk semua SSB. Perubahan di sini langsung diterapkan ke setiap SSB, termasuk SSB baru.')
            ->columns([
                TextColumn::make('code')->label('Kode')->searchable(),
                TextColumn::make('name')->label('Nama metode')->searchable(),
                TextColumn::make('sort_order')->label('Urutan'),
                TextColumn::make('is_active')
                    ->label('Status')
                    ->formatStateUsing(fn (bool $state): string => $state ? 'Aktif' : 'Nonaktif')
                    ->badge()
                    ->color(fn (bool $state): string => $state ? 'success' : 'gray'),
            ])
            ->modifyQueryUsing(fn (Builder $query): Builder => $query->orderBy('sort_order')->orderBy('name')->orderBy('id'))
            ->recordActions([
                EditAction::make(),
                DeleteAction::make()
                    ->visible(fn (PlatformPaymentMethod $record): bool => static::canDelete($record))
                    ->modalDescription('Metode ini akan dihapus dari semua SSB.'),
            ])
            ->toolbarActions([
                BulkActionGroup::make([
                    static::statusBulkAction('activatePaymentMethods', true),
                    static::statusBulkAction('deactivatePaymentMethods', false),
                    BulkAction::make('deletePaymentMethods')
                        ->label('Hapus')
                        ->color('danger')
                        ->icon(Heroicon::OutlinedTrash)
                        ->requiresConfirmation()
                        ->modalHeading('Hapus metode pembayaran terpilih')
                        ->modalDescription('Metode akan dihapus dari semua SSB. QRIS, Virtual Account, dan metode yang sudah dipakai transaksi dilewati.')
                        ->action(function (Collection $records): void {
                            $total = $records->count();
                            $deletable = $records->filter(fn (PlatformPaymentMethod $record): bool => static::canDelete($record));
                            $deletable->each(fn (PlatformPaymentMethod $record): ?bool => $record->delete());
                            $skipped = $total - $deletable->count();

                            Notification::make()
                                ->title("Menghapus {$deletable->count()} dari {$total} metode pembayaran")
                                ->body($skipped > 0 ? "{$skipped} metode pembayaran tidak dapat dihapus." : null)
                                ->status($deletable->isEmpty() ? 'warning' : 'success')
                                ->send();
                        })
                        ->deselectRecordsAfterCompletion(),
                ]),
            ]);
    }

    private static function statusBulkAction(string $name, bool $isActive): BulkAction
    {
        return BulkAction::make($name)
            ->label($isActive ? 'Aktifkan' : 'Nonaktifkan')
            ->color($isActive ? 'success' : 'warning')
            ->icon($isActive ? Heroicon::OutlinedCheckCircle : Heroicon::OutlinedNoSymbol)
            ->requiresConfirmation()
            ->modalHeading($isActive ? 'Aktifkan metode pembayaran terpilih' : 'Nonaktifkan metode pembayaran terpilih')
            ->modalDescription($isActive
                ? 'Metode akan aktif di semua SSB.'
                : 'Metode akan nonaktif di semua SSB. Menonaktifkan QRIS menghentikan pembayaran QRIS semua siswa.')
            ->action(function (Collection $records) use ($isActive): void {
                abort_unless(static::canViewAny(), 403);

                $records->each(fn (PlatformPaymentMethod $record): bool => $record->update(['is_active' => $isActive]));

                Notification::make()
                    ->success()
                    ->title("{$records->count()} metode pembayaran " . ($isActive ? 'diaktifkan' : 'dinonaktifkan'))
                    ->send();
            })
            ->deselectRecordsAfterCompletion();
    }

    public static function getPages(): array
    {
        return ['index' => ManagePlatformPaymentMethods::route('/')];
    }
}
