<?php

namespace Database\Factories;

use App\Models\Club;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Club>
 */
class ClubFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'tenant_id' => null,
            'name' => fake()->company() . ' Football Club',
            'slug' => null,
            'short_name' => null,
            'contact_email' => fake()->safeEmail(),
            'contact_phone' => fake()->numerify('+6281#########'),
            'address_line' => null,
            'province_code' => null,
            'regency_code' => null,
            'district_code' => null,
            'village_code' => null,
            'postal_code' => null,
            'lts_zone_id' => null,
            'is_active' => true,
        ];
    }
}
