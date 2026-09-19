<?php

namespace Database\Factories;

use App\Models\MarketplaceFavorite;
use App\Models\MarketplaceProduct;
use App\Models\Tenant;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<MarketplaceFavorite> */
class MarketplaceFavoriteFactory extends Factory
{
    protected $model = MarketplaceFavorite::class;

    public function definition(): array
    {
        return [
            'tenant_id' => Tenant::factory(),
            'user_id' => User::factory(),
            'marketplace_product_id' => MarketplaceProduct::factory(),
        ];
    }
}
