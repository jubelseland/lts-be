<?php

namespace Database\Factories;

use App\Models\CompetitionCategory;
use App\Models\CompetitionEntry;
use App\Models\CompetitionStandingOverride;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<CompetitionStandingOverride>
 */
class CompetitionStandingOverrideFactory extends Factory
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
            'competition_group_id' => null,
            'competition_entry_id' => CompetitionEntry::factory(),
            'position' => 1,
        ];
    }
}
