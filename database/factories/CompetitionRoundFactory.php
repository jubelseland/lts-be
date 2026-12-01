<?php

namespace Database\Factories;

use App\Enums\CompetitionRoundKind;
use App\Models\CompetitionCategory;
use App\Models\CompetitionRound;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<CompetitionRound>
 */
class CompetitionRoundFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'competition_category_id' => CompetitionCategory::factory(),
            'name' => fake()->unique()->randomElement(['Quarter Final', 'Semi Final', 'Final']),
            'code' => null,
            'kind' => CompetitionRoundKind::Knockout,
            'sort_order' => 0,
            'expected_participants' => null,
        ];
    }
}
