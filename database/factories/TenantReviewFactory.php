<?php

namespace Database\Factories;

use App\Models\Tenant;
use App\Models\TenantReview;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<TenantReview>
 */
class TenantReviewFactory extends Factory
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
            'name' => fake()->optional()->name(),
            'rating' => fake()->numberBetween(1, 5),
            'comment' => fake()->sentence(),
            'ip_fingerprint' => hash('sha256', fake()->ipv4()),
        ];
    }
}
