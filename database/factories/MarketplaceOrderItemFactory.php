<?php

namespace Database\Factories;

use App\Models\MarketplaceOrder;
use App\Models\MarketplaceOrderItem;
use App\Models\MarketplaceProduct;
use App\Models\Tenant;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<MarketplaceOrderItem> */
class MarketplaceOrderItemFactory extends Factory
{
    protected $model = MarketplaceOrderItem::class;

    public function definition(): array
    {
        return ['tenant_id' => Tenant::factory(), 'marketplace_order_id' => MarketplaceOrder::factory(), 'marketplace_product_id' => MarketplaceProduct::factory(), 'marketplace_product_variant_id' => null, 'marketplace_product_variant_size_id' => null, 'marketplace_product_size_id' => null, 'product_name_snapshot' => ['id' => 'Development Jersey', 'en' => 'Development Jersey'], 'variant_name_snapshot' => null, 'size_snapshot' => null, 'unit_price_snapshot' => 250000, 'quantity' => 1, 'created_at' => now()];
    }
}
