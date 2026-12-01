<?php

namespace Database\Factories;

use App\Models\Banner;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Banner>
 */
class BannerFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'title' => fake()->sentence(4), 'subtitle' => fake()->optional()->sentence(),
            'alt_text' => fake()->sentence(4), 'cta_label' => null, 'cta_url' => null,
            'is_active' => true, 'starts_at' => null, 'ends_at' => null, 'sort_order' => 0,
        ];
    }
}
