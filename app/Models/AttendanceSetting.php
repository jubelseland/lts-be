<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AttendanceSetting extends Model
{
    use HasFactory;
    use HasUuids;

    protected $fillable = ['tenant_id', 'latitude', 'longitude', 'work_start_time', 'late_tolerance_minutes', 'student_late_tolerance_minutes', 'radius_meters', 'require_selfie', 'is_active'];

    protected $attributes = ['work_start_time' => '07:00:00', 'late_tolerance_minutes' => 30, 'student_late_tolerance_minutes' => 0, 'radius_meters' => 100, 'require_selfie' => true, 'is_active' => true];

    protected $casts = ['latitude' => 'decimal:7', 'longitude' => 'decimal:7', 'late_tolerance_minutes' => 'integer', 'student_late_tolerance_minutes' => 'integer', 'radius_meters' => 'integer', 'require_selfie' => 'boolean', 'is_active' => 'boolean'];

    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }
}
