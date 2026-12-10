<?php

namespace Database\Factories;

use App\Models\MarketplaceCart;
use App\Models\MarketplaceCartItem;
use App\Models\MarketplaceProduct;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<MarketplaceCartItem> */
class MarketplaceCartItemFactory extends Factory
{
    protected $model = MarketplaceCartItem::class;

    public function definition(): array
    {
        return [
            'marketplace_cart_id' => MarketplaceCart::factory(),
            'marketplace_product_id' => MarketplaceProduct::factory(),
            'marketplace_product_variant_id' => null,
            'marketplace_product_variant_size_id' => null,
            'marketplace_product_size_id' => null,
            'quantity' => 1,
        ];
    }
}
