<?php

use App\Filament\App\Resources\MarketplaceProducts\MarketplaceProductResource;
use App\Models\MarketplaceCategory;
use App\Models\MarketplaceProduct;
use App\Models\MarketplaceProductSize;
use App\Models\Tenant;
use App\Models\User;
use Filament\Schemas\Components\Section;
use Illuminate\Validation\ValidationException;

beforeEach(function (): void {
    $this->seed();
    $this->tenant = Tenant::query()->where('slug', 'development')->firstOrFail();
    $this->buyer = User::factory()->asStudent()->create(['tenant_id' => $this->tenant->id]);
    $this->token = $this->buyer->createToken('marketplace-main-size-test')->plainTextToken;
});

test('product API returns main sizes at data level and keeps variants separate', function (): void {
    $product = MarketplaceProduct::factory()->create([
        'tenant_id' => $this->tenant->id,
        'marketplace_category_id' => MarketplaceCategory::factory()->create(['tenant_id' => $this->tenant->id])->id,
        'price' => 250000,
    ]);
    $size = MarketplaceProductSize::factory()->create([
        'tenant_id' => $this->tenant->id,
        'marketplace_product_id' => $product->id,
        'size' => 'M',
        'price' => null,
        'stock_quantity' => 7,
    ]);

    $response = $this->withToken($this->token)
        ->getJson('/api/v1/pwa/marketplace/products/' . $product->id)
        ->assertOk();

    expect($response->json('data.sku'))->toBe($product->sku)
        ->and($response->json('data.sizes.0.id'))->toBe($size->id)
        ->and((float) $response->json('data.sizes.0.price'))->toBe(250000.0)
        ->and($response->json('data.sizes.0.stock_quantity'))->toBe(7)
        ->and($response->json('data.variants'))->toBe([]);
});

test('main product size can be purchased without a variant', function (): void {
    $product = MarketplaceProduct::factory()->create([
        'tenant_id' => $this->tenant->id,
        'marketplace_category_id' => MarketplaceCategory::factory()->create(['tenant_id' => $this->tenant->id])->id,
        'stock_quantity' => 99,
    ]);
    $size = MarketplaceProductSize::factory()->create([
        'tenant_id' => $this->tenant->id,
        'marketplace_product_id' => $product->id,
        'size' => 'ALL_SIZE',
        'stock_quantity' => 2,
    ]);

    $this->withToken($this->token)
        ->postJson('/api/v1/pwa/marketplace/cart/items', [
            'product_id' => $product->id,
            'product_size_id' => $size->id,
            'quantity' => 1,
        ])
        ->assertCreated();

    $order = $this->withToken($this->token)
        ->postJson('/api/v1/pwa/marketplace/orders', ['use_cart' => true])
        ->assertCreated()
        ->json('data');

    expect($order['order_items'][0]['marketplace_product_size_id'])->toBe($size->id)
        ->and($order['order_items'][0]['size_snapshot'])->toBe('ALL_SIZE')
        ->and($size->refresh()->stock_quantity)->toBe(1)
        ->and($this->withToken($this->token)
            ->getJson('/api/v1/pwa/marketplace/products/' . $product->id)
            ->json('data.stock_quantity'))->toBe(1);
});

test('all size cannot be combined with another main product size', function (): void {
    $product = MarketplaceProduct::factory()->create(['tenant_id' => $this->tenant->id]);

    MarketplaceProductSize::factory()->create([
        'tenant_id' => $this->tenant->id,
        'marketplace_product_id' => $product->id,
        'size' => 'ALL_SIZE',
    ]);

    expect(fn (): MarketplaceProductSize => MarketplaceProductSize::factory()->create([
        'tenant_id' => $this->tenant->id,
        'marketplace_product_id' => $product->id,
        'size' => 'M',
    ]))->toThrow(ValidationException::class);
});

test('product form has separate main sizes and an empty variant repeater', function (): void {
    $sections = array_values(array_filter(
        MarketplaceProductResource::formComponents(),
        fn (object $component): bool => $component instanceof Section,
    ));

    expect($sections)->toHaveCount(5)
        ->and(array_map(
            static fn (object $component): string => $component->getName(),
            MarketplaceProductResource::productSizeFormComponents(),
        ))
        ->toEqual(['size_selection', 'sizes']);
});
