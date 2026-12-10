<?php

namespace App\Models;

use App\Enums\CompetitionEntryStatus;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * @property CompetitionEntryStatus $status
 * @property string $competition_category_id
 * @property string $tenant_id
 * @property string $tournament_team_id
 * @property string $display_name
 * @property-read CompetitionCategory $category
 * @property-read TournamentTeam $tournamentTeam
 * @property CarbonInterface|null $submitted_at
 * @property CarbonInterface|null $reviewed_at
 * @property CarbonInterface|null $withdrawn_at
 * @property CarbonInterface|null $disqualified_at
 */
class CompetitionEntry extends Model
{
    /** @use HasFactory<\Database\Factories\CompetitionEntryFactory> */
    use HasFactory;

    use HasUuids;

    protected bool $lifecycleTransitionAuthorized = false;

    protected $fillable = [
        'competition_category_id', 'tenant_id', 'tournament_team_id', 'display_name', 'admin_notes',
    ];

    protected function casts(): array
    {
        return [
            'status' => CompetitionEntryStatus::class,
            'submitted_at' => 'immutable_datetime',
            'review_started_at' => 'immutable_datetime',
            'reviewed_at' => 'immutable_datetime',
            'withdrawn_at' => 'immutable_datetime',
            'disqualified_at' => 'immutable_datetime',
        ];
    }

    protected static function booted(): void
    {
        static::creating(function (CompetitionEntry $entry): void {
            $entry->status = CompetitionEntryStatus::Draft;
        });

        static::saving(function (CompetitionEntry $entry): void {
            if ($entry->exists && $entry->isDirty('status')) {
                $currentStatus = CompetitionEntryStatus::from($entry->getRawOriginal('status'));

                if (! $entry->lifecycleTransitionAuthorized || ! $currentStatus->canTransitionTo($entry->status)) {
                    throw ValidationException::withMessages(['status' => 'Perubahan status pendaftaran harus melalui alur resmi.']);
                }

                $entry->lifecycleTransitionAuthorized = false;
            }

            $entry->normalized_display_name = self::normalizeDisplayName($entry->display_name);

            if (blank($entry->display_name) || blank($entry->normalized_display_name)) {
                throw ValidationException::withMessages(['display_name' => 'Nama tim wajib diisi.']);
            }

            if ($entry->tenant_id === null || $entry->tournament_team_id === null
                || ! TournamentTeam::query()->whereKey($entry->tournament_team_id)->where('tenant_id', $entry->tenant_id)->exists()) {
                throw ValidationException::withMessages(['tournament_team_id' => 'Pendaftaran kompetisi harus terhubung ke Tim Kompetisi dari SSB yang sama.']);
            }
        });
    }

    public static function normalizeDisplayName(string $displayName): string
    {
        return Str::lower(Str::squish($displayName));
    }

    public function authorizeLifecycleTransition(): void
    {
        $this->lifecycleTransitionAuthorized = true;
    }

    /**
     * @param  Builder<self>  $query
     * @return Builder<self>
     */
    public function scopeApproved(Builder $query): Builder
    {
        return $query->where('status', CompetitionEntryStatus::Approved);
    }

    /** @return BelongsTo<CompetitionCategory, $this> */
    public function category(): BelongsTo
    {
        return $this->belongsTo(CompetitionCategory::class, 'competition_category_id');
    }

    /** @return Attribute<Competition, never> */
    protected function competition(): Attribute
    {
        return Attribute::get(fn (): Competition => $this->category->competition);
    }

    /** @return BelongsTo<TournamentTeam, $this> */
    public function tournamentTeam(): BelongsTo
    {
        return $this->belongsTo(TournamentTeam::class);
    }

    /** @return BelongsTo<Tenant, $this> */
    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }

    public function participantLabel(): string
    {
        if ($this->tournamentTeam !== null) {
            return filled($this->tenant?->name)
                ? $this->tournamentTeam->name . ' - ' . $this->tenant->name
                : $this->tournamentTeam->name;
        }

        return $this->tournamentTeam?->name ?? $this->display_name;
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

    /** @return BelongsTo<LtsUser, $this> */
    public function disqualifier(): BelongsTo
    {
        return $this->belongsTo(LtsUser::class, 'disqualified_by_lts_user_id');
    }

    /** @return HasMany<CompetitionRoster, $this> */
    public function rosters(): HasMany
    {
        return $this->hasMany(CompetitionRoster::class, 'competition_entry_id');
    }

    /** @return HasOne<CompetitionInvoice, $this> */
    public function invoice(): HasOne
    {
        return $this->hasOne(CompetitionInvoice::class, 'competition_entry_id');
    }

    /** @return HasMany<CompetitionMatch, $this> */
    public function homeMatches(): HasMany
    {
        return $this->hasMany(CompetitionMatch::class, 'home_entry_id');
    }

    /** @return HasMany<CompetitionMatch, $this> */
    public function awayMatches(): HasMany
    {
        return $this->hasMany(CompetitionMatch::class, 'away_entry_id');
    }

    /** @return HasOne<CompetitionGroupEntry, $this> */
    public function groupAssignment(): HasOne
    {
        return $this->hasOne(CompetitionGroupEntry::class, 'competition_entry_id');
    }

    public function delete(): ?bool
    {
        throw ValidationException::withMessages(['entry' => 'Pendaftaran tidak dapat dihapus. Ubah status atau simpan riwayatnya.']);
    }
}
