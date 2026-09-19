<?php

namespace Database\Factories;

use App\Models\Student;
use App\Models\StudentAttendanceEntry;
use App\Models\Tenant;
use App\Models\TrainingSession;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<StudentAttendanceEntry> */
class StudentAttendanceEntryFactory extends Factory
{
    protected $model = StudentAttendanceEntry::class;

    public function definition(): array
    {
        return ['tenant_id' => Tenant::factory(), 'training_session_id' => TrainingSession::factory(), 'student_id' => Student::factory(), 'status' => 'hadir', 'source' => 'manual', 'checked_at' => now(), 'recorded_by' => User::factory(), 'notes' => null];
    }
}
