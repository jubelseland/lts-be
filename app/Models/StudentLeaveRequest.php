<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Validation\ValidationException;

class StudentLeaveRequest extends Model
{
    use HasFactory;
    use HasUuids;

    protected $fillable = ['tenant_id', 'student_id', 'start_date', 'end_date', 'reason', 'attachment_path', 'status', 'coach_reviewed_by', 'coach_reviewed_at', 'coach_review_notes', 'admin_reviewed_by', 'admin_reviewed_at', 'admin_review_notes', 'auto_approve_at', 'approval_source'];

    protected $casts = ['start_date' => 'date', 'end_date' => 'date', 'coach_reviewed_at' => 'datetime', 'admin_reviewed_at' => 'datetime', 'auto_approve_at' => 'datetime'];

    protected static function booted(): void
    {
        static::updating(function (StudentLeaveRequest $leave): void {
            if ($leave->isDirty('student_id')) {
                throw ValidationException::withMessages([
                    'student_id' => 'Siswa pada izin tidak dapat diubah.',
                ]);
            }

            if ($leave->isDirty('tenant_id')) {
                throw ValidationException::withMessages([
                    'tenant_id' => 'Organisasi pada izin tidak dapat diubah.',
                ]);
            }
        });
    }

    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }

    public function student(): BelongsTo
    {
        return $this->belongsTo(Student::class);
    }

    public function coachReviewedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'coach_reviewed_by');
    }

    public function adminReviewedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'admin_reviewed_by');
    }
}
