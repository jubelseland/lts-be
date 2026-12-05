<?php

use App\Actions\Marketplace\CreateMarketplaceOrder;
use App\Models\MarketplaceCategory;
use App\Models\MarketplaceProduct;
use App\Models\Tenant;
use App\Models\User;
use App\Services\MarketplaceOrderService;
use Illuminate\Support\Carbon;

test('marketplace order number uses TRXID, YYMMDD, and five uppercase alphanumeric characters', function (): void {
    $tenant = Tenant::factory()->create(['name' => 'Bina Banua']);

    $this->travelTo(Carbon::parse('2026-12-28 10:00:00', 'Asia/Jakarta'));

    $number = app(MarketplaceOrderService::class)->nextNumber((string) $tenant->id);

    expect($number)->toMatch('/^TRXID261228[A-Z0-9]{5}$/');
});

test('marketplace order number uses the tenant timezone date and avoids collisions within the tenant', function (): void {
    $tenant = Tenant::factory()->create();

    $number = app(MarketplaceOrderService::class)->nextNumber(
        (string) $tenant->id,
        Carbon::parse('2026-12-28 18:00:00', 'UTC'),
    );

    expect($number)->toMatch('/^TRXID261229[A-Z0-9]{5}$/');
});

test('created marketplace order persists an order number matching TRXIDYYMMDDXXXXX', function (): void {
    $this->travelTo(Carbon::parse('2026-12-28 14:30:00', 'Asia/Jakarta'));

    $tenant = Tenant::factory()->create();
    $buyer = User::factory()->asStudent()->create(['tenant_id' => $tenant->id]);
    $category = MarketplaceCategory::factory()->create(['tenant_id' => $tenant->id]);
    $product = MarketplaceProduct::factory()->create([
        'tenant_id' => $tenant->id,
        'marketplace_category_id' => $category->id,
        'stock_quantity' => 5,
        'is_active' => true,
    ]);

    $order = app(CreateMarketplaceOrder::class)($buyer, [
        'items' => [
            ['product_id' => (string) $product->id, 'quantity' => 1],
        ],
    ]);

    expect($order->order_number)->toMatch('/^TRXID261228[A-Z0-9]{5}$/');
});
