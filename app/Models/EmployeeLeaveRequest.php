<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class EmployeeLeaveRequest extends Model
{
    use HasFactory;
    use HasUuids;

    public const TYPE_PERMISSION = 'permission';

    public const TYPE_SICK = 'sick';

    public const TYPE_ANNUAL_LEAVE = 'annual_leave';

    protected $fillable = ['tenant_id', 'employee_id', 'leave_type', 'start_date', 'end_date', 'reason', 'attachment_path', 'status', 'reviewed_by', 'reviewed_at', 'review_notes'];

    protected $attributes = ['leave_type' => self::TYPE_PERMISSION];

    protected $casts = ['start_date' => 'date', 'end_date' => 'date', 'reviewed_at' => 'datetime'];

    /** @return list<string> */
    public static function types(): array
    {
        return [
            self::TYPE_PERMISSION,
            self::TYPE_SICK,
            self::TYPE_ANNUAL_LEAVE,
        ];
    }

    /** @return array<string, string> */
    public static function typeOptions(): array
    {
        return [
            self::TYPE_PERMISSION => 'Izin',
            self::TYPE_SICK => 'Sakit',
            self::TYPE_ANNUAL_LEAVE => 'Cuti',
        ];
    }

    public static function typeLabel(?string $type): string
    {
        return self::typeOptions()[$type ?? self::TYPE_PERMISSION] ?? 'Izin';
    }

    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }

    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class);
    }

    public function reviewedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewed_by');
    }
}
