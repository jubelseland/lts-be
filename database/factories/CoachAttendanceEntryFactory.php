<?php

namespace Database\Factories;

use App\Models\CoachAttendanceEntry;
use App\Models\CoachProfile;
use App\Models\Tenant;
use App\Models\TrainingSession;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<CoachAttendanceEntry> */
class CoachAttendanceEntryFactory extends Factory
{
    protected $model = CoachAttendanceEntry::class;

    public function definition(): array
    {
        return ['tenant_id' => Tenant::factory(), 'training_session_id' => TrainingSession::factory(), 'coach_profile_id' => CoachProfile::factory(), 'check_in_at' => now(), 'check_out_at' => null, 'check_in_latitude' => null, 'check_in_longitude' => null, 'check_in_distance_meters' => null, 'check_in_radius_snapshot' => null, 'check_in_selfie_path' => null, 'check_out_latitude' => null, 'check_out_longitude' => null, 'check_out_distance_meters' => null, 'check_out_radius_snapshot' => null, 'check_out_selfie_path' => null, 'status' => 'present', 'notes' => null];
    }
}
