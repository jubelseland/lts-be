<?php

namespace Database\Factories;

use App\Models\CoachProfile;
use App\Models\Employee;
use App\Models\Tenant;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<CoachProfile> */
class CoachProfileFactory extends Factory
{
    protected $model = CoachProfile::class;

    public function definition(): array
    {
        return ['tenant_id' => Tenant::factory(), 'employee_id' => Employee::factory(), 'license_number' => fake()->bothify('LIC-####')];
    }
}
