<?php

namespace App\Models;

use App\Enums\CompetitionEntryStatus;
use App\Enums\CompetitionRosterStatus;
use App\Enums\CompetitionStatus;
use App\Enums\CompetitionType;
use App\Models\Concerns\ManagesRichEditorAttachments;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasManyThrough;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * @property CompetitionStatus $status
 * @property CarbonImmutable|null $starts_on
 * @property CarbonImmutable|null $ends_on
 * @property string $name
 * @property-read LtsRegion|null $region
 * @property-read LtsZone|null $zone
 */
class Competition extends Model
{
    /** @use HasFactory<\Database\Factories\CompetitionFactory> */
    use HasFactory;

    use HasUuids;
    use ManagesRichEditorAttachments;

    protected bool $lifecycleTransitionAuthorized = false;

    protected $fillable = [
        'name', 'slug', 'type', 'season_label', 'starts_on', 'ends_on', 'lts_region_id', 'lts_zone_id', 'description', 'is_featured',
    ];

    protected function casts(): array
    {
        return [
            'type' => CompetitionType::class,
            'status' => CompetitionStatus::class,
            'starts_on' => 'immutable_date',
            'ends_on' => 'immutable_date',
            'is_featured' => 'boolean',
        ];
    }

    protected static function booted(): void
    {
        static::creating(function (Competition $competition): void {
            $competition->status = CompetitionStatus::Draft;

            if (blank($competition->slug)) {
                $baseSlug = Str::slug($competition->name) ?: 'competition';
                $competition->slug = $baseSlug;
                $suffix = 2;

                while (static::query()->where('slug', $competition->slug)->exists()) {
                    $competition->slug = $baseSlug . '-' . $suffix++;
                }
            }
        });

        static::saved(function (Competition $competition): void {
            if ($competition->is_featured && ($competition->wasRecentlyCreated || $competition->wasChanged('is_featured'))) {
                static::query()
                    ->whereKeyNot($competition->getKey())
                    ->where('is_featured', true)
                    ->update(['is_featured' => false]);
            }
        });

        static::saving(function (Competition $competition): void {
            if (is_string($competition->description) && ! $competition->hasDescriptionContent()) {
                $competition->description = null;
            }

            if ($competition->exists && $competition->isDirty('slug')) {
                throw ValidationException::withMessages(['slug' => 'Slug kompetisi tidak dapat diubah setelah kompetisi dibuat.']);
            }

            if ($competition->starts_on && $competition->ends_on && $competition->ends_on->lt($competition->starts_on)) {
                throw ValidationException::withMessages(['ends_on' => 'Tanggal selesai harus sama atau setelah tanggal mulai.']);
            }

            if ($competition->exists && $competition->isDirty('status')) {
                $currentStatus = $competition->getRawOriginal('status');
                $targetStatus = $competition->status;

                if ($currentStatus && ! CompetitionStatus::from($currentStatus)->canTransitionTo($targetStatus)) {
                    throw ValidationException::withMessages(['status' => 'Perubahan status kompetisi tidak diperbolehkan.']);
                }

                if (! $competition->lifecycleTransitionAuthorized) {
                    throw ValidationException::withMessages(['status' => 'Perubahan status kompetisi harus melalui alur resmi.']);
                }

                $competition->lifecycleTransitionAuthorized = false;

                if ($currentStatus === CompetitionStatus::Registration->value && $targetStatus === CompetitionStatus::Active
                    && CompetitionEntry::query()
                        ->whereIn('status', [CompetitionEntryStatus::Submitted, CompetitionEntryStatus::UnderReview])
                        ->whereHas('category', fn (Builder $query): Builder => $query->where('competition_id', $competition->getKey()))
                        ->exists()) {
                    throw ValidationException::withMessages(['status' => 'Kompetisi tidak dapat dimulai selama ada pendaftaran yang menunggu peninjauan.']);
                }

                if ($currentStatus === CompetitionStatus::Registration->value && $targetStatus === CompetitionStatus::Active
                    && $competition->hasPendingRosterVerification()) {
                    throw ValidationException::withMessages(['status' => 'Kompetisi tidak dapat dimulai selama ada roster peserta yang menunggu verifikasi.']);
                }

                if ($currentStatus === CompetitionStatus::Registration->value && $targetStatus === CompetitionStatus::Active
                    && $competition->hasUnassignedApprovedEntriesInGroupedCategories()) {
                    throw ValidationException::withMessages(['status' => 'Kompetisi tidak dapat dimulai selama ada peserta disetujui dalam kategori bergrup yang belum ditetapkan.']);
                }

                if ($currentStatus === CompetitionStatus::Active->value && $targetStatus === CompetitionStatus::Completed
                    && $competition->hasMatchesWithoutConfirmedResults()) {
                    throw ValidationException::withMessages(['status' => 'Kompetisi tidak dapat diselesaikan selama masih ada pertandingan aktif tanpa hasil resmi terkonfirmasi.']);
                }
            }

            if ($competition->lts_zone_id !== null) {
                $zone = LtsZone::query()->find($competition->lts_zone_id);

                if (! $zone || $competition->lts_region_id === null || $zone->lts_region_id !== $competition->lts_region_id) {
                    throw ValidationException::withMessages(['lts_zone_id' => 'Zona harus berada dalam Wilayah LTS yang dipilih.']);
                }
            }
        });
    }

    /** @return BelongsTo<LtsRegion, $this> */
    public function region(): BelongsTo
    {
        return $this->belongsTo(LtsRegion::class, 'lts_region_id');
    }

    /** @return HasMany<CompetitionExpense, $this> */
    public function expenses(): HasMany
    {
        return $this->hasMany(CompetitionExpense::class);
    }

    /** @param Builder<self> $query
     * @return Builder<self>
     */
    public function scopePubliclyVisible(Builder $query): Builder
    {
        return $query->whereIn('status', [
            CompetitionStatus::Registration->value,
            CompetitionStatus::Active->value,
            CompetitionStatus::Completed->value,
            CompetitionStatus::Cancelled->value,
        ]);
    }

    public function authorizeLifecycleTransition(): void
    {
        $this->lifecycleTransitionAuthorized = true;
    }

    public function hasPendingRosterVerification(): bool
    {
        return CompetitionRoster::query()
            ->where('status', CompetitionRosterStatus::Pending)
            ->whereHas('entry', fn (Builder $entryQuery): Builder => $entryQuery
                ->where('status', CompetitionEntryStatus::Approved)
                ->whereHas('category', fn (Builder $categoryQuery): Builder => $categoryQuery->where('competition_id', $this->getKey())))
            ->exists();
    }

    public function hasUnassignedApprovedEntriesInGroupedCategories(): bool
    {
        return CompetitionEntry::query()
            ->approved()
            ->whereDoesntHave('groupAssignment')
            ->whereHas('category', fn (Builder $categoryQuery): Builder => $categoryQuery
                ->where('competition_id', $this->getKey())
                ->whereHas('groups'))
            ->exists();
    }

    public function hasMatchesWithoutConfirmedResults(): bool
    {
        return CompetitionMatch::query()
            ->where('status', '!=', 'cancelled')
            ->whereHas('category', fn (Builder $query): Builder => $query->where('competition_id', $this->getKey()))
            ->where(function (Builder $query): void {
                $query->where('status', '!=', 'completed')
                    ->orWhereDoesntHave('result', fn (Builder $resultQuery): Builder => $resultQuery->where('status', 'confirmed'));
            })
            ->exists();
    }

    /** @return BelongsTo<LtsZone, $this> */
    public function zone(): BelongsTo
    {
        return $this->belongsTo(LtsZone::class, 'lts_zone_id');
    }

    /** @return HasMany<CompetitionCategory, $this> */
    public function categories(): HasMany
    {
        return $this->hasMany(CompetitionCategory::class)->orderBy('sort_order')->orderBy('name');
    }

    /** @return HasManyThrough<CompetitionEntry, CompetitionCategory, $this> */
    public function entries(): HasManyThrough
    {
        return $this->hasManyThrough(CompetitionEntry::class, CompetitionCategory::class);
    }

    /** @return list<string> */
    protected static function richEditorAttachmentAttributes(): array
    {
        return ['description'];
    }

    public function hasDescriptionContent(): bool
    {
        if (! is_string($this->description) || trim($this->description) === '') {
            return false;
        }

        if (str_contains(strtolower($this->description), '<img')) {
            return true;
        }

        return $this->plainDescription() !== null;
    }

    public function plainDescription(?int $limit = null): ?string
    {
        if (! is_string($this->description) || trim($this->description) === '') {
            return null;
        }

        $sanitized = Str::sanitizeHtml($this->description);
        $plain = Str::of(html_entity_decode(strip_tags($sanitized), ENT_QUOTES | ENT_HTML5, 'UTF-8'))
            ->replace("\u{00A0}", ' ')
            ->squish();

        if ($plain->isEmpty()) {
            return null;
        }

        return $limit !== null
            ? $plain->limit($limit)->toString()
            : $plain->toString();
    }

    public function renderedDescription(): ?string
    {
        if (! $this->hasDescriptionContent() || ! is_string($this->description)) {
            return null;
        }

        return Str::sanitizeHtml($this->description);
    }

    public function delete(): ?bool
    {
        throw ValidationException::withMessages(['competition' => 'Kompetisi tidak dapat dihapus. Ubah status menjadi dibatalkan untuk mempertahankan riwayat.']);
    }
}
