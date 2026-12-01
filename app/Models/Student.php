<?php

namespace App\Models;

use App\Models\Concerns\SyncsPhoneRegistry;
use App\Services\RecurringFinanceBillIssuer;
use App\Services\StudentCodeGenerator;
use App\Support\StudentPhotoStorage;
use Closure;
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
    use SyncsPhoneRegistry;

    protected $fillable = ['tenant_id', 'user_id', 'requested_squad_id', 'registration_consent_at', 'registration_consent_version', 'nik', 'nationality', 'nisn', 'name', 'birth_date', 'birth_place', 'religion', 'gender', 'address', 'phone', 'photo_path', 'join_date', 'registration_status', 'registration_submitted_at', 'registration_reviewed_at', 'registration_reviewed_by', 'registration_notes', 'player_status'];

    protected $casts = ['birth_date' => 'date', 'join_date' => 'date', 'registration_submitted_at' => 'datetime', 'registration_reviewed_at' => 'datetime', 'registration_consent_at' => 'immutable_datetime'];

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
        static::creating(function (Student $student): void {
            $student->student_code = app(StudentCodeGenerator::class)->generate((string) $student->tenant_id);
        });

        static::updating(function (Student $student): void {
            $originalAttributes = $student->getRawOriginal();
            $storedStudentCode = array_key_exists('student_code', $originalAttributes)
                ? $originalAttributes['student_code']
                : static::query()->whereKey($student->getKey())->value('student_code');

            $student->student_code = filled($storedStudentCode)
                ? $storedStudentCode
                : app(StudentCodeGenerator::class)->generate((string) $student->tenant_id);

            if ($student->isDirty('photo_path')) {
                $student->oldPhotoPathPendingDeletion = $student->getRawOriginal('photo_path');
            }
        });

        static::updated(function (Student $student): void {
            StudentPhotoStorage::delete($student->oldPhotoPathPendingDeletion);
        });

        static::saved(function (Student $student): void {
            if ($student->wasRecentlyCreated || $student->wasChanged(['user_id', 'registration_status', 'player_status'])) {
                $student->syncPwaAccountState();
            }

            if ($student->registration_status !== 'accepted' || $student->player_status !== 'active') {
                return;
            }

            if (! $student->wasRecentlyCreated && ! $student->wasChanged(['registration_status', 'player_status'])) {
                return;
            }

            DB::afterCommit(fn () => app(RecurringFinanceBillIssuer::class)->issueForTenant((string) $student->tenant_id));
        });

        static::deleted(function (Student $student): void {
            StudentPhotoStorage::delete($student->getRawOriginal('photo_path'));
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

    public function requestedSquad(): BelongsTo
    {
        return $this->belongsTo(Squad::class, 'requested_squad_id');
    }

    private function syncPwaAccountState(): void
    {
        if ($this->user_id === null) {
            return;
        }

        $user = User::query()->whereKey($this->user_id)->first();

        if (! $user instanceof User) {
            return;
        }

        $canLogin = $this->registration_status === 'accepted' && $this->player_status === 'active';

        if ($user->is_active !== $canLogin) {
            $user->forceFill(['is_active' => $canLogin])->saveQuietly();
        }

        if (! $canLogin) {
            $user->tokens()->delete();
        }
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
            'keanggotaan tim' => $this->relatedCount('squad_memberships_count', fn (): int => $this->squadMemberships()->count()),
            'data kehadiran' => $this->relatedCount('attendance_entries_count', fn (): int => $this->attendanceEntries()->count()),
            'pengajuan izin' => $this->relatedCount('leave_requests_count', fn (): int => $this->leaveRequests()->count()),
            'laporan pemain' => $this->relatedCount('reports_count', fn (): int => $this->reports()->count()),
            'prestasi' => $this->relatedCount('achievements_count', fn (): int => $this->achievements()->count()),
            'tagihan keuangan' => $this->relatedCount('finance_bills_count', fn (): int => $this->financeBills()->count()),
            'penyesuaian biaya' => $this->relatedCount('fee_overrides_count', fn (): int => $this->feeOverrides()->count()),
            'beasiswa' => $this->relatedCount('scholarships_count', fn (): int => $this->scholarships()->count()),
            'data cedera' => $this->relatedCount('injuries_count', fn (): int => $this->injuries()->count()),
            'roster turnamen' => $this->relatedCount('tournament_rosters_count', fn (): int => $this->tournamentRosters()->count()),
        ];

        return array_filter($counts, static fn (int $count): bool => $count > 0);
    }

    private function relatedCount(string $attribute, Closure $fallback): int
    {
        return array_key_exists($attribute, $this->getAttributes())
            ? (int) $this->getAttribute($attribute)
            : $fallback();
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
