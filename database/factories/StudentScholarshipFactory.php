<?php

namespace Database\Factories;

use App\Models\Scholarship;
use App\Models\Student;
use App\Models\StudentScholarship;
use App\Models\Tenant;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<StudentScholarship> */
class StudentScholarshipFactory extends Factory
{
    protected $model = StudentScholarship::class;

    public function definition(): array
    {
        return ['tenant_id' => Tenant::factory(), 'student_id' => Student::factory(), 'scholarship_id' => Scholarship::factory(), 'starts_on' => now()->startOfYear()->toDateString(), 'ends_on' => null, 'is_active' => true, 'notes' => null];
    }
}
