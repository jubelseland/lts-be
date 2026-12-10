<?php

use App\Models\MarketplaceCategory;
use App\Models\MarketplaceProduct;
use App\Models\MarketplaceProductVariant;
use App\Models\MarketplaceProductVariantSize;
use App\Models\MarketplaceQris;
use App\Models\Tenant;
use App\Models\User;
use Illuminate\Support\Facades\Storage;

beforeEach(function (): void {
    $this->seed();
    $this->tenant = Tenant::query()->where('slug', 'development')->firstOrFail();
    $this->buyer = User::factory()->asStudent()->create(['tenant_id' => $this->tenant->id]);
    $this->token = $this->buyer->createToken('marketplace-test')->plainTextToken;
});

test('marketplace products support search category price stock filters and favorite state', function (): void {
    $category = MarketplaceCategory::factory()->create(['tenant_id' => $this->tenant->id, 'name' => 'Jersey']);
    $otherCategory = MarketplaceCategory::factory()->create(['tenant_id' => $this->tenant->id, 'name' => 'Bola']);
    $jersey = MarketplaceProduct::factory()->create([
        'tenant_id' => $this->tenant->id,
        'marketplace_category_id' => $category->id,
        'name' => 'Jersey Latihan',
        'description' => 'Jersey latihan SSB',
        'price' => 250000,
        'stock_quantity' => 4,
    ]);
    MarketplaceProduct::factory()->create([
        'tenant_id' => $this->tenant->id,
        'marketplace_category_id' => $otherCategory->id,
        'name' => 'Bola latihan',
        'price' => 500000,
        'stock_quantity' => 0,
    ]);

    $this->withToken($this->token)
        ->getJson('/api/v1/pwa/marketplace/products?q=jersey&category_id=' . $category->id . '&max_price=300000&in_stock=1')
        ->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.id', $jersey->id)
        ->assertJsonPath('data.0.is_favorite', false);

    $this->withToken($this->token)
        ->getJson('/api/v1/pwa/marketplace/products/search?q=jersey')
        ->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.id', $jersey->id);

    $this->withToken($this->token)
        ->getJson('/api/v1/pwa/marketplace/products/search')
        ->assertUnprocessable()
        ->assertJsonPath('error_code', 'PRODUCT_SEARCH_QUERY_REQUIRED');

    $this->withToken($this->token)
        ->postJson('/api/v1/pwa/marketplace/products/' . $jersey->id . '/favorite')
        ->assertOk()
        ->assertJsonPath('data.is_favorite', true);

    $this->withToken($this->token)
        ->getJson('/api/v1/pwa/marketplace/favorites')
        ->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.id', $jersey->id);

    $this->withToken($this->token)
        ->postJson('/api/v1/pwa/marketplace/products/' . $jersey->id . '/favorite')
        ->assertOk()
        ->assertJsonPath('data.is_favorite', false);
});

test('marketplace categories expose catalog metadata in creation order', function (): void {
    $firstCategory = MarketplaceCategory::factory()->create([
        'tenant_id' => $this->tenant->id,
        'name' => 'Jersey',
    ]);
    $secondCategory = MarketplaceCategory::factory()->create([
        'tenant_id' => $this->tenant->id,
        'name' => 'Kaos & T-shirt',
    ]);

    expect($firstCategory->code)
        ->toBe('jersey')
        ->and($firstCategory->icon)
        ->toBe('fa-solid fa-shirt')
        ->and($firstCategory->name_id)
        ->toBe('Jersey')
        ->and($firstCategory->sort_order)
        ->toBe(1)
        ->and($secondCategory->code)
        ->toBe('kaos')
        ->and($secondCategory->sort_order)
        ->toBe(2);

    $this->withToken($this->token)
        ->getJson('/api/v1/pwa/marketplace/categories')
        ->assertOk()
        ->assertJsonPath('data.0.code', 'jersey')
        ->assertJsonPath('data.0.icon', 'fa-solid fa-shirt')
        ->assertJsonPath('data.1.code', 'kaos');
});

test('marketplace qris endpoint returns the tenant qris image', function (): void {
    MarketplaceQris::query()->create([
        'tenant_id' => $this->tenant->id,
        'photo_qris' => 'marketplace/qris/qris.webp',
    ]);

    $this->withToken($this->token)
        ->getJson('/api/v1/pwa/marketplace/qris')
        ->assertOk()
        ->assertJsonPath('data.photo_qris', fn (mixed $photo): bool => is_string($photo) && str_contains($photo, 'qris.webp'));
});

test('marketplace product API uses active variant price and returns variant photo', function (): void {
    Storage::fake('s3');
    Storage::disk('s3')->put('marketplace-products/product.webp', 'product');
    Storage::disk('s3')->put('marketplace-products/product-back.webp', 'product back');
    Storage::disk('s3')->put('marketplace-product-variants/jersey-merah.jpg', 'variant');
    Storage::disk('s3')->put('marketplace-product-variants/jersey-merah-side.jpg', 'variant side');
    Storage::disk('s3')->put('rich-editor/marketplace-products/size-chart.webp', 'size chart');
    $category = MarketplaceCategory::factory()->create(['tenant_id' => $this->tenant->id]);
    $product = MarketplaceProduct::factory()->create([
        'tenant_id' => $this->tenant->id,
        'marketplace_category_id' => $category->id,
        'price' => 300000,
        'image_paths' => [
            'marketplace-products/product.webp',
            'marketplace-products/product-back.webp',
        ],
        'description' => [
            'id' => '<p>Detail ukuran</p><p><img src="rich-editor/marketplace-products/size-chart.webp"></p>',
        ],
    ]);
    $variant = MarketplaceProductVariant::factory()->create([
        'tenant_id' => $this->tenant->id,
        'marketplace_product_id' => $product->id,
        'name' => 'Home Jersey',
        'image_paths' => [
            'marketplace-product-variants/jersey-merah.jpg',
            'marketplace-product-variants/jersey-merah-side.jpg',
        ],
    ]);
    $size = MarketplaceProductVariantSize::factory()->create([
        'tenant_id' => $this->tenant->id,
        'marketplace_product_variant_id' => $variant->id,
        'size' => 'M',
        'price' => 275000,
    ]);
    $fallbackSize = MarketplaceProductVariantSize::factory()->create([
        'tenant_id' => $this->tenant->id,
        'marketplace_product_variant_id' => $variant->id,
        'size' => 'L',
        'price' => null,
    ]);
    $cheaperProduct = MarketplaceProduct::factory()->create([
        'tenant_id' => $this->tenant->id,
        'marketplace_category_id' => $category->id,
        'price' => 300000,
    ]);
    MarketplaceProductVariant::factory()->create([
        'tenant_id' => $this->tenant->id,
        'marketplace_product_id' => $cheaperProduct->id,
        'name' => 'Away Jersey',
    ]);
    MarketplaceProductVariantSize::factory()->create([
        'tenant_id' => $this->tenant->id,
        'marketplace_product_variant_id' => $cheaperProduct->variants()->first()->id,
        'size' => 'S',
        'price' => 125000,
    ]);

    $response = $this->withToken($this->token)
        ->getJson('/api/v1/pwa/marketplace/products/' . $product->id)
        ->assertOk();

    expect((float) $response->json('data.price'))->toBe(300000.0)
        ->and($response->json('data.category.code'))->toBe('jersey')
        ->and($response->json('data.category.icon'))->toBe('fa-solid fa-shirt')
        ->and($response->json('data.variants.0.id'))->toBe($variant->id)
        ->and($response->json('data.variants.0.name'))->toBe('Home Jersey')
        ->and(collect($response->json('data.variants.0.sizes'))->firstWhere('id', $size->id)['id'])->toBe($size->id)
        ->and((float) collect($response->json('data.variants.0.sizes'))->firstWhere('id', $fallbackSize->id)['price'])->toBe(300000.0)
        ->and($response->json('data.image_path'))->toBe(url(Storage::disk('s3')->url('marketplace-products/product.webp')))
        ->and($response->json('data.image_paths'))->toBe([
            url(Storage::disk('s3')->url('marketplace-products/product.webp')),
            url(Storage::disk('s3')->url('marketplace-products/product-back.webp')),
        ])
        ->and($response->json('data.description.id'))->toContain(url(Storage::disk('s3')->url('rich-editor/marketplace-products/size-chart.webp')))
        ->and($response->json('data.variants.0.image_path'))->toBe(url(Storage::disk('s3')->url('marketplace-product-variants/jersey-merah.jpg')))
        ->and($response->json('data.variants.0.image_paths'))->toBe([
            url(Storage::disk('s3')->url('marketplace-product-variants/jersey-merah.jpg')),
            url(Storage::disk('s3')->url('marketplace-product-variants/jersey-merah-side.jpg')),
        ]);

    $listResponse = $this->withToken($this->token)
        ->getJson('/api/v1/pwa/marketplace/products?min_price=100000&max_price=300000&sort=price_asc')
        ->assertOk();

    expect($listResponse->json('data.0.id'))->toBe($cheaperProduct->id)
        ->and((float) $listResponse->json('data.0.price'))->toBe(300000.0);
});

test('cart merges identical items, validates stock and remains user scoped', function (): void {
    $category = MarketplaceCategory::factory()->create(['tenant_id' => $this->tenant->id]);
    $product = MarketplaceProduct::factory()->create([
        'tenant_id' => $this->tenant->id,
        'marketplace_category_id' => $category->id,
        'stock_quantity' => 3,
    ]);

    $first = $this->withToken($this->token)
        ->postJson('/api/v1/pwa/marketplace/cart/items', ['product_id' => $product->id, 'quantity' => 1])
        ->assertCreated()
        ->json('data');
    $this->withToken($this->token)
        ->postJson('/api/v1/pwa/marketplace/cart/items', ['product_id' => $product->id, 'quantity' => 2])
        ->assertCreated()
        ->assertJsonCount(1, 'data.items')
        ->assertJsonPath('data.items.0.quantity', 3);

    $itemId = $first['items'][0]['id'];
    $this->withToken($this->token)
        ->patchJson('/api/v1/pwa/marketplace/cart/items/' . $itemId, ['quantity' => 4])
        ->assertStatus(422)
        ->assertJsonPath('error_code', 'CART_OUT_OF_STOCK');

    $otherBuyer = User::factory()->asStudent()->create(['tenant_id' => $this->tenant->id]);
    $otherToken = $otherBuyer->createToken('marketplace-test-other')->plainTextToken;
    $this->app['auth']->forgetGuards();
    $this->withToken($otherToken)
        ->patchJson('/api/v1/pwa/marketplace/cart/items/' . $itemId, ['quantity' => 1])
        ->assertNotFound();

    expect($product->refresh()->stock_quantity)->toBe(3);
});

test('variant checkout snapshots variant data clears matching cart item and protects base purchase', function (): void {
    $category = MarketplaceCategory::factory()->create(['tenant_id' => $this->tenant->id]);
    $product = MarketplaceProduct::factory()->create([
        'tenant_id' => $this->tenant->id,
        'marketplace_category_id' => $category->id,
        'stock_quantity' => 99,
    ]);
    $variant = MarketplaceProductVariant::factory()->create([
        'tenant_id' => $this->tenant->id,
        'marketplace_product_id' => $product->id,
        'sku' => 'JERSEY-M',
        'name' => 'Home Jersey',
    ]);
    $size = MarketplaceProductVariantSize::factory()->create([
        'tenant_id' => $this->tenant->id,
        'marketplace_product_variant_id' => $variant->id,
        'size' => 'M',
        'price' => null,
        'stock_quantity' => 2,
    ]);

    $this->withToken($this->token)
        ->postJson('/api/v1/pwa/marketplace/cart/items', ['product_id' => $product->id, 'quantity' => 1])
        ->assertStatus(422)
        ->assertJsonPath('error_code', 'VARIANT_REQUIRED');

    $this->withToken($this->token)
        ->postJson('/api/v1/pwa/marketplace/cart/items', ['product_id' => $product->id, 'variant_id' => $variant->id, 'variant_size_id' => $size->id, 'quantity' => 1])
        ->assertCreated();

    $order = $this->withToken($this->token)
        ->postJson('/api/v1/pwa/marketplace/orders', ['use_cart' => true])
        ->assertCreated()
        ->json('data');

    expect($order['order_items'][0]['marketplace_product_variant_id'])->toBe($variant->id)
        ->and((float) $order['order_items'][0]['unit_price_snapshot'])->toBe(250000.0)
        ->and($order['order_items'][0]['variant_name_snapshot'])->toBe('Home Jersey')
        ->and($order['order_items'][0]['size_snapshot'])->toBe('M')
        ->and($size->refresh()->stock_quantity)->toBe(1);

    $this->withToken($this->token)
        ->getJson('/api/v1/pwa/marketplace/cart')
        ->assertOk()
        ->assertJsonCount(0, 'data.items');
});

test('marketplace order list and detail return product image URLs', function (): void {
    Storage::fake('s3');
    $category = MarketplaceCategory::factory()->create(['tenant_id' => $this->tenant->id]);
    $product = MarketplaceProduct::factory()->create([
        'tenant_id' => $this->tenant->id,
        'marketplace_category_id' => $category->id,
        'stock_quantity' => 5,
        'image_path' => 'marketplace-products/order-product.webp',
    ]);
    $variant = MarketplaceProductVariant::factory()->create([
        'tenant_id' => $this->tenant->id,
        'marketplace_product_id' => $product->id,
        'image_path' => 'marketplace-product-variants/order-variant.webp',
    ]);
    $variantSize = MarketplaceProductVariantSize::factory()->create([
        'tenant_id' => $this->tenant->id,
        'marketplace_product_variant_id' => $variant->id,
        'stock_quantity' => 2,
    ]);

    $order = $this->withToken($this->token)
        ->postJson('/api/v1/pwa/marketplace/orders', [
            'items' => [[
                'product_id' => $product->id,
                'variant_id' => $variant->id,
                'variant_size_id' => $variantSize->id,
                'quantity' => 1,
            ]],
        ])
        ->assertCreated()
        ->json('data');

    $productUrl = url(Storage::disk('s3')->url($product->image_path));
    $variantUrl = url(Storage::disk('s3')->url($variant->image_path));

    $this->withToken($this->token)
        ->getJson('/api/v1/pwa/marketplace/orders')
        ->assertOk()
        ->assertJsonPath('data.0.order_items.0.product.image_path', $productUrl)
        ->assertJsonPath('data.0.order_items.0.variant.image_path', $variantUrl);

    $this->withToken($this->token)
        ->getJson('/api/v1/pwa/marketplace/orders/' . $order['id'])
        ->assertOk()
        ->assertJsonPath('data.order_items.0.product.image_path', $productUrl)
        ->assertJsonPath('data.order_items.0.variant.image_path', $variantUrl);
});
