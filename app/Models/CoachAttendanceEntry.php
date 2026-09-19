<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CoachAttendanceEntry extends Model
{
    use HasFactory;
    use HasUuids;

    protected $fillable = ['tenant_id', 'training_session_id', 'coach_profile_id', 'check_in_at', 'check_out_at', 'check_in_latitude', 'check_in_longitude', 'check_in_distance_meters', 'check_in_radius_snapshot', 'check_in_selfie_path', 'check_out_latitude', 'check_out_longitude', 'check_out_distance_meters', 'check_out_radius_snapshot', 'check_out_selfie_path', 'status', 'notes'];

    protected $casts = ['check_in_at' => 'datetime', 'check_out_at' => 'datetime', 'check_in_latitude' => 'decimal:7', 'check_in_longitude' => 'decimal:7', 'check_in_distance_meters' => 'decimal:2', 'check_in_radius_snapshot' => 'integer', 'check_out_latitude' => 'decimal:7', 'check_out_longitude' => 'decimal:7', 'check_out_distance_meters' => 'decimal:2', 'check_out_radius_snapshot' => 'integer'];

    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }

    public function trainingSession(): BelongsTo
    {
        return $this->belongsTo(TrainingSession::class);
    }

    public function coachProfile(): BelongsTo
    {
        return $this->belongsTo(CoachProfile::class);
    }
}
