<?php

namespace Database\Factories;

use App\Models\Squad;
use App\Models\Tenant;
use App\Models\TrainingPeriod;
use App\Models\TrainingSession;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<TrainingSession> */
class TrainingSessionFactory extends Factory
{
    protected $model = TrainingSession::class;

    public function definition(): array
    {
        return ['tenant_id' => Tenant::factory(), 'schedule_template_id' => null, 'training_period_id' => TrainingPeriod::factory(), 'squad_id' => Squad::factory(), 'tournament_team_id' => null, 'coach_profile_id' => null, 'session_date' => now()->toDateString(), 'start_time' => '16:00', 'end_time' => '18:00', 'location' => 'Main Field', 'training_focus' => 'Technical', 'training_focus_description' => null, 'status' => 'scheduled', 'attendance_opened_at' => null, 'attendance_opened_by' => null, 'attendance_closed_at' => null, 'notes' => null];
    }

    public function forTournamentTeam(): static
    {
        return $this->state(['training_period_id' => null, 'squad_id' => null, 'tournament_team_id' => TournamentTeamFactory::new()]);
    }
}
