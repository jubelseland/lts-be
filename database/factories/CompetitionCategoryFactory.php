<?php

namespace Database\Factories;

use App\Models\Competition;
use App\Models\CompetitionAgeGroup;
use App\Models\CompetitionCategory;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<CompetitionCategory>
 */
class CompetitionCategoryFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'competition_id' => Competition::factory(),
            'competition_age_group_id' => CompetitionAgeGroup::factory(),
            'name' => null,
            'code' => null,
            'slug' => null,
            'sort_order' => 0,
            'is_active' => true,
            'notes' => null,
        ];
    }

    public function configure(): static
    {
        return $this->afterMaking(function (CompetitionCategory $category): void {
            if (! preg_match('/\bU[\s-]*(\d{1,2})\b|\b(?:usia|umur)\s*(\d{1,2})\b/i', (string) $category->name, $matches)) {
                return;
            }

            $age = (int) ($matches[1] ?? $matches[2] ?? 0);

            if ($age < 1 || $age > 99) {
                return;
            }

            $ageGroup = CompetitionAgeGroup::query()->firstOrCreate(
                ['age' => $age],
                ['name' => $category->name, 'is_active' => true],
            );

            $category->competition_age_group_id = $ageGroup->getKey();
        });
    }
}
