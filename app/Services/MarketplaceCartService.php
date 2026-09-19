<?php

namespace App\Services;

use App\Exceptions\ApiException;
use App\Models\MarketplaceCart;
use App\Models\MarketplaceCartItem;
use App\Models\MarketplaceProduct;
use App\Models\MarketplaceProductVariant;
use App\Models\MarketplaceProductVariantSize;
use App\Models\User;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Support\Facades\DB;

final class MarketplaceCartService
{
    public function getActiveCart(User $buyer): MarketplaceCart
    {
        return MarketplaceCart::query()->firstOrCreate(
            ['tenant_id' => $buyer->tenant_id, 'user_id' => $buyer->id, 'status' => 'active'],
        )->load($this->cartRelations());
    }

    public function addItem(User $buyer, string $productId, ?string $variantId, ?string $variantSizeId, int $quantity): MarketplaceCart
    {
        return DB::transaction(function () use ($buyer, $productId, $variantId, $variantSizeId, $quantity): MarketplaceCart {
            $cart = $this->lockedActiveCart($buyer);
            $product = $this->activeProduct($buyer, $productId);
            $variant = $this->activeVariant($buyer, $product, $variantId);
            $variantSize = $this->activeVariantSize($variant, $variantSizeId);
            $this->ensureStock($product, $variantSize, $quantity);

            $itemQuery = $cart->items()->where('marketplace_product_id', $product->id);
            $itemQuery = $variant === null
                ? $itemQuery->whereNull('marketplace_product_variant_id')
                : $itemQuery->where('marketplace_product_variant_id', $variant->id)
                    ->where('marketplace_product_variant_size_id', $variantSize?->id);
            $item = $itemQuery->lockForUpdate()->first();

            if ($item === null) {
                $cart->items()->create([
                    'marketplace_product_id' => $product->id,
                    'marketplace_product_variant_id' => $variant?->id,
                    'marketplace_product_variant_size_id' => $variantSize?->id,
                    'quantity' => $quantity,
                ]);
            } else {
                $this->ensureStock($product, $variantSize, $item->quantity + $quantity);
                $item->increment('quantity', $quantity);
            }

            return $cart->fresh($this->cartRelations()) ?? $cart;
        });
    }

    public function updateItem(User $buyer, string $itemId, int $quantity): MarketplaceCart
    {
        return DB::transaction(function () use ($buyer, $itemId, $quantity): MarketplaceCart {
            $cart = $this->lockedActiveCart($buyer);
            $item = $this->cartItem($cart, $itemId);
            $product = $this->activeProduct($buyer, $item->marketplace_product_id);
            $variant = $this->activeVariant($buyer, $product, $item->marketplace_product_variant_id);
            $variantSize = $this->activeVariantSize($variant, $item->marketplace_product_variant_size_id);
            $this->ensureStock($product, $variantSize, $quantity);
            $item->update(['quantity' => $quantity]);

            return $cart->fresh($this->cartRelations()) ?? $cart;
        });
    }

    public function removeItem(User $buyer, string $itemId): MarketplaceCart
    {
        $cart = $this->getActiveCart($buyer);
        $this->cartItem($cart, $itemId)->delete();

        return $cart->fresh($this->cartRelations()) ?? $cart;
    }

    public function clear(User $buyer): MarketplaceCart
    {
        $cart = $this->getActiveCart($buyer);
        $cart->items()->delete();

        return $cart->fresh($this->cartRelations()) ?? $cart;
    }

    /** @param array<int, array{product_id: string, variant_id?: string|null, variant_size_id?: string|null, quantity: int}> $lines */
    public function removeCheckedOutItems(User $buyer, array $lines): void
    {
        $cart = MarketplaceCart::query()
            ->where('tenant_id', $buyer->tenant_id)
            ->where('user_id', $buyer->id)
            ->where('status', 'active')
            ->first();

        if ($cart === null) {
            return;
        }

        foreach ($lines as $line) {
            $query = $cart->items()->where('marketplace_product_id', $line['product_id']);
            $query = filled($line['variant_id'] ?? null)
                ? $query->where('marketplace_product_variant_id', $line['variant_id'])
                : $query->whereNull('marketplace_product_variant_id');
            $query = filled($line['variant_size_id'] ?? null)
                ? $query->where('marketplace_product_variant_size_id', $line['variant_size_id'])
                : $query->whereNull('marketplace_product_variant_size_id');
            $query->delete();
        }
    }

    /** @return array<int, string> */
    private function cartRelations(): array
    {
        return ['items.product.category', 'items.variant.sizes', 'items.variantSize'];
    }

    private function activeProduct(User $buyer, string $productId): MarketplaceProduct
    {
        $product = MarketplaceProduct::query()
            ->where('tenant_id', $buyer->tenant_id)
            ->where('is_active', true)
            ->whereKey($productId)
            ->with(['variants' => fn (Relation $query): Relation => $query->where('is_active', true)->with(['sizes' => fn (Relation $sizeQuery): Relation => $sizeQuery->where('is_active', true)])])
            ->lockForUpdate()
            ->first();

        if ($product === null) {
            throw new ApiException('RESOURCE_NOT_FOUND', 'Produk tidak ditemukan', 404);
        }

        return $product;
    }

    private function activeVariant(User $buyer, MarketplaceProduct $product, ?string $variantId): ?MarketplaceProductVariant
    {
        if (blank($variantId)) {
            if ($product->variants->isNotEmpty()) {
                throw new ApiException('VARIANT_REQUIRED', 'Varian produk wajib dipilih', 422);
            }

            return null;
        }

        $variant = $product->variants->firstWhere('id', $variantId);

        if ($variant === null) {
            throw new ApiException('RESOURCE_NOT_FOUND', 'Varian produk tidak ditemukan', 404);
        }

        return $variant;
    }

    private function activeVariantSize(?MarketplaceProductVariant $variant, ?string $variantSizeId): ?MarketplaceProductVariantSize
    {
        if ($variant === null) {
            return null;
        }

        if (blank($variantSizeId)) {
            throw new ApiException('VARIANT_SIZE_REQUIRED', 'Ukuran varian wajib dipilih', 422);
        }

        $variantSize = $variant->sizes->firstWhere('id', $variantSizeId);

        if ($variantSize === null) {
            throw new ApiException('RESOURCE_NOT_FOUND', 'Ukuran varian tidak ditemukan', 404);
        }

        return $variantSize;
    }

    private function cartItem(MarketplaceCart $cart, string $itemId): MarketplaceCartItem
    {
        $item = $cart->items()->whereKey($itemId)->lockForUpdate()->first();

        if ($item === null) {
            throw new ApiException('RESOURCE_NOT_FOUND', 'Item keranjang tidak ditemukan', 404);
        }

        return $item;
    }

    private function lockedActiveCart(User $buyer): MarketplaceCart
    {
        $cart = MarketplaceCart::query()
            ->where('tenant_id', $buyer->tenant_id)
            ->where('user_id', $buyer->id)
            ->where('status', 'active')
            ->lockForUpdate()
            ->first();

        if ($cart !== null) {
            return $cart;
        }

        $this->getActiveCart($buyer);

        return MarketplaceCart::query()
            ->where('tenant_id', $buyer->tenant_id)
            ->where('user_id', $buyer->id)
            ->where('status', 'active')
            ->lockForUpdate()
            ->firstOrFail();
    }

    private function ensureStock(MarketplaceProduct $product, ?MarketplaceProductVariantSize $variantSize, int $quantity): void
    {
        $stock = $variantSize->stock_quantity ?? $product->stock_quantity;

        if ($stock < $quantity) {
            throw new ApiException('CART_OUT_OF_STOCK', 'Stok produk tidak mencukupi', 422);
        }
    }
}
