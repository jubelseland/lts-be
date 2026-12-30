<?php

namespace App\Models;

use App\Services\ScholarshipBillDiscount;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class StudentScholarship extends Model
{
    use HasFactory;
    use HasUuids;

    protected $fillable = ['tenant_id', 'student_id', 'scholarship_id', 'starts_on', 'ends_on', 'is_active', 'notes'];

    protected $casts = ['starts_on' => 'date', 'ends_on' => 'date', 'is_active' => 'boolean'];

    protected static function booted(): void
    {
        static::saved(function (StudentScholarship $studentScholarship): void {
            app(ScholarshipBillDiscount::class)->adjustUnpaidBillsForStudents(
                (string) $studentScholarship->tenant_id,
                [(string) $studentScholarship->student_id, (string) $studentScholarship->getOriginal('student_id')],
            );
        });

        static::deleted(function (StudentScholarship $studentScholarship): void {
            app(ScholarshipBillDiscount::class)->adjustUnpaidBillsForStudents(
                (string) $studentScholarship->tenant_id,
                [(string) $studentScholarship->student_id],
            );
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

    public function scholarship(): BelongsTo
    {
        return $this->belongsTo(Scholarship::class);
    }
}
