<?php

namespace Database\Factories;

use App\Models\Injury;
use App\Models\Student;
use App\Models\Tenant;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<Injury> */
class InjuryFactory extends Factory
{
    protected $model = Injury::class;

    public function definition(): array
    {
        return ['tenant_id' => Tenant::factory(), 'student_id' => Student::factory(), 'category' => 'Cedera kaki', 'detail' => 'Kaki terasa sakit setelah latihan.', 'image_path' => null, 'status' => 'pending', 'reviewed_by' => null, 'reviewed_at' => null, 'review_note' => null];
    }
}
