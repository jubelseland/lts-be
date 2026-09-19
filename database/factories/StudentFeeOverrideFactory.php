<?php

namespace Database\Factories;

use App\Models\BillType;
use App\Models\Student;
use App\Models\StudentFeeOverride;
use App\Models\Tenant;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<StudentFeeOverride> */
class StudentFeeOverrideFactory extends Factory
{
    protected $model = StudentFeeOverride::class;

    public function definition(): array
    {
        return ['tenant_id' => Tenant::factory(), 'student_id' => Student::factory(), 'bill_type_id' => BillType::factory(), 'amount' => 250000, 'starts_on' => null, 'ends_on' => null, 'is_active' => true];
    }
}
