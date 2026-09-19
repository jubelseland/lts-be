<?php

namespace Database\Factories;

use App\Models\CoachProfile;
use App\Models\CoachSquadAssignment;
use App\Models\Squad;
use App\Models\Tenant;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<CoachSquadAssignment> */
class CoachSquadAssignmentFactory extends Factory
{
    protected $model = CoachSquadAssignment::class;

    public function definition(): array
    {
        return ['tenant_id' => Tenant::factory(), 'coach_profile_id' => CoachProfile::factory(), 'squad_id' => Squad::factory(), 'assignment_type' => CoachSquadAssignment::TYPE_HEAD, 'starts_at' => now()->toDateString(), 'ends_at' => null, 'is_active' => true];
    }

    public function head(): static
    {
        return $this->state(['assignment_type' => 'head']);
    }
}
