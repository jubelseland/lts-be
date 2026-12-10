<?php

namespace Database\Factories;

use App\Models\Venue;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Venue>
 */
class VenueFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'name' => fake()->company() . ' Lapangan',
            'address_line' => null,
            'province_code' => null,
            'regency_code' => null,
            'district_code' => null,
            'village_code' => null,
            'postal_code' => null,
            'latitude' => null,
            'longitude' => null,
            'notes' => null,
            'is_active' => true,
        ];
    }
}
