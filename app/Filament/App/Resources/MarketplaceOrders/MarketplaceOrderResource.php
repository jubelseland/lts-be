<?php

namespace App\Filament\App\Resources\MarketplaceOrders;

use App\Actions\Marketplace\CompleteMarketplaceOrder;
use App\Enums\MarketplaceSizeScheme;
use App\Filament\App\Resources\TenantResource;
use App\Models\MarketplaceOrder;
use App\Models\MarketplaceOrderItem;
use App\Models\MarketplaceProduct;
use App\Models\User;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\ViewAction;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Infolists\Components\TextEntry;
use Filament\Notifications\Notification;
use Filament\Schemas\Components\Component;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Enums\Width;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Grouping\Group;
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

    protected static array $tableFields = ['order_number' => 'text', 'buyer.student.student_code' => 'text', 'buyer.student.name' => 'text', 'status' => 'badge', 'payment_method' => 'badge', 'completed_at' => 'datetime'];

    protected static array $filters = ['status' => ['pending' => 'Menunggu', 'completed' => 'Selesai', 'cancelled' => 'Dibatalkan'], 'payment_method' => ['cash' => 'Tunai', 'transfer' => 'Transfer', 'qris' => 'QRIS']];

    public static function form(Schema $schema): Schema
    {
        return $schema->components(static::completionFormComponents());
    }

    public static function infolist(Schema $schema): Schema
    {
        return $schema->components([
            Section::make('Informasi pesanan')
                ->schema([
                    TextEntry::make('order_number')->label('Nomor pesanan'),
                    TextEntry::make('buyer.email')->label('Pembeli'),
                    TextEntry::make('status')
                        ->label('Status pesanan')
                        ->formatStateUsing(fn (?string $state): string => static::statusLabels()[$state] ?? '-')
                        ->badge()
                        ->color(fn (?string $state): string => static::statusColor($state)),
                    TextEntry::make('payment_method')
                        ->label('Metode pembayaran')
                        ->formatStateUsing(fn (?string $state): string => static::paymentMethodLabels()[$state] ?? '-')
                        ->badge(),
                    TextEntry::make('created_at')
                        ->label('Tanggal pesanan')
                        ->dateTime('d M Y, H:i')
                        ->timezone(fn (): string => static::tenantTimezone()),
                    TextEntry::make('completed_at')
                        ->label('Tanggal selesai')
                        ->dateTime('d M Y, H:i')
                        ->timezone(fn (): string => static::tenantTimezone())
                        ->placeholder('-'),
                    TextEntry::make('sale_note')
                        ->label('Catatan penjualan')
                        ->placeholder('-')
                        ->columnSpanFull(),
                ])
                ->columns(2)
                ->columnSpanFull(),
        ]);
    }

    /** @return array<int, Component> */
    public static function completionFormComponents(): array
    {
        return [
            Select::make('payment_method')
                ->label('Metode pembayaran')
                ->options(['cash' => 'Tunai', 'transfer' => 'Transfer', 'qris' => 'QRIS'])
                ->required(),
            Textarea::make('sale_note')->label('Catatan penjualan')->rows(3),
        ];
    }

    public static function completeAction(): Action
    {
        return Action::make('complete')
            ->label('Acc pesanan')
            ->color('success')
            ->icon(Heroicon::OutlinedCheckCircle)
            ->tooltip('Acc pesanan')
            ->requiresConfirmation()
            ->schema(static::completionFormComponents())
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
                $record->refresh();

                Notification::make()
                    ->success()
                    ->title('Pesanan berhasil di-ACC')
                    ->body('Pesanan ' . $record->order_number . ' sudah ditandai selesai.')
                    ->send();
            });
    }

    public static function table(Table $table): Table
    {
        return parent::table($table)
            ->columns([
                TextColumn::make('order_number')
                    ->label('Nomor pesanan')
                    ->searchable()
                    ->sortable(),
                TextColumn::make('buyer.student.student_code')
                    ->label('Kode siswa')
                    ->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('buyer.student.name')
                    ->label('Siswa')
                    ->state(fn (MarketplaceOrder $record): string => $record->buyer?->student?->name ?? $record->buyer?->email ?? '-')
                    ->searchable()
                    ->sortable(),
                TextColumn::make('product_summary')
                    ->label('Produk, varian & ukuran')
                    ->state(fn (MarketplaceOrder $record): string => $record->orderItems
                        ->map(fn (MarketplaceOrderItem $item): string => static::orderItemSummary($item))
                        ->implode(', '))
                    ->limit(60, '...')
                    ->lineClamp(1),
                TextColumn::make('total_quantity')
                    ->label('Total unit')
                    ->state(fn (MarketplaceOrder $record): int => (int) $record->orderItems->sum('quantity'))
                    ->numeric(),
                TextColumn::make('status')
                    ->label('Status pesanan')
                    ->formatStateUsing(fn (string $state): string => static::statusLabels()[$state] ?? $state)
                    ->badge()
                    ->color(fn (?string $state): string => static::statusColor($state)),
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
            ->groups([
                Group::make('buyer.student.name')
                    ->label('Siswa')
                    ->collapsible()
                    ->titlePrefixedWithLabel(false),
            ])
            ->defaultGroup('buyer.student.name')
            ->groupingSettingsHidden()
            ->filters([
                SelectFilter::make('status')
                    ->label('Status')
                    ->options(static::$filters['status']),
                SelectFilter::make('payment_method')
                    ->label('Metode pembayaran')
                    ->options(static::$filters['payment_method']),
                SelectFilter::make('product')
                    ->label('Produk yang dipesan')
                    ->options(fn (): array => static::orderedProductOptions())
                    ->searchable()
                    ->preload()
                    ->query(fn (Builder $query, array $data): Builder => static::applyProductFilter($query, $data['value'] ?? null)),
                static::dateRangeFilter(),
            ])
            ->filtersFormColumns(1)
            ->filtersFormWidth(Width::Medium)
            ->recordActions([
                ViewAction::make()
                    ->icon(Heroicon::OutlinedEye)
                    ->iconButton()
                    ->tooltip('Lihat detail pesanan')
                    ->modalHeading('Detail pesanan')
                    ->modalWidth(Width::SevenExtraLarge),
                static::completeAction()
                    ->iconButton(),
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
            ->label('Rentang tanggal')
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

    /** @param Builder<MarketplaceOrder> $query */
    public static function applyProductFilter(Builder $query, ?string $productId): Builder
    {
        return $query->when(filled($productId), fn (Builder $orderQuery): Builder => $orderQuery->whereHas(
            'orderItems',
            fn (Builder $itemQuery): Builder => $itemQuery->where('marketplace_product_id', $productId),
        ));
    }

    /** @return array<string, string> */
    private static function orderedProductOptions(): array
    {
        $user = auth()->user();

        if (! $user instanceof User) {
            return [];
        }

        return MarketplaceProduct::query()
            ->where('tenant_id', $user->tenant_id)
            ->whereHas('orderItems')
            ->orderBy('name->id')
            ->get(['id', 'name'])
            ->mapWithKeys(fn (MarketplaceProduct $product): array => [(string) $product->getKey() => $product->name_id ?? 'Produk tanpa nama'])
            ->all();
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

    public static function getNavigationBadge(): ?string
    {
        $incompleteOrderCount = static::getEloquentQuery()
            ->where('status', '!=', 'completed')
            ->count();

        return $incompleteOrderCount > 0 ? (string) $incompleteOrderCount : null;
    }

    public static function getNavigationBadgeColor(): string | array | null
    {
        return 'warning';
    }

    /** @return Builder<MarketplaceOrder> */
    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()
            ->with([
                'buyer.student',
                'orderItems:id,marketplace_order_id,product_name_snapshot,variant_name_snapshot,size_snapshot,unit_price_snapshot,quantity',
            ])
            ->withCount('orderItems')
            ->orderByDesc('marketplace_orders.created_at')
            ->orderByDesc('marketplace_orders.id');
    }

    private static function snapshotLabel(mixed $snapshot): string
    {
        if (is_array($snapshot)) {
            return (string) (data_get($snapshot, 'id')
                ?? data_get($snapshot, 'en')
                ?? '-');
        }

        return filled($snapshot) ? (string) $snapshot : '-';
    }

    private static function orderItemSummary(MarketplaceOrderItem $item): string
    {
        $attributes = array_values(array_filter([
            static::snapshotLabel($item->variant_name_snapshot),
            MarketplaceSizeScheme::displayLabel($item->size_snapshot),
        ], fn (string $value): bool => $value !== '-'));
        $product = static::snapshotLabel($item->product_name_snapshot);
        $details = $attributes === [] ? '' : ' - ' . implode(' / ', $attributes);

        return $product . $details . ' (' . number_format((int) $item->quantity, 0, ',', '.') . ' unit)';
    }

    public static function statusColor(?string $status): string
    {
        return match ($status) {
            'completed' => 'success',
            'pending' => 'warning',
            'cancelled' => 'danger',
            default => 'gray',
        };
    }
}
