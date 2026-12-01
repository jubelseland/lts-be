<?php

namespace Database\Factories;

use App\Models\CompetitionCategory;
use App\Models\CompetitionGroup;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<CompetitionGroup>
 */
class CompetitionGroupFactory extends Factory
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
            'name' => fake()->unique()->bothify('Group ##'),
            'sort_order' => 0,
            'max_entries' => null,
        ];
    }
}
