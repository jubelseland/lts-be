<?php

namespace Database\Factories;

use App\Models\EcosystemPartner;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<EcosystemPartner>
 */
class EcosystemPartnerFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'name' => fake()->company(),
            'alt_text' => null,
            'is_active' => true,
            'starts_at' => null,
            'ends_at' => null,
            'sort_order' => 0,
        ];
    }
}
