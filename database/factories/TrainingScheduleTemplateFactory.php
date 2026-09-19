<?php

namespace Database\Factories;

use App\Models\Squad;
use App\Models\Tenant;
use App\Models\TrainingPeriod;
use App\Models\TrainingScheduleTemplate;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<TrainingScheduleTemplate> */
class TrainingScheduleTemplateFactory extends Factory
{
    protected $model = TrainingScheduleTemplate::class;

    public function definition(): array
    {
        return ['tenant_id' => Tenant::factory(), 'training_period_id' => TrainingPeriod::factory(), 'squad_id' => Squad::factory(), 'tournament_team_id' => null, 'coach_profile_id' => null, 'day_of_week' => fake()->numberBetween(1, 7), 'start_time' => '16:00', 'end_time' => '18:00', 'starts_on' => now()->toDateString(), 'ends_on' => now()->addMonths(3)->toDateString(), 'location' => 'Main Field', 'training_focus' => 'Technical', 'training_focus_description' => null, 'is_active' => true];
    }

    public function forTournamentTeam(): static
    {
        return $this->state(['training_period_id' => null, 'squad_id' => null, 'tournament_team_id' => TournamentTeamFactory::new()]);
    }
}
