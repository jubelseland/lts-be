<?php

namespace Database\Factories;

use App\Models\Student;
use App\Models\StudentLeaveRequest;
use App\Models\Tenant;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<StudentLeaveRequest> */
class StudentLeaveRequestFactory extends Factory
{
    protected $model = StudentLeaveRequest::class;

    public function definition(): array
    {
        return ['tenant_id' => Tenant::factory(), 'student_id' => Student::factory(), 'start_date' => now()->addDay()->toDateString(), 'end_date' => now()->addDays(2)->toDateString(), 'reason' => fake()->sentence(), 'attachment_path' => null, 'status' => 'submitted', 'coach_reviewed_by' => null, 'coach_reviewed_at' => null, 'coach_review_notes' => null, 'admin_reviewed_by' => null, 'admin_reviewed_at' => null, 'admin_review_notes' => null, 'auto_approve_at' => null, 'approval_source' => null];
    }

    public function coachApproved(): static
    {
        return $this->state(['status' => 'coach_approved', 'auto_approve_at' => null]);
    }

    public function approved(): static
    {
        return $this->state(['status' => 'approved', 'approval_source' => 'admin']);
    }

    public function rejected(): static
    {
        return $this->state(['status' => 'rejected']);
    }
}
