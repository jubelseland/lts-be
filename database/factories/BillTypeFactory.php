<?php

namespace Database\Factories;

use App\Models\BillType;
use App\Models\Tenant;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<BillType> */
class BillTypeFactory extends Factory
{
    protected $model = BillType::class;

    public function definition(): array
    {
        return ['tenant_id' => Tenant::factory(), 'name' => 'Academic Fee', 'code' => fake()->unique()->bothify('FEE-###'), 'default_amount' => 500000, 'billing_cycle' => 'four_monthly', 'description' => null, 'is_active' => true];
    }
}
