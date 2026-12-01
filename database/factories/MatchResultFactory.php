<?php

namespace Database\Factories;

use App\Enums\MatchResultDecisionMethod;
use App\Enums\MatchResultStatus;
use App\Models\CompetitionMatch;
use App\Models\MatchResult;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<MatchResult>
 */
class MatchResultFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'competition_match_id' => CompetitionMatch::factory(),
            'status' => MatchResultStatus::Draft,
            'home_score' => fake()->numberBetween(0, 5),
            'away_score' => fake()->numberBetween(0, 5),
            'decision_method' => MatchResultDecisionMethod::RegularTime,
            'home_penalty_score' => null,
            'away_penalty_score' => null,
            'discrepancy_reason' => null,
            'notes' => null,
            'confirmed_at' => null,
            'confirmed_by_lts_user_id' => null,
            'reopened_at' => null,
            'reopened_by_lts_user_id' => null,
            'reopen_reason' => null,
        ];
    }

    public function draft(): static
    {
        return $this->state(fn (): array => [
            'status' => MatchResultStatus::Draft,
            'confirmed_at' => null,
            'confirmed_by_lts_user_id' => null,
        ]);
    }

    public function penalties(): static
    {
        return $this->state(fn (): array => [
            'home_score' => 1,
            'away_score' => 1,
            'decision_method' => MatchResultDecisionMethod::Penalties,
            'home_penalty_score' => 5,
            'away_penalty_score' => 4,
        ]);
    }
}
