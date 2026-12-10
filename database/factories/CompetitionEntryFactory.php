<?php

namespace Database\Factories;

use App\Models\AgeClass;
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
        return [
            'competition_category_id' => CompetitionCategory::factory(),
            'tenant_id' => Tenant::factory(),
            'tournament_team_id' => fn (array $attributes): string => (string) TournamentTeam::factory()
                ->create([
                    'tenant_id' => $attributes['tenant_id'],
                    'age_class_id' => $this->ageClassIdMatchingCategory($attributes),
                ])
                ->getKey(),
            'display_name' => fake()->words(2, true),
            'admin_notes' => null,
        ];
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    private function ageClassIdMatchingCategory(array $attributes): ?string
    {
        $age = CompetitionCategory::query()
            ->with('ageGroup')
            ->find($attributes['competition_category_id'])
            ?->ageGroup
            ?->age;

        if ($age === null) {
            return null;
        }

        return (string) AgeClass::query()->firstOrCreate(
            ['tenant_id' => $attributes['tenant_id'], 'age' => $age],
            ['code' => 'U' . $age, 'name' => 'Under ' . $age, 'is_active' => true],
        )->getKey();
    }
}
