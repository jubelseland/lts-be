<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Validation\ValidationException;

class StudentFeeOverride extends Model
{
    use HasFactory;
    use HasUuids;

    protected $fillable = ['tenant_id', 'student_id', 'bill_type_id', 'amount', 'due_day', 'starts_on', 'ends_on', 'is_active'];

    protected $casts = ['amount' => 'decimal:2', 'due_day' => 'integer', 'starts_on' => 'date', 'ends_on' => 'date', 'is_active' => 'boolean'];

    protected static function booted(): void
    {
        static::saving(function (StudentFeeOverride $override): void {
            $maximumDueDay = $override->billType?->billing_cycle === 'weekly' ? 7 : 28;

            if ($override->due_day !== null && ($override->due_day < 1 || $override->due_day > $maximumDueDay)) {
                throw ValidationException::withMessages(['due_day' => "Tanggal jatuh tempo harus antara 1 dan {$maximumDueDay}."]);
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

    public function billType(): BelongsTo
    {
        return $this->belongsTo(BillType::class);
    }
}
