<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class EmployeeAttendanceEntry extends Model
{
    use HasFactory;
    use HasUuids;

    protected $fillable = ['tenant_id', 'employee_id', 'attendance_date', 'status', 'check_in_at', 'check_out_at', 'check_in_latitude', 'check_in_longitude', 'check_out_latitude', 'check_out_longitude', 'check_in_distance_meters', 'check_out_distance_meters', 'check_in_radius_snapshot', 'check_out_radius_snapshot', 'check_in_selfie_path', 'check_out_selfie_path', 'notes'];

    protected $attributes = ['status' => 'present'];

    protected $casts = ['attendance_date' => 'date', 'check_in_at' => 'datetime', 'check_out_at' => 'datetime', 'check_in_latitude' => 'decimal:7', 'check_in_longitude' => 'decimal:7', 'check_out_latitude' => 'decimal:7', 'check_out_longitude' => 'decimal:7', 'check_in_distance_meters' => 'decimal:2', 'check_out_distance_meters' => 'decimal:2', 'check_in_radius_snapshot' => 'integer', 'check_out_radius_snapshot' => 'integer'];

    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }

    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class);
    }
}
