<?php

namespace Database\Factories;

use App\Enums\CompetitionTemplateFormat;
use App\Enums\CompetitionType;
use App\Models\Competition;
use App\Models\CompetitionAgeGroup;
use App\Models\CompetitionCategory;
use App\Models\CompetitionTemplate;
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
            $this->fillTournamentRequirements($category);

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

    /**
     * A CUP category must carry a template and a team limit, so default them unless a test chose its own.
     */
    private function fillTournamentRequirements(CompetitionCategory $category): void
    {
        if ($category->competition_template_id !== null || $category->team_limit !== null) {
            return;
        }

        $type = Competition::query()->whereKey($category->competition_id)->value('type');
        $typeValue = $type instanceof CompetitionType ? $type->value : $type;

        if ($typeValue !== CompetitionType::Tournament->value) {
            return;
        }

        $category->competition_template_id = CompetitionTemplate::query()->firstOrCreate(
            ['key' => CompetitionTemplate::CUP_SINGLE_MATCH],
            ['name' => 'CUP Satu Pertandingan', 'format' => CompetitionTemplateFormat::SingleMatch, 'description' => 'Knockout satu pertandingan.', 'is_active' => true],
        )->getKey();
        $category->team_limit = 16;
    }
}
