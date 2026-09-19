<?php

namespace Database\Factories;

use App\Models\Employee;
use App\Models\EmployeeAttendanceEntry;
use App\Models\Tenant;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<EmployeeAttendanceEntry> */
class EmployeeAttendanceEntryFactory extends Factory
{
    protected $model = EmployeeAttendanceEntry::class;

    public function definition(): array
    {
        return ['tenant_id' => Tenant::factory(), 'employee_id' => Employee::factory(), 'attendance_date' => now()->toDateString(), 'status' => 'present', 'check_in_at' => now(), 'check_out_at' => null, 'check_in_latitude' => null, 'check_in_longitude' => null, 'check_out_latitude' => null, 'check_out_longitude' => null, 'check_in_distance_meters' => null, 'check_out_distance_meters' => null, 'check_in_radius_snapshot' => null, 'check_out_radius_snapshot' => null, 'check_in_selfie_path' => null, 'check_out_selfie_path' => null, 'notes' => null];
    }
}
