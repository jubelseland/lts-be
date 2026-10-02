<?php

namespace App\Models;

use App\Support\DocumentStorage;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PlayerReport extends Model
{
    /** @use HasFactory<\Database\Factories\PlayerReportFactory> */
    use HasFactory;

    use HasUuids;

    protected $fillable = ['tenant_id', 'student_id', 'training_period_id', 'average_score', 'file_path', 'original_name', 'mime_type', 'file_size', 'uploaded_by'];

    protected $casts = ['average_score' => 'decimal:2', 'file_size' => 'integer'];

    protected ?string $oldFilePathPendingDeletion = null;

    protected static function booted(): void
    {
        static::updating(function (PlayerReport $report): void {
            if ($report->isDirty('file_path')) {
                $report->oldFilePathPendingDeletion = $report->getRawOriginal('file_path');
            }
        });

        static::updated(function (PlayerReport $report): void {
            DocumentStorage::delete($report->oldFilePathPendingDeletion);
        });

        static::deleted(function (PlayerReport $report): void {
            DocumentStorage::delete($report->getRawOriginal('file_path'));
        });
    }

    /** @return BelongsTo<Tenant, $this> */
    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }

    /** @return BelongsTo<Student, $this> */
    public function student(): BelongsTo
    {
        return $this->belongsTo(Student::class);
    }

    /** @return BelongsTo<TrainingPeriod, $this> */
    public function trainingPeriod(): BelongsTo
    {
        return $this->belongsTo(TrainingPeriod::class);
    }

    /** @return BelongsTo<User, $this> */
    public function uploadedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'uploaded_by');
    }
}
