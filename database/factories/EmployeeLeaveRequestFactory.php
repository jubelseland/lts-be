<?php

namespace Database\Factories;

use App\Models\Employee;
use App\Models\EmployeeLeaveRequest;
use App\Models\Tenant;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<EmployeeLeaveRequest> */
class EmployeeLeaveRequestFactory extends Factory
{
    protected $model = EmployeeLeaveRequest::class;

    public function definition(): array
    {
        return ['tenant_id' => Tenant::factory(), 'employee_id' => Employee::factory(), 'start_date' => now()->addDay()->toDateString(), 'end_date' => now()->addDays(2)->toDateString(), 'reason' => fake()->sentence(), 'attachment_path' => null, 'status' => 'submitted', 'reviewed_by' => null, 'reviewed_at' => null, 'review_notes' => null];
    }
}
