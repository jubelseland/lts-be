<?php

namespace Database\Factories;

use App\Models\MarketplaceCart;
use App\Models\Tenant;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<MarketplaceCart> */
class MarketplaceCartFactory extends Factory
{
    protected $model = MarketplaceCart::class;

    public function definition(): array
    {
        return [
            'tenant_id' => Tenant::factory(),
            'user_id' => User::factory(),
            'status' => 'active',
        ];
    }
}
