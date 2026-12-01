<?php

namespace Database\Factories;

use App\Enums\CompetitionRosterStatus;
use App\Models\CompetitionEntry;
use App\Models\CompetitionRoster;
use App\Models\Student;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<CompetitionRoster>
 */
class CompetitionRosterFactory extends Factory
{
    protected $model = CompetitionRoster::class;

    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'competition_entry_id' => CompetitionEntry::factory(),
            'student_id' => Student::factory(),
            'status' => CompetitionRosterStatus::Pending,
            'jersey_number' => fake()->optional()->numberBetween(1, 99),
        ];
    }
}
