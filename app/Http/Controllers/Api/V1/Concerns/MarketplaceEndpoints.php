<?php

namespace App\Http\Controllers\Api\V1\Concerns;

use App\Actions\Marketplace\CancelMarketplaceOrder;
use App\Actions\Marketplace\CreateMarketplaceOrder;
use App\Exceptions\ApiException;
use App\Http\Requests\Api\V1\StoreMarketplaceCartItemRequest;
use App\Http\Requests\Api\V1\StoreMarketplaceOrderRequest;
use App\Http\Requests\Api\V1\UpdateMarketplaceCartItemRequest;
use App\Models\MarketplaceCartItem;
use App\Models\MarketplaceCategory;
use App\Models\MarketplaceFavorite;
use App\Models\MarketplaceOrder;
use App\Models\MarketplaceProduct;
use App\Models\MarketplaceQris;
use App\Models\User;
use App\Services\MarketplaceCartService;
use App\Support\ImageStorage;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

trait MarketplaceEndpoints
{
    public function marketplaceQris(Request $request): JsonResponse
    {
        $user = $this->buyer($request);
        $qris = MarketplaceQris::query()->where('tenant_id', $user->tenant_id)->first();

        return $this->success([
            'photo_qris' => $qris === null ? null : ImageStorage::temporaryUrl($qris->photo_qris),
        ], 'Foto QRIS berhasil diambil');
    }

    public function marketplaceCategories(Request $request): JsonResponse
    {
        $user = $this->buyer($request);
        $query = MarketplaceCategory::query()
            ->where('tenant_id', $user->tenant_id)
            ->where('is_active', true)
            ->orderBy('sort_order')
            ->orderBy('created_at')
            ->orderBy('id');

        return $this->success($this->paginateOrGet($query, $request));
    }

    public function marketplaceProducts(Request $request): JsonResponse
    {
        $user = $this->buyer($request);
        $query = $this->marketplaceProductQuery($user);

        $query->when($request->filled('q'), function (Builder $productQuery) use ($request): void {
            $term = '%' . addcslashes((string) $request->string('q'), '%_') . '%';
            $productQuery->where(function (Builder $searchQuery) use ($term): void {
                $searchQuery
                    ->where('name->id', 'like', $term)
                    ->orWhere('name->en', 'like', $term)
                    ->orWhere('description->id', 'like', $term)
                    ->orWhere('description->en', 'like', $term);
            });
        });

        $query->when($request->filled('category_id'), fn (Builder $productQuery): Builder => $productQuery->where('marketplace_category_id', $request->string('category_id')));
        $query->when($request->filled('min_price'), fn (Builder $productQuery): Builder => $productQuery->where(function (Builder $priceQuery) use ($request): void {
            $priceQuery->whereHas('variants', fn (Builder $variantQuery): Builder => $variantQuery->where('is_active', true)->whereHas('sizes', fn (Builder $sizeQuery): Builder => $sizeQuery->where('is_active', true)->where(function (Builder $effectivePriceQuery) use ($request): void {
                $effectivePriceQuery->where('price', '>=', $request->input('min_price'))->orWhereNull('price')->whereHas('variant.product', fn (Builder $productQuery): Builder => $productQuery->where('price', '>=', $request->input('min_price')));
            })))
                ->orWhere(function (Builder $legacyPriceQuery) use ($request): void {
                    $legacyPriceQuery
                        ->whereDoesntHave('variants', fn (Builder $variantQuery): Builder => $variantQuery->where('is_active', true))
                        ->where('price', '>=', $request->input('min_price'));
                });
        }));
        $query->when($request->filled('max_price'), fn (Builder $productQuery): Builder => $productQuery->where(function (Builder $priceQuery) use ($request): void {
            $priceQuery->whereHas('variants', fn (Builder $variantQuery): Builder => $variantQuery->where('is_active', true)->whereHas('sizes', fn (Builder $sizeQuery): Builder => $sizeQuery->where('is_active', true)->where(function (Builder $effectivePriceQuery) use ($request): void {
                $effectivePriceQuery->where('price', '<=', $request->input('max_price'))->orWhereNull('price')->whereHas('variant.product', fn (Builder $productQuery): Builder => $productQuery->where('price', '<=', $request->input('max_price')));
            })))
                ->orWhere(function (Builder $legacyPriceQuery) use ($request): void {
                    $legacyPriceQuery
                        ->whereDoesntHave('variants', fn (Builder $variantQuery): Builder => $variantQuery->where('is_active', true))
                        ->where('price', '<=', $request->input('max_price'));
                });
        }));
        $query->when($request->boolean('in_stock'), function (Builder $productQuery): void {
            $productQuery->where(function (Builder $stockQuery): void {
                $stockQuery->where(function (Builder $baseStockQuery): void {
                    $baseStockQuery->whereDoesntHave('variants', fn (Builder $variantQuery): Builder => $variantQuery->where('is_active', true))->where('stock_quantity', '>', 0);
                })->orWhereHas('variants.sizes', fn (Builder $sizeQuery): Builder => $sizeQuery->where('is_active', true)->where('stock_quantity', '>', 0));
            });
        });

        match ($request->input('sort', 'latest')) {
            'price_asc' => $this->orderByMarketplacePrice($query, 'asc'),
            'price_desc' => $this->orderByMarketplacePrice($query, 'desc'),
            'name' => $query->orderBy('name->id'),
            default => $query->latest(),
        };

        return $this->success($this->marketplaceProductUrls($this->paginateOrGet($query, $request)));
    }

    public function marketplaceProduct(Request $request, string $product): JsonResponse
    {
        $user = $this->buyer($request);
        $record = $this->marketplaceProductQuery($user)->whereKey($product)->first();

        if ($record === null) {
            throw $this->notFound('Produk tidak ditemukan');
        }

        return $this->success($this->marketplaceProductPayload($record->toArray()));
    }

    public function marketplaceFavorites(Request $request): JsonResponse
    {
        $user = $this->buyer($request);
        $query = $this->marketplaceProductQuery($user)
            ->whereHas('favorites', fn (Builder $favoriteQuery): Builder => $favoriteQuery->where('tenant_id', $user->tenant_id)->where('user_id', $user->id));

        return $this->success($this->marketplaceProductUrls($this->paginateOrGet($query, $request)));
    }

    public function toggleMarketplaceFavorite(Request $request, string $product): JsonResponse
    {
        $user = $this->buyer($request);
        $record = MarketplaceProduct::query()->where('tenant_id', $user->tenant_id)->where('is_active', true)->whereKey($product)->first();

        if ($record === null) {
            throw $this->notFound('Produk tidak ditemukan');
        }

        $favorite = MarketplaceFavorite::query()
            ->where('tenant_id', $user->tenant_id)
            ->where('user_id', $user->id)
            ->where('marketplace_product_id', $record->id)
            ->first();

        if ($favorite === null) {
            MarketplaceFavorite::query()->create(['tenant_id' => $user->tenant_id, 'user_id' => $user->id, 'marketplace_product_id' => $record->id]);
            $message = 'Produk ditambahkan ke favorit';
        } else {
            $favorite->delete();
            $message = 'Produk dihapus dari favorit';
        }

        return $this->success($this->marketplaceProductPayload($this->marketplaceProductQuery($user)->whereKey($record->id)->firstOrFail()->toArray()), $message);
    }

    public function removeMarketplaceFavorite(Request $request, string $product): JsonResponse
    {
        $user = $this->buyer($request);
        MarketplaceFavorite::query()
            ->where('tenant_id', $user->tenant_id)
            ->where('user_id', $user->id)
            ->where('marketplace_product_id', $product)
            ->delete();

        return $this->success(null, 'Produk dihapus dari favorit');
    }

    public function marketplaceCart(Request $request): JsonResponse
    {
        return $this->success(app(MarketplaceCartService::class)->getActiveCart($this->buyer($request))->toArray());
    }

    public function addMarketplaceCartItem(StoreMarketplaceCartItemRequest $request): JsonResponse
    {
        $user = $this->buyer($request);
        $data = $request->validated();
        $cart = app(MarketplaceCartService::class)->addItem($user, $data['product_id'], $data['variant_id'] ?? null, $data['variant_size_id'] ?? null, $data['quantity']);

        return $this->success($cart->toArray(), 'Item ditambahkan ke keranjang', 201);
    }

    public function updateMarketplaceCartItem(UpdateMarketplaceCartItemRequest $request, string $item): JsonResponse
    {
        $cart = app(MarketplaceCartService::class)->updateItem($this->buyer($request), $item, $request->validated()['quantity']);

        return $this->success($cart->toArray(), 'Jumlah item keranjang diperbarui');
    }

    public function removeMarketplaceCartItem(Request $request, string $item): JsonResponse
    {
        $cart = app(MarketplaceCartService::class)->removeItem($this->buyer($request), $item);

        return $this->success($cart->toArray(), 'Item dihapus dari keranjang');
    }

    public function clearMarketplaceCart(Request $request): JsonResponse
    {
        $cart = app(MarketplaceCartService::class)->clear($this->buyer($request));

        return $this->success($cart->toArray(), 'Keranjang dikosongkan');
    }

    public function marketplaceOrders(Request $request): JsonResponse
    {
        $user = $this->buyer($request);
        $query = MarketplaceOrder::query()->where('tenant_id', $user->tenant_id)->where('buyer_user_id', $user->id)->with(['orderItems.product', 'orderItems.variant', 'orderItems.variantSize']);

        return $this->success($this->marketplaceOrderUrls($this->paginateOrGet($query, $request)));
    }

    public function marketplaceOrder(Request $request, string $order): JsonResponse
    {
        $user = $this->buyer($request);
        $record = MarketplaceOrder::query()->where('tenant_id', $user->tenant_id)->where('buyer_user_id', $user->id)->whereKey($order)->with(['orderItems.product', 'orderItems.variant', 'orderItems.variantSize'])->first();

        if ($record === null) {
            throw $this->notFound('Pesanan tidak ditemukan');
        }

        return $this->success($this->marketplaceOrderPayload($record->toArray()));
    }

    public function storeMarketplaceOrder(StoreMarketplaceOrderRequest $request): JsonResponse
    {
        $user = $this->buyer($request);
        $data = $request->validated();

        if (($data['use_cart'] ?? false) && ! isset($data['items'])) {
            $cart = app(MarketplaceCartService::class)->getActiveCart($user);

            if ($cart->items->isEmpty()) {
                throw new ApiException('CART_EMPTY', 'Keranjang masih kosong', 422);
            }

            $data['items'] = $cart->items->map(fn (MarketplaceCartItem $item): array => [
                'product_id' => $item->marketplace_product_id,
                'variant_id' => $item->marketplace_product_variant_id,
                'variant_size_id' => $item->marketplace_product_variant_size_id,
                'quantity' => $item->quantity,
            ])->all();
        }

        $order = app(CreateMarketplaceOrder::class)($user, $data);

        return $this->success($order->toArray(), 'Pesanan berhasil dibuat', 201);
    }

    public function cancelMarketplaceOrder(Request $request, string $order): JsonResponse
    {
        $user = $this->buyer($request);
        $record = app(CancelMarketplaceOrder::class)($user, $order);

        return $this->success($record->toArray(), 'Pesanan berhasil dibatalkan');
    }

    private function marketplaceProductQuery(User $user): Builder
    {
        return MarketplaceProduct::query()
            ->where('tenant_id', $user->tenant_id)
            ->where('is_active', true)
            ->with(['category', 'variants' => fn (Relation $variantQuery): Relation => $variantQuery->where('is_active', true)->with(['sizes' => fn (Relation $sizeQuery): Relation => $sizeQuery->where('is_active', true)])])
            ->withExists(['favorites as is_favorite' => fn (Builder $favoriteQuery): Builder => $favoriteQuery->where('tenant_id', $user->tenant_id)->where('user_id', $user->id)]);
    }

    private function marketplaceProductUrls(mixed $payload): mixed
    {
        if (! is_array($payload)) {
            return $payload;
        }

        if (array_key_exists('data', $payload) && is_array($payload['data'])) {
            $payload['data'] = array_map(
                fn (array $product): array => $this->marketplaceProductPayload($product),
                $payload['data'],
            );

            return $payload;
        }

        return array_map(
            fn (array $product): array => $this->marketplaceProductPayload($product),
            $payload,
        );
    }

    /** @param array<string, mixed> $product */
    private function marketplaceProductPayload(array $product): array
    {
        $product['image_path'] = ImageStorage::publicUrl($product['image_path'] ?? null);

        if (is_array($product['variants'] ?? null)) {
            $product['variants'] = array_map(function (array $variant): array {
                return $this->marketplaceProductVariantPayload($variant);
            }, $product['variants']);
        }

        return $product;
    }

    private function marketplaceOrderUrls(mixed $payload): mixed
    {
        if (! is_array($payload)) {
            return $payload;
        }

        if (array_key_exists('data', $payload) && is_array($payload['data'])) {
            $payload['data'] = array_map(
                fn (array $order): array => $this->marketplaceOrderPayload($order),
                $payload['data'],
            );

            return $payload;
        }

        if (array_is_list($payload)) {
            return array_map(
                fn (array $order): array => $this->marketplaceOrderPayload($order),
                $payload,
            );
        }

        return $this->marketplaceOrderPayload($payload);
    }

    /** @param array<string, mixed> $order */
    private function marketplaceOrderPayload(array $order): array
    {
        if (! is_array($order['order_items'] ?? null)) {
            return $order;
        }

        $order['order_items'] = array_map(function (array $item): array {
            if (is_array($item['product'] ?? null)) {
                $item['product'] = $this->marketplaceProductPayload($item['product']);
            }

            if (is_array($item['variant'] ?? null)) {
                $item['variant'] = $this->marketplaceProductVariantPayload($item['variant']);
            }

            return $item;
        }, $order['order_items']);

        return $order;
    }

    /** @param array<string, mixed> $variant */
    private function marketplaceProductVariantPayload(array $variant): array
    {
        $variant['image_path'] = ImageStorage::publicUrl($variant['image_path'] ?? null);

        return $variant;
    }

    private function orderByMarketplacePrice(Builder $query, string $direction): void
    {
        $query->orderByRaw(
            "COALESCE((SELECT MIN(COALESCE(marketplace_product_variant_sizes.price, marketplace_products.price)) FROM marketplace_product_variants INNER JOIN marketplace_product_variant_sizes ON marketplace_product_variant_sizes.marketplace_product_variant_id = marketplace_product_variants.id WHERE marketplace_product_variants.marketplace_product_id = marketplace_products.id AND marketplace_product_variants.is_active = ? AND marketplace_product_variant_sizes.is_active = ?), marketplace_products.price) {$direction}",
            [true, true],
        );
    }
}
