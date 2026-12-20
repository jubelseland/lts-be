<?php

namespace Database\Factories;

use App\Models\FeaturedSsb;
use App\Models\Tenant;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<FeaturedSsb>
 */
class FeaturedSsbFactory extends Factory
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
            'is_active' => true,
            'starts_at' => null,
            'ends_at' => null,
            'sort_order' => 0,
        ];
    }
}
