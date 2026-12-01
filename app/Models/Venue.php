<?php

namespace App\Models;

use App\Services\LtsAdministrativeAddressValidator;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Validation\ValidationException;

class Venue extends Model
{
    /** @use HasFactory<\Database\Factories\VenueFactory> */
    use HasFactory;

    use HasUuids;

    protected $fillable = [
        'name', 'address_line', 'province_code', 'regency_code', 'district_code', 'village_code', 'postal_code',
        'latitude', 'longitude', 'notes', 'is_active',
    ];

    protected function casts(): array
    {
        return ['latitude' => 'decimal:7', 'longitude' => 'decimal:7', 'is_active' => 'boolean'];
    }

    protected static function booted(): void
    {
        static::saving(function (Venue $venue): void {
            app(LtsAdministrativeAddressValidator::class)->validate($venue->only([
                'address_line', 'province_code', 'regency_code', 'district_code', 'village_code', 'postal_code',
            ]), requireCompleteHierarchy: false);

            if ($venue->latitude !== null && ((float) $venue->latitude < -90 || (float) $venue->latitude > 90)) {
                throw ValidationException::withMessages(['latitude' => 'Latitude harus berada di antara -90 dan 90.']);
            }

            if ($venue->longitude !== null && ((float) $venue->longitude < -180 || (float) $venue->longitude > 180)) {
                throw ValidationException::withMessages(['longitude' => 'Longitude harus berada di antara -180 dan 180.']);
            }
        });
    }

    /** @return HasMany<CompetitionMatch, $this> */
    public function matches(): HasMany
    {
        return $this->hasMany(CompetitionMatch::class);
    }

    public function delete(): ?bool
    {
        throw ValidationException::withMessages(['venue' => 'Venue tidak dapat dihapus permanen. Nonaktifkan venue untuk mempertahankan riwayat.']);
    }
}
