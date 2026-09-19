<?php

namespace Database\Factories;

use App\Models\PlayerReport;
use App\Models\Student;
use App\Models\Tenant;
use App\Models\TrainingPeriod;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<PlayerReport> */
class PlayerReportFactory extends Factory
{
    protected $model = PlayerReport::class;

    public function definition(): array
    {
        return ['tenant_id' => Tenant::factory(), 'student_id' => Student::factory(), 'training_period_id' => TrainingPeriod::factory(), 'average_score' => fake()->randomFloat(2, 0, 100), 'file_path' => 'students/reports/report.pdf', 'original_name' => 'report.pdf', 'mime_type' => 'application/pdf', 'file_size' => 2048, 'uploaded_by' => User::factory()];
    }
}
