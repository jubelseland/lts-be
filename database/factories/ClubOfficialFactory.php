<?php

namespace Database\Factories;

use App\Models\Club;
use App\Models\ClubOfficial;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<ClubOfficial>
 */
class ClubOfficialFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'club_id' => Club::factory(),
            'name' => fake()->name(),
            'position' => fake()->randomElement(['Manajer', 'Pelatih', 'Administrasi']),
            'email' => fake()->safeEmail(),
            'phone' => fake()->numerify('+6281#########'),
            'started_at' => null,
            'ended_at' => null,
            'notes' => null,
        ];
    }
}
