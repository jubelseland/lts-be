<?php

namespace Database\Factories;

use App\Models\Tenant;
use App\Models\Tournament;
use App\Models\TournamentMatch;
use App\Models\TournamentTeam;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<TournamentMatch> */
class TournamentMatchFactory extends Factory
{
    protected $model = TournamentMatch::class;

    public function definition(): array
    {
        return ['tenant_id' => Tenant::factory(), 'tournament_id' => Tournament::factory(), 'tournament_team_id' => TournamentTeam::factory(), 'opponent' => 'Development Opponent', 'match_date' => now()->addMonth(), 'location' => 'Development Stadium', 'score_for' => null, 'score_against' => null, 'result' => null, 'notes' => null];
    }
}
