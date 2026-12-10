<?php

namespace Database\Factories;

use App\Models\Sponsor;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Sponsor>
 */
class SponsorFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'name' => fake()->company(), 'website_url' => fake()->optional()->url(),
            'description' => fake()->optional()->sentence(), 'alt_text' => null,
            'is_active' => true, 'starts_at' => null, 'ends_at' => null, 'sort_order' => 0,
        ];
    }
}
