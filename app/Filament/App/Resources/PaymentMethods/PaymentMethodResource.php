<?php

namespace App\Filament\App\Resources\PaymentMethods;

use App\Filament\App\Resources\PaymentMethods\Pages\ManagePaymentMethods;
use App\Filament\App\Resources\TenantResource;
use App\Models\PaymentMethod;
use BackedEnum;
use Filament\Actions\BulkAction;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Schemas\Components\Component;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;
use UnitEnum;

/**
 * @extends TenantResource<PaymentMethod>
 */
class PaymentMethodResource extends TenantResource
{
    protected static ?string $model = PaymentMethod::class;

    protected static string | BackedEnum | null $navigationIcon = Heroicon::OutlinedCreditCard;

    protected static string | UnitEnum | null $navigationGroup = 'Keuangan';

    protected static ?int $navigationSort = 5;

    protected static ?string $navigationLabel = 'Metode Pembayaran';

    protected static ?string $modelLabel = 'Metode Pembayaran';

    protected static ?string $pluralModelLabel = 'Metode Pembayaran';

    protected static string $viewPermission = 'payment_method.view';

    protected static ?string $createPermission = 'payment_method.manage';

    protected static ?string $updatePermission = 'payment_method.manage';

    protected static ?string $deletePermission = 'payment_method.manage';

    protected static array $formFields = ['code' => 'text', 'name' => 'text', 'sort_order' => 'number', 'is_active' => 'boolean'];

    protected static array $tableFields = ['code' => 'text', 'name' => 'text', 'sort_order' => 'text', 'is_active' => 'badge'];

    protected static array $filters = [];

    public static function form(Schema $schema): Schema
    {
        return $schema->components(static::formComponents());
    }

    /** @return array<int, Component> */
    public static function formComponents(): array
    {
        return [
            TextInput::make('code')
                ->label('Kode metode')
                ->required()
                ->alphaDash()
                ->maxLength(50)
                ->scopedUnique(
                    PaymentMethod::class,
                    'code',
                    ignoreRecord: true,
                    modifyQueryUsing: fn (Builder $query): Builder => $query->where('tenant_id', auth()->user()?->tenant_id),
                )
                ->validationMessages(['unique' => 'Kode metode pembayaran sudah digunakan.']),
            TextInput::make('name')
                ->label('Nama metode')
                ->required()
                ->maxLength(100),
            TextInput::make('sort_order')
                ->label('Urutan')
                ->numeric()
                ->minValue(0)
                ->default(0)
                ->required(),
            Toggle::make('is_active')
                ->label('Status aktif')
                ->default(true),
        ];
    }

    public static function table(Table $table): Table
    {
        return parent::table($table)->columns([
            TextColumn::make('code')->label('Kode')->searchable()->sortable(),
            TextColumn::make('name')->label('Nama metode')->searchable()->sortable(),
            TextColumn::make('sort_order')->label('Urutan')->sortable(),
            TextColumn::make('is_active')
                ->label('Status')
                ->formatStateUsing(fn (bool $state): string => $state ? 'Aktif' : 'Nonaktif')
                ->badge()
                ->color(fn (bool $state): string => $state ? 'success' : 'gray'),
        ])->filters([
            SelectFilter::make('is_active')
                ->label('Status')
                ->options(['1' => 'Aktif', '0' => 'Nonaktif']),
            SelectFilter::make('usage')
                ->label('Penggunaan metode')
                ->options(['used' => 'Sudah pernah dipakai', 'unused' => 'Belum pernah dipakai'])
                ->query(fn (Builder $query, array $data): Builder => match ($data['value'] ?? null) {
                    'used' => $query->has('paymentAttempts'),
                    'unused' => $query->doesntHave('paymentAttempts'),
                    default => $query,
                }),
        ])->modifyQueryUsing(fn (Builder $query): Builder => $query
            ->withCount('paymentAttempts')
            ->orderBy('sort_order')
            ->orderBy('name')
            ->orderBy('id'))
            ->recordActions([
                EditAction::make()->visible(fn (PaymentMethod $record): bool => static::canEdit($record)),
                DeleteAction::make()
                    ->icon(Heroicon::OutlinedTrash)
                    ->iconButton()
                    ->tooltip(fn (PaymentMethod $record): string => $record->hasPaymentAttempts()
                        ? $record->deletionRestrictionMessage()
                        : 'Hapus metode pembayaran')
                    ->visible(fn (PaymentMethod $record): bool => static::canManageDelete($record))
                    ->disabled(fn (PaymentMethod $record): bool => ! static::canDelete($record))
                    ->before(function (PaymentMethod $record, DeleteAction $action): void {
                        if (static::canDelete($record)) {
                            return;
                        }

                        Notification::make()
                            ->warning()
                            ->title('Metode pembayaran tidak dapat dihapus')
                            ->body($record->deletionRestrictionMessage())
                            ->send();

                        $action->halt();
                    }),
            ])
            ->toolbarActions([
                BulkActionGroup::make([
                    BulkAction::make('deletePaymentMethods')
                        ->label('Hapus metode pembayaran terpilih')
                        ->color('danger')
                        ->icon(Heroicon::OutlinedTrash)
                        ->requiresConfirmation()
                        ->action(function (Collection $records): void {
                            abort_unless(static::allows('payment_method.manage'), 403);

                            $totalRecords = $records
                                ->filter(fn (mixed $record): bool => $record instanceof PaymentMethod)
                                ->count();
                            $deletableRecords = $records->filter(
                                fn (mixed $record): bool => $record instanceof PaymentMethod && static::canDelete($record),
                            );
                            $blockedRecords = $deletableRecords->filter(
                                fn (PaymentMethod $record): bool => $record->hasPaymentAttempts(),
                            );
                            $deletedRecords = $deletableRecords->reject(
                                fn (PaymentMethod $record): bool => $record->hasPaymentAttempts(),
                            );

                            $deletedRecords->each(fn (PaymentMethod $record): mixed => $record->delete());

                            $deletedCount = $deletedRecords->count();
                            $blockedCount = $blockedRecords->count();
                            $notification = Notification::make()
                                ->title("Menghapus {$deletedCount} dari {$totalRecords} metode pembayaran")
                                ->body($blockedCount > 0 ? "{$blockedCount} metode pembayaran tidak dapat dihapus." : null);

                            if ($deletedCount > 0) {
                                $notification->success()->send();

                                return;
                            }

                            $notification->warning()->send();
                        })
                        ->deselectRecordsAfterCompletion()
                        ->visible(fn (): bool => static::allows('payment_method.manage')),
                ]),
            ]);
    }

    public static function canDelete(Model $record): bool
    {
        return $record instanceof PaymentMethod
            && static::canManageDelete($record)
            && ! $record->hasPaymentAttempts();
    }

    public static function canManageDelete(Model $record): bool
    {
        return $record instanceof PaymentMethod && parent::canDelete($record);
    }

    public static function getPages(): array
    {
        return [
            'index' => ManagePaymentMethods::route('/'),
        ];
    }
}
