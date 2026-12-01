<?php

namespace App\Models;

use App\Services\LtsAdministrativeAddressValidator;
use App\Support\CmsMediaPolicy;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Spatie\MediaLibrary\HasMedia;
use Spatie\MediaLibrary\InteractsWithMedia;
use Spatie\MediaLibrary\MediaCollections\Models\Media;

/**
 * @property string $name
 * @property bool $is_active
 * @property-read LtsZone|null $zone
 */
class Club extends Model implements HasMedia
{
    /** @use HasFactory<\Database\Factories\ClubFactory> */
    use HasFactory;

    use HasUuids;
    use InteractsWithMedia;

    protected $fillable = [
        'tenant_id', 'name', 'slug', 'short_name', 'contact_email', 'contact_phone', 'address_line',
        'province_code', 'regency_code', 'district_code', 'village_code', 'postal_code', 'lts_zone_id', 'is_active',
    ];

    protected function casts(): array
    {
        return ['is_active' => 'boolean'];
    }

    protected static function booted(): void
    {
        static::creating(function (Club $club): void {
            if (blank($club->slug)) {
                $baseSlug = Str::slug($club->name) ?: 'club';
                $club->slug = $baseSlug;
                $suffix = 2;

                while (static::query()->where('slug', $club->slug)->exists()) {
                    $club->slug = $baseSlug . '-' . $suffix++;
                }
            }
        });

        static::saving(function (Club $club): void {
            if ($club->exists && $club->isDirty('slug')) {
                throw ValidationException::withMessages(['slug' => 'Slug klub tidak dapat diubah setelah klub dibuat.']);
            }

            app(LtsAdministrativeAddressValidator::class)->validate($club->only([
                'address_line', 'province_code', 'regency_code', 'district_code', 'village_code', 'postal_code',
            ]));
        });
    }

    /** @return BelongsTo<Tenant, $this> */
    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }

    /** @return BelongsTo<LtsZone, $this> */
    public function zone(): BelongsTo
    {
        return $this->belongsTo(LtsZone::class, 'lts_zone_id');
    }

    /** @return HasMany<ClubOfficial, $this> */
    public function officials(): HasMany
    {
        return $this->hasMany(ClubOfficial::class);
    }

    /** @return HasMany<PlayerClubMembership, $this> */
    public function memberships(): HasMany
    {
        return $this->hasMany(PlayerClubMembership::class);
    }

    /** @return HasMany<CompetitionEntry, $this> */
    public function competitionEntries(): HasMany
    {
        return $this->hasMany(CompetitionEntry::class);
    }

    public function registerMediaCollections(): void
    {
        $this->addMediaCollection('logo')->useDisk(CmsMediaPolicy::STORAGE_DISK)->singleFile();
    }

    public function registerMediaConversions(?Media $media = null): void {}

    public function delete(): ?bool
    {
        throw ValidationException::withMessages(['club' => 'Klub tidak dapat dihapus. Nonaktifkan klub untuk mempertahankan riwayat.']);
    }
}
