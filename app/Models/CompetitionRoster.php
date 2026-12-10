<?php

namespace App\Models;

use App\Enums\CompetitionRosterStatus;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Validation\ValidationException;

/**
 * @property CompetitionRosterStatus $status
 * @property int|null $jersey_number
 * @property string $competition_entry_id
 * @property string $student_id
 * @property CarbonImmutable|null $reviewed_at
 * @property string|null $reviewed_by_lts_user_id
 * @property string|null $rejection_reason
 * @property CarbonImmutable|null $withdrawn_at
 * @property string|null $withdrawn_by_lts_user_id
 * @property string|null $withdrawal_reason
 * @property string|null $verification_notes
 * @property-read CompetitionEntry $entry
 * @property-read Student $student
 */
class CompetitionRoster extends Model
{
    /** @use HasFactory<\Database\Factories\CompetitionRosterFactory> */
    use HasFactory;

    use HasUuids;

    protected bool $lifecycleTransitionAuthorized = false;

    protected $fillable = ['competition_entry_id', 'student_id', 'jersey_number'];

    protected function casts(): array
    {
        return [
            'status' => CompetitionRosterStatus::class,
            'jersey_number' => 'integer',
            'reviewed_at' => 'immutable_datetime',
            'withdrawn_at' => 'immutable_datetime',
        ];
    }

    protected static function booted(): void
    {
        static::creating(function (CompetitionRoster $roster): void {
            $roster->status = CompetitionRosterStatus::Pending;
        });

        static::saving(function (CompetitionRoster $roster): void {
            if ($roster->exists && $roster->isDirty('status')) {
                $currentStatus = CompetitionRosterStatus::from($roster->getRawOriginal('status'));

                if (! $roster->lifecycleTransitionAuthorized || ! $currentStatus->canTransitionTo($roster->status)) {
                    throw ValidationException::withMessages(['status' => 'Perubahan status roster harus melalui alur resmi.']);
                }

                $roster->lifecycleTransitionAuthorized = false;
            }

            if ($roster->jersey_number !== null && ($roster->jersey_number < 1 || $roster->jersey_number > 99)) {
                throw ValidationException::withMessages(['jersey_number' => 'Nomor punggung harus antara 1 dan 99.']);
            }
        });
    }

    public function authorizeLifecycleTransition(): void
    {
        $this->lifecycleTransitionAuthorized = true;
    }

    /** @param Builder<self> $query
     * @return Builder<self>
     */
    public function scopeVerified(Builder $query): Builder
    {
        return $query->where('status', CompetitionRosterStatus::Verified);
    }

    /** @param Builder<self> $query
     * @return Builder<self>
     */
    public function scopeNonterminal(Builder $query): Builder
    {
        return $query->whereIn('status', [CompetitionRosterStatus::Pending, CompetitionRosterStatus::Verified]);
    }

    /** @return BelongsTo<CompetitionEntry, $this> */
    public function entry(): BelongsTo
    {
        return $this->belongsTo(CompetitionEntry::class, 'competition_entry_id');
    }

    /** @return BelongsTo<Student, $this> */
    public function student(): BelongsTo
    {
        return $this->belongsTo(Student::class);
    }

    public function studentName(): string
    {
        return $this->student?->name ?? '';
    }

    /** @return BelongsTo<LtsUser, $this> */
    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(LtsUser::class, 'reviewed_by_lts_user_id');
    }

    /** @return BelongsTo<LtsUser, $this> */
    public function withdrawer(): BelongsTo
    {
        return $this->belongsTo(LtsUser::class, 'withdrawn_by_lts_user_id');
    }

    /** @return HasMany<MatchLineup, $this> */
    public function matchLineups(): HasMany
    {
        return $this->hasMany(MatchLineup::class, 'competition_roster_id');
    }

    public function delete(): ?bool
    {
        throw ValidationException::withMessages(['roster' => 'Riwayat roster tidak dapat dihapus. Gunakan status penarikan untuk mempertahankan jejak audit.']);
    }
}
