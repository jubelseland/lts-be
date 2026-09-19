<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class StudentAttendanceEntry extends Model
{
    use HasFactory;
    use HasUuids;

    public const SOURCE_QR = 'qr';

    public const SOURCE_MANUAL = 'manual';

    /** @return list<string> */
    public static function statuses(): array
    {
        return ['hadir', 'terlambat', 'izin', 'sakit', 'alpa'];
    }

    protected $fillable = ['tenant_id', 'training_session_id', 'student_id', 'status', 'source', 'checked_at', 'recorded_by', 'notes'];

    protected $casts = ['checked_at' => 'datetime'];

    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }

    public function trainingSession(): BelongsTo
    {
        return $this->belongsTo(TrainingSession::class);
    }

    public function student(): BelongsTo
    {
        return $this->belongsTo(Student::class);
    }

    public function recordedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'recorded_by');
    }
}
