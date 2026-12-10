<?php

namespace Database\Factories;

use App\Enums\CompetitionStatus;
use App\Enums\CompetitionType;
use App\Models\Competition;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Competition>
 */
class CompetitionFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'name' => fake()->words(3, true),
            'slug' => null,
            'type' => CompetitionType::Tournament,
            'status' => CompetitionStatus::Draft,
            'season_label' => fake()->year() . '/' . fake()->year(),
            'starts_on' => null,
            'ends_on' => null,
            'lts_region_id' => null,
            'lts_zone_id' => null,
            'description' => null,
        ];
    }
}
