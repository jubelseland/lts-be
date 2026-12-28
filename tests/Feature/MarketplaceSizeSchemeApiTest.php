<?php

use App\Enums\MarketplaceCategoryType;
use App\Models\MarketplaceCategory;
use App\Models\MarketplaceProduct;
use App\Models\MarketplaceProductSize;
use App\Models\MarketplaceProductVariant;
use App\Models\MarketplaceProductVariantSize;
use App\Models\Tenant;
use App\Models\User;

beforeEach(function (): void {
    $this->seed();
    $this->tenant = Tenant::query()->where('slug', 'development')->firstOrFail();
    $this->buyer = User::factory()->asStudent()->create(['tenant_id' => $this->tenant->id]);
    $this->token = $this->buyer->createToken('marketplace-size-scheme-test')->plainTextToken;

    $this->category = fn (MarketplaceCategoryType $type): MarketplaceCategory => MarketplaceCategory::factory()
        ->ofType($type)
        ->create(['tenant_id' => $this->tenant->id]);
    $this->product = fn (MarketplaceCategory $category, string $name = 'Produk'): MarketplaceProduct => MarketplaceProduct::factory()->create([
        'tenant_id' => $this->tenant->id,
        'marketplace_category_id' => $category->id,
        'name' => $name,
        'price' => 150000,
    ]);
    $this->productSize = fn (MarketplaceProduct $product, string $size, int $stock = 5): MarketplaceProductSize => MarketplaceProductSize::factory()->create([
        'tenant_id' => $this->tenant->id,
        'marketplace_product_id' => $product->id,
        'size' => $size,
        'stock_quantity' => $stock,
    ]);
});

test('categories tell the client which size list each category uses', function (): void {
    ($this->category)(MarketplaceCategoryType::Jersey);
    ($this->category)(MarketplaceCategoryType::Sepatu);
    ($this->category)(MarketplaceCategoryType::Bola);
    ($this->category)(MarketplaceCategoryType::Merchandise);

    $categories = collect($this->withToken($this->token)
        ->getJson('/api/v1/pwa/marketplace/categories')
        ->assertOk()
        ->json('data'))
        ->pluck('size_scheme', 'code')
        ->all();

    expect($categories)->toBe([
        'jersey' => 'apparel',
        'sepatu' => 'shoe',
        'bola' => 'ball',
        'merchandise' => 'one_size',
    ]);
});

test('product detail returns sizes in catalog order with readable labels', function (): void {
    $ball = ($this->product)(($this->category)(MarketplaceCategoryType::Bola), 'Bola Latihan');
    ($this->productSize)($ball, '5');
    ($this->productSize)($ball, '3');

    $response = $this->withToken($this->token)
        ->getJson('/api/v1/pwa/marketplace/products/' . $ball->id)
        ->assertOk();

    expect($response->json('data.category.size_scheme'))->toBe('ball')
        ->and(collect($response->json('data.sizes'))->map(fn (array $size): array => [$size['size'], $size['size_label']])->all())
        ->toBe([['3', 'Size 3'], ['5', 'Size 5']]);
});

test('variant sizes in the catalog list carry labels and numeric order', function (): void {
    $shoe = ($this->product)(($this->category)(MarketplaceCategoryType::Sepatu), 'Sepatu Junior');
    $variant = MarketplaceProductVariant::factory()->create([
        'tenant_id' => $this->tenant->id,
        'marketplace_product_id' => $shoe->id,
        'name' => 'Hitam',
    ]);

    foreach (['42', '38', '40'] as $size) {
        MarketplaceProductVariantSize::factory()->create([
            'tenant_id' => $this->tenant->id,
            'marketplace_product_variant_id' => $variant->id,
            'size' => $size,
        ]);
    }

    $sizes = $this->withToken($this->token)
        ->getJson('/api/v1/pwa/marketplace/products')
        ->assertOk()
        ->json('data.0.variants.0.sizes');

    expect(array_column($sizes, 'size'))->toBe(['38', '40', '42'])
        ->and(array_column($sizes, 'size_label'))->toBe(['38', '40', '42']);
});

test('cart and order items label the chosen size', function (): void {
    $merchandise = ($this->product)(($this->category)(MarketplaceCategoryType::Merchandise), 'Topi Akademi');
    $size = ($this->productSize)($merchandise, 'ALL_SIZE', 3);

    $this->withToken($this->token)
        ->postJson('/api/v1/pwa/marketplace/cart/items', [
            'product_id' => $merchandise->id,
            'product_size_id' => $size->id,
            'quantity' => 1,
        ])
        ->assertCreated()
        ->assertJsonPath('data.items.0.product_size.size_label', 'All Size')
        ->assertJsonPath('data.items.0.product.sizes.0.size_label', 'All Size');

    $orderId = $this->withToken($this->token)
        ->postJson('/api/v1/pwa/marketplace/orders', ['use_cart' => true])
        ->assertCreated()
        ->assertJsonPath('data.order_items.0.product_size.size_label', 'All Size')
        ->json('data.id');

    $this->withToken($this->token)
        ->getJson('/api/v1/pwa/marketplace/orders/' . $orderId)
        ->assertOk()
        ->assertJsonPath('data.order_items.0.product.category.size_scheme', 'one_size')
        ->assertJsonPath('data.order_items.0.product_size.size_label', 'All Size')
        ->assertJsonPath('data.order_items.0.size_snapshot', 'ALL_SIZE');
});

test('in stock filter ignores stock that only exists in inactive variants or inactive sizes', function (): void {
    $jersey = ($this->category)(MarketplaceCategoryType::Jersey);
    $inactiveVariantOnly = ($this->product)($jersey, 'Jersey Varian Nonaktif');
    $inactiveVariantOnly->update(['stock_quantity' => 0]);
    $variant = MarketplaceProductVariant::factory()->create([
        'tenant_id' => $this->tenant->id,
        'marketplace_product_id' => $inactiveVariantOnly->id,
        'is_active' => false,
    ]);
    MarketplaceProductVariantSize::factory()->create([
        'tenant_id' => $this->tenant->id,
        'marketplace_product_variant_id' => $variant->id,
        'size' => 'M',
        'stock_quantity' => 8,
    ]);
    $baseStockWithInactiveSize = ($this->product)($jersey, 'Jersey Stok Dasar');
    $baseStockWithInactiveSize->update(['stock_quantity' => 4]);
    MarketplaceProductSize::factory()->create([
        'tenant_id' => $this->tenant->id,
        'marketplace_product_id' => $baseStockWithInactiveSize->id,
        'size' => 'L',
        'stock_quantity' => 0,
        'is_active' => false,
    ]);

    $ids = collect($this->withToken($this->token)
        ->getJson('/api/v1/pwa/marketplace/products?in_stock=1')
        ->assertOk()
        ->json('data'))
        ->pluck('id')
        ->all();

    expect($ids)->toBe([$baseStockWithInactiveSize->id]);
});
