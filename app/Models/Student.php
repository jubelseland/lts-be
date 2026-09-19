<?php

namespace App\Models;

use App\Support\StudentPhotoStorage;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\DB;
use LogicException;

class Student extends Model
{
    public const NATIONALITY_WNI = 'wni';

    public const NATIONALITY_WNA = 'wna';

    use HasFactory;
    use HasUuids;

    protected $fillable = ['tenant_id', 'user_id', 'nik', 'nationality', 'nisn', 'name', 'birth_date', 'birth_place', 'religion', 'gender', 'address', 'phone', 'photo_path', 'join_date', 'registration_status', 'registration_submitted_at', 'registration_reviewed_at', 'registration_reviewed_by', 'registration_notes', 'player_status'];

    protected $casts = ['birth_date' => 'date', 'join_date' => 'date', 'registration_submitted_at' => 'datetime', 'registration_reviewed_at' => 'datetime'];

    /** @return array<string, string> */
    public static function nationalityOptions(): array
    {
        return [
            self::NATIONALITY_WNI => 'WNI',
            self::NATIONALITY_WNA => 'WNA',
        ];
    }

    public static function nationalityLabel(?string $nationality): ?string
    {
        return $nationality === null ? null : (self::nationalityOptions()[$nationality] ?? $nationality);
    }

    protected ?string $oldPhotoPathPendingDeletion = null;

    protected static function booted(): void
    {
        static::updating(function (Student $student): void {
            if ($student->isDirty('photo_path')) {
                $student->oldPhotoPathPendingDeletion = $student->getRawOriginal('photo_path');
            }
        });

        static::updated(function (Student $student): void {
            StudentPhotoStorage::delete($student->oldPhotoPathPendingDeletion);
        });

        static::deleted(function (Student $student): void {
            StudentPhotoStorage::delete($student->getRawOriginal('photo_path'));
        });
    }

    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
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

        $user = $this->user_id !== null ? $this->user : null;

        return DB::transaction(function () use ($user): ?bool {
            $deleted = parent::delete();

            if ($deleted && $user instanceof User) {
                $user->deleteIfNoProfilesRemain();
            }

            return $deleted;
        });
    }

    public function hasRelatedRecords(): bool
    {
        return $this->relatedRecordCounts() !== [];
    }

    /** @return array<string, int> */
    public function relatedRecordCounts(): array
    {
        $counts = [
            'keanggotaan tim' => $this->squadMemberships()->count(),
            'data kehadiran' => $this->attendanceEntries()->count(),
            'pengajuan izin' => $this->leaveRequests()->count(),
            'laporan pemain' => $this->reports()->count(),
            'prestasi' => $this->achievements()->count(),
            'tagihan keuangan' => $this->financeBills()->count(),
            'penyesuaian biaya' => $this->feeOverrides()->count(),
            'beasiswa' => $this->scholarships()->count(),
            'data cedera' => $this->injuries()->count(),
            'roster turnamen' => $this->tournamentRosters()->count(),
        ];

        return array_filter($counts, static fn (int $count): bool => $count > 0);
    }

    public function deletionRestrictionMessage(): string
    {
        $relatedRecords = $this->relatedRecordSummary();

        return "Ada data terkait siswa: {$relatedRecords}. Data tidak dapat dihapus; nonaktifkan siswa.";
    }

    public function relatedRecordSummary(): string
    {
        $parts = [];

        foreach ($this->relatedRecordCounts() as $label => $count) {
            $parts[] = "{$label} ({$count})";
        }

        return implode(', ', $parts);
    }

    public function registrationReviewedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'registration_reviewed_by');
    }

    public function guardians(): HasMany
    {
        return $this->hasMany(StudentGuardian::class);
    }

    public function documents(): HasMany
    {
        return $this->hasMany(StudentDocument::class);
    }

    public function squadMemberships(): HasMany
    {
        return $this->hasMany(StudentSquadMembership::class);
    }

    public function attendanceEntries(): HasMany
    {
        return $this->hasMany(StudentAttendanceEntry::class);
    }

    public function leaveRequests(): HasMany
    {
        return $this->hasMany(StudentLeaveRequest::class);
    }

    public function reports(): HasMany
    {
        return $this->hasMany(PlayerReport::class);
    }

    public function achievements(): HasMany
    {
        return $this->hasMany(PlayerAchievement::class);
    }

    public function financeBills(): HasMany
    {
        return $this->hasMany(FinanceBill::class);
    }

    public function feeOverrides(): HasMany
    {
        return $this->hasMany(StudentFeeOverride::class);
    }

    public function scholarships(): HasMany
    {
        return $this->hasMany(StudentScholarship::class);
    }

    public function injuries(): HasMany
    {
        return $this->hasMany(Injury::class);
    }

    public function tournamentRosters(): HasMany
    {
        return $this->hasMany(TournamentRoster::class);
    }
}
