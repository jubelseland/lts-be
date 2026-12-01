<?php

namespace Database\Factories;

use App\Models\CompetitionEntry;
use App\Models\CompetitionGroup;
use App\Models\CompetitionGroupEntry;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<CompetitionGroupEntry>
 */
class CompetitionGroupEntryFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'competition_group_id' => CompetitionGroup::factory(),
            'competition_entry_id' => CompetitionEntry::factory(),
            'seed_number' => null,
            'sort_order' => 0,
        ];
    }
}
