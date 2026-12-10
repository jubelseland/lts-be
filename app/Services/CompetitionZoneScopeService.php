<?php

namespace App\Services;

use App\Models\Competition;
use App\Models\LtsZone;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Validation\ValidationException;

class CompetitionZoneScopeService
{
    /** @param array<string, mixed> $data
     * @return array<string, mixed>
     */
    public function syncRegionFromZone(array $data, ?Competition $competition = null): array
    {
        $zoneId = $data['lts_zone_id'] ?? null;

        if (blank($zoneId)) {
            $data['lts_region_id'] = null;

            return $data;
        }

        $currentZoneId = $competition?->lts_zone_id;

        $zone = LtsZone::query()
            ->whereKey($zoneId)
            ->where(function (Builder $query) use ($currentZoneId): void {
                $query->where('is_active', true);

                if (filled($currentZoneId)) {
                    $query->orWhereKey($currentZoneId);
                }
            })
            ->first();

        if (! $zone instanceof LtsZone) {
            throw ValidationException::withMessages([
                'lts_zone_id' => 'Pilih Zona Kompetisi / Zona LTS yang aktif.',
            ]);
        }

        $data['lts_region_id'] = $zone->lts_region_id;

        return $data;
    }
}
