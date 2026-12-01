<?php

namespace Database\Factories;

use App\Enums\CompetitionMatchSlotSource;
use App\Enums\CompetitionMatchStatus;
use App\Models\CompetitionCategory;
use App\Models\CompetitionEntry;
use App\Models\CompetitionGroup;
use App\Models\CompetitionMatch;
use App\Models\CompetitionRound;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<CompetitionMatch>
 */
class CompetitionMatchFactory extends Factory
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
            'competition_round_id' => null,
            'match_number' => fake()->unique()->numberBetween(1, 1000),
            'home_source_type' => CompetitionMatchSlotSource::Direct,
            'home_entry_id' => CompetitionEntry::factory(),
            'home_source_match_id' => null,
            'away_source_type' => CompetitionMatchSlotSource::Direct,
            'away_entry_id' => CompetitionEntry::factory(),
            'away_source_match_id' => null,
            'status' => CompetitionMatchStatus::Draft,
            'kickoff_at' => null,
            'venue_id' => null,
            'matchday' => null,
            'notes' => null,
            'status_reason' => null,
        ];
    }

    public function forCategory(CompetitionCategory $category): static
    {
        return $this->state(fn (): array => ['competition_category_id' => $category->getKey()]);
    }

    public function withDirectEntries(CompetitionEntry $home, CompetitionEntry $away): static
    {
        return $this->state(fn (): array => [
            'home_source_type' => CompetitionMatchSlotSource::Direct,
            'home_entry_id' => $home->getKey(),
            'home_source_match_id' => null,
            'away_source_type' => CompetitionMatchSlotSource::Direct,
            'away_entry_id' => $away->getKey(),
            'away_source_match_id' => null,
        ]);
    }

    public function inGroup(CompetitionGroup $group): static
    {
        return $this->state(fn (): array => [
            'competition_category_id' => $group->competition_category_id,
            'competition_group_id' => $group->getKey(),
            'competition_round_id' => null,
        ]);
    }

    public function inRound(CompetitionRound $round): static
    {
        return $this->state(fn (): array => [
            'competition_category_id' => $round->competition_category_id,
            'competition_group_id' => null,
            'competition_round_id' => $round->getKey(),
        ]);
    }
}
