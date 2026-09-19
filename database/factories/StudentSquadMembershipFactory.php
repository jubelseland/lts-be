<?php

namespace Database\Factories;

use App\Models\Squad;
use App\Models\Student;
use App\Models\StudentSquadMembership;
use App\Models\Tenant;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<StudentSquadMembership> */
class StudentSquadMembershipFactory extends Factory
{
    protected $model = StudentSquadMembership::class;

    public function definition(): array
    {
        return ['tenant_id' => Tenant::factory(), 'student_id' => Student::factory(), 'squad_id' => Squad::factory(), 'starts_at' => now()->toDateString(), 'ends_at' => null, 'status' => 'active', 'source' => 'manual', 'notes' => null];
    }

    public function ended(): static
    {
        return $this->state(['ends_at' => now()->subDay()->toDateString(), 'status' => 'ended']);
    }
}
