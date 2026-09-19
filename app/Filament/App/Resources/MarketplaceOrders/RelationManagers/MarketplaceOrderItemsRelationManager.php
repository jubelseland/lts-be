<?php

namespace App\Filament\App\Resources\MarketplaceOrders\RelationManagers;

use App\Models\MarketplaceOrder;
use App\Models\MarketplaceOrderItem;
use App\Models\User;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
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
            ->columns([
                TextColumn::make('product_name_snapshot')
                    ->label('Produk')
                    ->state(fn (MarketplaceOrderItem $record): string => data_get($record->product_name_snapshot, 'id')
                        ?? data_get($record->product_name_snapshot, 'en')
                        ?? '-'),
                TextColumn::make('variant')
                    ->label('Varian')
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
        $variant = $record->variant;
        $parts = array_filter([
            $variant?->sku,
            $variant?->name ?? $record->variant_name_snapshot,
            $record->size_snapshot,
        ]);

        return $parts === [] ? '-' : implode(' / ', $parts);
    }
}
