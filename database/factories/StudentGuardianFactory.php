<?php

namespace Database\Factories;

use App\Models\Student;
use App\Models\StudentGuardian;
use App\Models\Tenant;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<StudentGuardian> */
class StudentGuardianFactory extends Factory
{
    protected $model = StudentGuardian::class;

    public function definition(): array
    {
        return ['tenant_id' => Tenant::factory(), 'student_id' => Student::factory(), 'name' => fake()->name(), 'relation' => fake()->randomElement(['father', 'mother', 'guardian']), 'occupation' => fake()->jobTitle(), 'phone' => fake()->unique()->numerify('+6281#########'), 'email' => fake()->safeEmail(), 'address' => fake()->address(), 'is_primary_contact' => true, 'is_emergency_contact' => true, 'notes' => null];
    }
}
