<?php

namespace App\Models;

use App\Models\Concerns\SyncsPhoneRegistry;
use App\Services\EmployeeNumberService;
use App\Support\EmployeePhotoStorage;
use Closure;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Facades\DB;
use LogicException;

class Employee extends Model
{
    use HasFactory;
    use HasUuids;
    use SyncsPhoneRegistry;

    protected $fillable = ['tenant_id', 'user_id', 'employee_number', 'nik', 'ktp_number', 'kta_number', 'full_name', 'phone', 'address', 'birth_date', 'birth_place', 'gender', 'religion', 'join_date', 'employment_status', 'is_active', 'photo_path'];

    protected $casts = ['birth_date' => 'date', 'join_date' => 'date', 'is_active' => 'boolean'];

    protected ?string $oldPhotoPathPendingDeletion = null;

    protected static function booted(): void
    {
        static::creating(function (Employee $employee): void {
            if (! filled($employee->employee_number)) {
                $employee->employee_number = app(EmployeeNumberService::class)->nextNumber(
                    (string) $employee->tenant_id,
                );
            }
        });

        static::updating(function (Employee $employee): void {
            if ($employee->isDirty('photo_path')) {
                $employee->oldPhotoPathPendingDeletion = $employee->getRawOriginal('photo_path');
            }
        });

        static::updated(function (Employee $employee): void {
            EmployeePhotoStorage::delete($employee->oldPhotoPathPendingDeletion);
        });

        static::deleted(function (Employee $employee): void {
            EmployeePhotoStorage::delete($employee->getRawOriginal('photo_path'));
        });
    }

    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }

    /** @return BelongsTo<CanonicalIdentity, $this> */
    public function canonicalIdentity(): BelongsTo
    {
        return $this->belongsTo(CanonicalIdentity::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function delete(): ?bool
    {
        if ($this->hasRelatedRecords()) {
            throw new LogicException($this->deletionRestrictionMessage());
        }

        $coachProfile = $this->coachProfile;
        $user = $this->user_id !== null ? $this->user : null;

        return DB::transaction(function () use ($coachProfile, $user): ?bool {
            if ($coachProfile instanceof CoachProfile) {
                $coachProfile->delete();
            }

            $deleted = parent::delete();

            if ($deleted && $user instanceof User) {
                $user->deleteIfNoProfilesRemain();
            }

            return $deleted;
        });
    }

    public function coachProfile(): HasOne
    {
        return $this->hasOne(CoachProfile::class);
    }

    public function attendanceEntries(): HasMany
    {
        return $this->hasMany(EmployeeAttendanceEntry::class);
    }

    public function leaveRequests(): HasMany
    {
        return $this->hasMany(EmployeeLeaveRequest::class);
    }

    public function hasRelatedRecords(): bool
    {
        return $this->relatedRecordCounts() !== [];
    }

    /** @return array<string, int> */
    public function relatedRecordCounts(): array
    {
        $counts = [
            'data kehadiran official' => $this->relatedCount('attendance_entries_count', fn (): int => $this->attendanceEntries()->count()),
            'pengajuan izin official' => $this->relatedCount('leave_requests_count', fn (): int => $this->leaveRequests()->count()),
        ];
        $coachProfile = $this->coachProfile;

        if ($coachProfile instanceof CoachProfile) {
            $counts += [
                'penugasan tim pelatih' => $this->relatedCount('squad_assignments_count', fn (): int => $coachProfile->squadAssignments()->count(), $coachProfile),
                'template jadwal pelatih' => $this->relatedCount('schedule_templates_count', fn (): int => $coachProfile->scheduleTemplates()->count(), $coachProfile),
                'sesi latihan pelatih' => $this->relatedCount('training_sessions_count', fn (): int => $coachProfile->trainingSessions()->count(), $coachProfile),
                'data kehadiran pelatih' => $this->relatedCount('attendance_entries_count', fn (): int => $coachProfile->attendanceEntries()->count(), $coachProfile),
            ];
        }

        return array_filter($counts, static fn (int $count): bool => $count > 0);
    }

    private function relatedCount(string $attribute, Closure $fallback, ?Model $model = null): int
    {
        $model ??= $this;

        return array_key_exists($attribute, $model->getAttributes())
            ? (int) $model->getAttribute($attribute)
            : $fallback();
    }

    public function deletionRestrictionMessage(): string
    {
        $relatedRecords = $this->relatedRecordSummary();

        return "Ada data terkait Official atau Pelatih: {$relatedRecords}. Data tidak dapat dihapus; nonaktifkan Official/Pelatih.";
    }

    public function relatedRecordSummary(): string
    {
        $parts = [];

        foreach ($this->relatedRecordCounts() as $label => $count) {
            $parts[] = "{$label} ({$count})";
        }

        return implode(', ', $parts);
    }
}
