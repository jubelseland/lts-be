<?php

namespace Database\Factories;

use App\Models\CompetitionEntry;
use App\Models\CompetitionMatch;
use App\Models\CompetitionRoster;
use App\Models\MatchPenaltyKick;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<MatchPenaltyKick>
 */
class MatchPenaltyKickFactory extends Factory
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
            'competition_entry_id' => CompetitionEntry::factory(),
            'competition_roster_id' => CompetitionRoster::factory(),
            'kick_number' => 1,
            'is_scored' => true,
            'created_by_lts_user_id' => null,
        ];
    }

    public function missed(): static
    {
        return $this->state(fn (): array => ['is_scored' => false]);
    }
}
