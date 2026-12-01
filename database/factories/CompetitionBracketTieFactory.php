<?php

namespace Database\Factories;

use App\Models\CompetitionBracket;
use App\Models\CompetitionBracketTie;
use App\Models\CompetitionEntry;
use App\Models\CompetitionRound;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<CompetitionBracketTie>
 */
class CompetitionBracketTieFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'competition_bracket_id' => CompetitionBracket::factory(),
            'competition_round_id' => CompetitionRound::factory(),
            'tie_number' => fake()->unique()->numberBetween(1, 64),
            'sort_order' => 1,
            'home_entry_id' => CompetitionEntry::factory(),
            'away_entry_id' => CompetitionEntry::factory(),
            'home_bye' => false,
            'away_bye' => false,
        ];
    }
}
