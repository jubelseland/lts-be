<?php

namespace Database\Factories;

use App\Models\CompetitionCategory;
use App\Models\CompetitionEntry;
use App\Models\Tenant;
use App\Models\TournamentTeam;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<CompetitionEntry>
 */
class CompetitionEntryFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $tenant = Tenant::factory();

        return [
            'competition_category_id' => CompetitionCategory::factory(),
            'tenant_id' => $tenant,
            'tournament_team_id' => TournamentTeam::factory()->for($tenant),
            'display_name' => fake()->words(2, true),
            'admin_notes' => null,
        ];
    }
}
