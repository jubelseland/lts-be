<?php

namespace App\Services;

use App\Models\LtsZone;
use Illuminate\Database\Eloquent\Builder;

class LtsZoneResolver
{
    public function resolveForRegency(string $regencyCode): ?LtsZone
    {
        return LtsZone::query()
            ->where('is_active', true)
            ->whereHas('region', fn (Builder $query): Builder => $query->where('is_active', true))
            ->whereHas('regencyCoverages', fn (Builder $query): Builder => $query->where('regency_code', $regencyCode))
            ->with('region')
            ->first();
    }
}
