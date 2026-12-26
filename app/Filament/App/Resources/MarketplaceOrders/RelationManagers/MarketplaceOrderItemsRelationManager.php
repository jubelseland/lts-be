<?php

namespace App\Filament\App\Resources\MarketplaceOrders\RelationManagers;

use App\Enums\MarketplaceSizeScheme;
use App\Models\MarketplaceOrder;
use App\Models\MarketplaceOrderItem;
use App\Models\User;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

class MarketplaceOrderItemsRelationManager extends RelationManager
{
    protected static string $relationship = 'orderItems';

    protected static ?string $title = 'Item pesanan';

    public static function canViewForRecord(Model $ownerRecord, string $pageClass): bool
    {
        $user = auth()->user();

        return $ownerRecord instanceof MarketplaceOrder
            && $user instanceof User
            && (string) $ownerRecord->tenant_id === (string) $user->tenant_id
            && ($user->hasRole('admin') || $user->hasPermission('marketplace.order.view'));
    }

    public function form(Schema $schema): Schema
    {
        return $schema;
    }

    public function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query): Builder => $query
                ->orderByDesc('marketplace_order_items.created_at')
                ->orderByDesc('marketplace_order_items.id'))
            ->columns([
                TextColumn::make('product_name_snapshot')
                    ->label('Produk')
                    ->state(fn (MarketplaceOrderItem $record): string => static::snapshotLabel($record->product_name_snapshot)),
                TextColumn::make('variant')
                    ->label('Varian / ukuran')
                    ->state(fn (MarketplaceOrderItem $record): string => static::variantLabel($record)),
                TextColumn::make('unit_price_snapshot')
                    ->label('Harga satuan')
                    ->money('IDR'),
                TextColumn::make('quantity')
                    ->label('Jumlah')
                    ->numeric(),
                TextColumn::make('subtotal')
                    ->label('Subtotal')
                    ->state(fn (MarketplaceOrderItem $record): float => (float) $record->unit_price_snapshot * $record->quantity)
                    ->money('IDR'),
            ]);
    }

    private static function variantLabel(MarketplaceOrderItem $record): string
    {
        $parts = array_values(array_filter([
            static::snapshotLabel($record->variant_name_snapshot),
            MarketplaceSizeScheme::displayLabel($record->size_snapshot),
        ], fn (string $value): bool => $value !== '-'));

        return $parts === [] ? '-' : implode(' / ', $parts);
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
}
