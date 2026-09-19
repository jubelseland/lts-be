<?php

namespace App\Filament\App\Resources\MarketplaceOrders;

use App\Actions\Marketplace\CompleteMarketplaceOrder;
use App\Filament\App\Resources\TenantResource;
use App\Models\MarketplaceOrder;
use App\Models\User;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\ViewAction;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Schemas\Schema;
use Filament\Support\Enums\Width;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use UnitEnum;

class MarketplaceOrderResource extends TenantResource
{
    protected static ?string $model = MarketplaceOrder::class;

    protected static string | BackedEnum | null $navigationIcon = Heroicon::OutlinedRectangleStack;

    protected static string | UnitEnum | null $navigationGroup = 'Toko Merchandise';

    protected static ?int $navigationSort = 3;

    protected static ?string $navigationLabel = 'Riwayat Pesanan';

    protected static ?string $modelLabel = 'Riwayat Pesanan';

    protected static ?string $pluralModelLabel = 'Riwayat Pesanan';

    protected static string $viewPermission = 'marketplace.order.view';

    protected static array $formFields = ['order_number' => 'text', 'buyer_user_id' => ['type' => 'relation', 'model' => 'App\Models\User', 'display' => 'email'], 'status' => 'badge', 'payment_method' => 'badge', 'sale_note' => 'textarea', 'completed_at' => 'datetime'];

    protected static array $tableFields = ['order_number' => 'text', 'buyer.email' => 'text', 'status' => 'badge', 'payment_method' => 'badge', 'completed_at' => 'datetime'];

    protected static array $filters = ['status' => ['pending' => 'Menunggu', 'completed' => 'Selesai', 'cancelled' => 'Dibatalkan'], 'payment_method' => ['cash' => 'Tunai', 'transfer' => 'Transfer', 'qris' => 'QRIS']];

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            Select::make('payment_method')
                ->label('Metode pembayaran')
                ->options(['cash' => 'Tunai', 'transfer' => 'Transfer', 'qris' => 'QRIS'])
                ->required(),
            Textarea::make('sale_note')->label('Catatan penjualan')->rows(3),
        ]);
    }

    public static function table(Table $table): Table
    {
        return parent::table($table)
            ->columns([
                TextColumn::make('order_number')
                    ->label('Nomor pesanan')
                    ->searchable()
                    ->sortable(),
                TextColumn::make('buyer.email')
                    ->label('Pembeli')
                    ->searchable()
                    ->sortable(),
                TextColumn::make('order_items_count')
                    ->label('Item')
                    ->counts('orderItems')
                    ->numeric(),
                TextColumn::make('status')
                    ->label('Status pesanan')
                    ->formatStateUsing(fn (string $state): string => static::statusLabels()[$state] ?? $state)
                    ->badge(),
                TextColumn::make('payment_method')
                    ->label('Metode pembayaran')
                    ->formatStateUsing(fn (?string $state): string => static::paymentMethodLabels()[$state] ?? '-')
                    ->badge()
                    ->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('created_at')
                    ->label('Tanggal pesanan')
                    ->dateTime('d M Y, H:i')
                    ->timezone(fn (): string => static::tenantTimezone())
                    ->sortable(),
                TextColumn::make('completed_at')
                    ->label('Tanggal selesai')
                    ->dateTime('d M Y, H:i')
                    ->timezone(fn (): string => static::tenantTimezone())
                    ->placeholder('-')
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),
            ])
            ->filters([
                SelectFilter::make('status')
                    ->label('Status')
                    ->options(static::$filters['status']),
                SelectFilter::make('payment_method')
                    ->label('Metode pembayaran')
                    ->options(static::$filters['payment_method']),
                static::dateRangeFilter(),
            ])
            ->filtersFormColumns(1)
            ->filtersFormWidth(Width::Medium)
            ->recordActions([
                ViewAction::make()
                    ->icon(Heroicon::OutlinedEye)
                    ->iconButton()
                    ->tooltip('Lihat detail pesanan'),
                Action::make('complete')
                    ->label('Selesaikan')
                    ->color('success')
                    ->icon(Heroicon::OutlinedCheckCircle)
                    ->iconButton()
                    ->tooltip('Tandai pesanan selesai')
                    ->requiresConfirmation()
                    ->schema([
                        Select::make('payment_method')
                            ->label('Metode pembayaran')
                            ->options(['cash' => 'Tunai', 'transfer' => 'Transfer', 'qris' => 'QRIS'])
                            ->required(),
                        Textarea::make('sale_note')->label('Catatan penjualan')->rows(3),
                    ])
                    ->visible(fn (Model $record): bool => $record instanceof MarketplaceOrder
                        && $record->status === 'pending'
                        && ($user = auth()->user()) instanceof User
                        && ($user->hasRole('admin') || $user->hasPermission('marketplace.order.complete')))
                    ->action(function (MarketplaceOrder $record, array $data): void {
                        $user = auth()->user();

                        if (! $user instanceof User) {
                            abort(403);
                        }

                        app(CompleteMarketplaceOrder::class)($user, $record->getKey(), $data);
                    }),
            ])
            ->poll('10s');
    }

    /** @return array<string, string> */
    public static function statusLabels(): array
    {
        return [
            'pending' => 'Menunggu',
            'completed' => 'Selesai',
            'cancelled' => 'Dibatalkan',
        ];
    }

    /** @return array<string, string> */
    public static function paymentMethodLabels(): array
    {
        return [
            'cash' => 'Tunai',
            'transfer' => 'Transfer',
            'qris' => 'QRIS',
        ];
    }

    public static function dateRangeFilter(): Filter
    {
        return Filter::make('date_range')
            ->label('Range tanggal')
            ->schema([
                DatePicker::make('date_from')->label('Dari tanggal')->native(false),
                DatePicker::make('date_until')->label('Sampai tanggal')->native(false)->afterOrEqual('date_from'),
            ])
            ->columns(2)
            ->query(fn (Builder $query, array $data): Builder => static::applyDateRangeFilter($query, $data))
            ->indicateUsing(fn (array $data): array => static::dateRangeIndicators($data));
    }

    /** @param array<string, mixed>|string|null $dateFrom */
    public static function applyDateRangeFilter(Builder $query, array | string | null $dateFrom, ?string $dateUntil = null): Builder
    {
        if (is_array($dateFrom)) {
            $data = $dateFrom;
            $dateFrom = $data['date_from'] ?? $data['from'] ?? null;
            $dateUntil = $data['date_until'] ?? $data['until'] ?? null;
        }

        $bounds = static::tenantUtcDateBounds($dateFrom, $dateUntil);

        return $query
            ->when($bounds['from'] !== null, fn (Builder $orderQuery): Builder => $orderQuery->where('marketplace_orders.created_at', '>=', $bounds['from']))
            ->when($bounds['until'] !== null, fn (Builder $orderQuery): Builder => $orderQuery->where('marketplace_orders.created_at', '<=', $bounds['until']));
    }

    public static function applyStatusFilter(Builder $query, ?string $status): Builder
    {
        return $query->when(filled($status), fn (Builder $orderQuery): Builder => $orderQuery->where('marketplace_orders.status', $status));
    }

    public static function applyPaymentMethodFilter(Builder $query, ?string $paymentMethod): Builder
    {
        return $query->when(filled($paymentMethod), fn (Builder $orderQuery): Builder => $orderQuery->where('marketplace_orders.payment_method', $paymentMethod));
    }

    /** @return array<int, string> */
    private static function dateRangeIndicators(array $data): array
    {
        $from = $data['date_from'] ?? null;
        $until = $data['date_until'] ?? null;

        if (blank($from) && blank($until)) {
            return [];
        }

        return ['Tanggal: ' . ($from ?: 'awal') . ' s/d ' . ($until ?: 'akhir')];
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ManageMarketplaceOrders::route('/'),
            'view' => Pages\ViewMarketplaceOrder::route('/{record}'),
        ];
    }

    public static function getRelations(): array
    {
        return [RelationManagers\MarketplaceOrderItemsRelationManager::class];
    }

    /** @return Builder<MarketplaceOrder> */
    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()->with(['buyer'])->withCount('orderItems');
    }
}
