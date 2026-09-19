<?php

namespace Database\Factories;

use App\Models\MarketplaceProductVariant;
use App\Models\MarketplaceProductVariantSize;
use App\Models\Tenant;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<MarketplaceProductVariantSize>
 */
class MarketplaceProductVariantSizeFactory extends Factory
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
            'marketplace_product_variant_id' => MarketplaceProductVariant::factory(),
            'size' => fake()->randomElement(['S', 'M', 'L', 'XL']),
            'price' => null,
            'stock_quantity' => 10,
            'is_active' => true,
        ];
    }
}
