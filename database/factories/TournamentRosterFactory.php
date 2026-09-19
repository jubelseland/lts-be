<?php

namespace Database\Factories;

use App\Models\Student;
use App\Models\Tenant;
use App\Models\TournamentRoster;
use App\Models\TournamentTeam;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<TournamentRoster> */
class TournamentRosterFactory extends Factory
{
    protected $model = TournamentRoster::class;

    public function definition(): array
    {
        return ['tenant_id' => Tenant::factory(), 'tournament_team_id' => TournamentTeam::factory(), 'student_id' => Student::factory(), 'jersey_number' => fake()->numberBetween(1, 99), 'position' => 'midfielder', 'assigned_by' => User::factory(), 'assigned_at' => now(), 'notes' => null];
    }
}
