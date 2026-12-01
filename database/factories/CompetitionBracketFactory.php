<?php

namespace Database\Factories;

use App\Enums\CompetitionBracketStatus;
use App\Models\CompetitionBracket;
use App\Models\CompetitionCategory;
use App\Models\CompetitionTemplate;
use App\Models\LtsUser;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<CompetitionBracket>
 */
class CompetitionBracketFactory extends Factory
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
            'competition_template_id' => CompetitionTemplate::factory(),
            'status' => CompetitionBracketStatus::Generated,
            'generated_by_lts_user_id' => LtsUser::factory(),
            'generated_at' => now(),
        ];
    }
}
