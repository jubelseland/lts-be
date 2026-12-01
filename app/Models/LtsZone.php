<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * @property-read LtsRegion|null $region
 */
class LtsZone extends Model
{
    use HasFactory;
    use HasUuids;

    protected $table = 'lts_zones';

    protected $fillable = ['lts_region_id', 'name', 'description', 'is_active'];

    protected $casts = ['is_active' => 'boolean'];

    /** @return BelongsTo<LtsRegion, $this> */
    public function region(): BelongsTo
    {
        return $this->belongsTo(LtsRegion::class, 'lts_region_id');
    }

    /** @return HasMany<LtsZoneRegency, $this> */
    public function regencyCoverages(): HasMany
    {
        return $this->hasMany(LtsZoneRegency::class, 'lts_zone_id');
    }
}
