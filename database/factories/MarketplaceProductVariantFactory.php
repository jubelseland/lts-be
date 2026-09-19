<?php

namespace Database\Factories;

use App\Models\MarketplaceProduct;
use App\Models\MarketplaceProductVariant;
use App\Models\Tenant;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<MarketplaceProductVariant> */
class MarketplaceProductVariantFactory extends Factory
{
    protected $model = MarketplaceProductVariant::class;

    public function definition(): array
    {
        return [
            'tenant_id' => Tenant::factory(),
            'marketplace_product_id' => MarketplaceProduct::factory(),
            'name' => fake()->words(2, true),
            'image_path' => null,
            'is_active' => true,
        ];
    }
}
