<?php

namespace Database\Factories;

use App\Models\MarketplaceProduct;
use App\Models\MarketplaceProductSize;
use App\Models\Tenant;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<MarketplaceProductSize>
 */
class MarketplaceProductSizeFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'tenant_id' => Tenant::factory(),
            'marketplace_product_id' => MarketplaceProduct::factory(),
            'size' => fake()->randomElement(['S', 'M', 'L', 'XL', 'ALL_SIZE']),
            'price' => null,
            'stock_quantity' => 10,
            'is_active' => true,
        ];
    }
}
