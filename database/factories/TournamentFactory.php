<?php

namespace Database\Factories;

use App\Models\Tenant;
use App\Models\Tournament;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<Tournament> */
class TournamentFactory extends Factory
{
    protected $model = Tournament::class;

    public function definition(): array
    {
        return ['tenant_id' => Tenant::factory(), 'name' => fake()->company() . ' Cup', 'age_class_id' => null, 'location' => 'Development Stadium', 'start_date' => now()->addMonth()->toDateString(), 'end_date' => now()->addMonth()->addDays(2)->toDateString(), 'status' => 'upcoming', 'notes' => null];
    }
}
