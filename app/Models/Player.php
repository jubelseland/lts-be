<?php

namespace App\Models;

use App\Support\CmsMediaPolicy;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Validation\ValidationException;
use Spatie\MediaLibrary\HasMedia;
use Spatie\MediaLibrary\InteractsWithMedia;
use Spatie\MediaLibrary\MediaCollections\Models\Media;

/**
 * @property string $name
 * @property CarbonImmutable $date_of_birth
 * @property bool $is_active
 * @property-read PlayerClubMembership|null $currentMembership
 */
class Player extends Model implements HasMedia
{
    /** @use HasFactory<\Database\Factories\PlayerFactory> */
    use HasFactory;

    use HasUuids;
    use InteractsWithMedia;

    protected $fillable = ['student_id', 'name', 'date_of_birth', 'is_active'];

    protected function casts(): array
    {
        return ['date_of_birth' => 'immutable_date', 'is_active' => 'boolean'];
    }

    /** @return BelongsTo<Student, $this> */
    public function student(): BelongsTo
    {
        return $this->belongsTo(Student::class);
    }

    /** @return HasMany<PlayerClubMembership, $this> */
    public function memberships(): HasMany
    {
        return $this->hasMany(PlayerClubMembership::class)->orderByDesc('started_at');
    }

    /** @return HasMany<CompetitionRoster, $this> */
    public function competitionRosters(): HasMany
    {
        return $this->hasMany(CompetitionRoster::class);
    }

    /** @return HasMany<PlayerDocument, $this> */
    public function documents(): HasMany
    {
        return $this->hasMany(PlayerDocument::class)->latest();
    }

    /** @return HasOne<PlayerClubMembership, $this> */
    public function currentMembership(): HasOne
    {
        return $this->hasOne(PlayerClubMembership::class)->whereNull('ended_at');
    }

    public function currentClub(): ?Club
    {
        return $this->currentMembership?->club;
    }

    public function registerMediaCollections(): void
    {
        $this->addMediaCollection('photo')->useDisk(CmsMediaPolicy::STORAGE_DISK)->singleFile();
    }

    public function registerMediaConversions(?Media $media = null): void {}

    public function delete(): ?bool
    {
        throw ValidationException::withMessages(['player' => 'Pemain tidak dapat dihapus. Nonaktifkan pemain untuk mempertahankan riwayat.']);
    }
}
