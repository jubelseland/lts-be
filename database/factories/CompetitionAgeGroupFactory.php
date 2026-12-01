<?php

namespace Database\Factories;

use App\Models\CompetitionAgeGroup;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<CompetitionAgeGroup>
 */
class CompetitionAgeGroupFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $age = fake()->numberBetween(1, 99);

        while (CompetitionAgeGroup::query()->where('age', $age)->exists()) {
            $age = fake()->numberBetween(1, 99);
        }

        return [
            'name' => 'U' . $age,
            'age' => $age,
            'is_active' => true,
        ];
    }
}
