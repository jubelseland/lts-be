<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property-read LtsZone|null $zone
 */
class LtsZoneRegency extends Model
{
    use HasUuids;

    protected $table = 'lts_zone_regencies';

    protected $fillable = ['lts_zone_id', 'regency_code'];

    /** @return BelongsTo<LtsZone, $this> */
    public function zone(): BelongsTo
    {
        return $this->belongsTo(LtsZone::class, 'lts_zone_id');
    }
}
