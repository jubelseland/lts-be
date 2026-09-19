<?php

namespace Database\Factories;

use App\Models\Tenant;
use App\Models\Tournament;
use App\Models\TournamentTeam;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<TournamentTeam> */
class TournamentTeamFactory extends Factory
{
    protected $model = TournamentTeam::class;

    public function definition(): array
    {
        return ['tenant_id' => Tenant::factory(), 'tournament_id' => Tournament::factory(), 'name' => 'SSB Development Team', 'squad_id' => null];
    }
}
