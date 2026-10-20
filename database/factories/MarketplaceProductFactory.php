<?php

namespace Database\Factories;

use App\Models\MarketplaceCategory;
use App\Models\MarketplaceProduct;
use App\Models\Tenant;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<MarketplaceProduct> */
class MarketplaceProductFactory extends Factory
{
    protected $model = MarketplaceProduct::class;

    public function definition(): array
    {
        return ['tenant_id' => Tenant::factory(), 'marketplace_category_id' => MarketplaceCategory::factory(), 'sort_order' => 0, 'name' => ['id' => 'Development Jersey', 'en' => 'Development Jersey'], 'description' => ['id' => null, 'en' => null], 'image_path' => null, 'price' => 250000, 'stock_quantity' => 10, 'is_active' => true];
    }
}
