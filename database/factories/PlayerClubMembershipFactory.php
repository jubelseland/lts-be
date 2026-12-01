<?php

namespace Database\Factories;

use App\Models\Club;
use App\Models\Player;
use App\Models\PlayerClubMembership;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<PlayerClubMembership>
 */
class PlayerClubMembershipFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'player_id' => Player::factory(),
            'club_id' => Club::factory(),
            'started_at' => fake()->dateTimeBetween('-4 years', '-2 years')->format('Y-m-d'),
            'ended_at' => fake()->dateTimeBetween('-1 year', 'now')->format('Y-m-d'),
            'notes' => null,
        ];
    }
}
