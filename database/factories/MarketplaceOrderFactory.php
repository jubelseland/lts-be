<?php

namespace Database\Factories;

use App\Models\MarketplaceOrder;
use App\Models\Tenant;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<MarketplaceOrder> */
class MarketplaceOrderFactory extends Factory
{
    protected $model = MarketplaceOrder::class;

    public function definition(): array
    {
        return ['tenant_id' => Tenant::factory(), 'order_number' => 'TRXID' . now()->format('ymd') . strtoupper(fake()->unique()->bothify('?#?#?')), 'buyer_user_id' => User::factory(), 'status' => 'pending', 'payment_method' => null, 'sale_note' => null, 'completed_by' => null, 'completed_at' => null, 'cancelled_at' => null];
    }
}
