<?php

namespace App\Services;

use App\Contracts\AdministrativeRegionProvider;
use App\Models\LtsRegion;
use App\Models\LtsZone;
use App\Models\LtsZoneRegency;
use App\Models\Tenant;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class LtsZoneService
{
    public function __construct(private readonly AdministrativeRegionProvider $regions) {}

    /** @param array<string, mixed> $attributes */
    public function create(array $attributes): LtsZone
    {
        return DB::transaction(function () use ($attributes): LtsZone {
            $region = LtsRegion::query()->whereKey($attributes['lts_region_id'])->firstOrFail();

            if (! $region->is_active) {
                throw ValidationException::withMessages(['lts_region_id' => 'Pilih Wilayah LTS yang masih aktif.']);
            }

            $zone = LtsZone::query()->create(Arr::only($attributes, [
                'lts_region_id', 'name', 'description', 'is_active',
            ]));

            $this->syncCoverage($zone, $attributes['coverage'] ?? []);

            return $zone->load('regencyCoverages');
        });
    }

    /** @param array<string, mixed> $attributes */
    public function update(LtsZone $zone, array $attributes): LtsZone
    {
        return DB::transaction(function () use ($zone, $attributes): LtsZone {
            $zone->fill(Arr::only($attributes, [
                'lts_region_id', 'name', 'description', 'is_active',
            ]));
            $zone->save();

            $this->syncCoverage($zone, $attributes['coverage'] ?? []);

            return $zone->load('regencyCoverages');
        });
    }

    /**
     * @param list<array{
     *     province_code?: string|null,
     *     regency_codes?: list<string>|null,
     *     regency_code?: string|null
     * }> $coverage
     */
    public function syncCoverage(LtsZone $zone, array $coverage): void
    {
        $region = $zone->region()->firstOrFail();
        $currentCodes = $zone->regencyCoverages()->orderBy('regency_code')->pluck('regency_code')->all();
        $codes = [];
        $errors = [];

        foreach ($coverage as $row) {
            $rowCodes = $row['regency_codes'] ?? [$row['regency_code'] ?? null];

            if (! is_array($rowCodes)) {
                $errors[] = 'Pilih Kabupaten/Kota dari daftar yang tersedia.';

                continue;
            }

            foreach ($rowCodes as $code) {
                if (! is_string($code) || $code === '') {
                    continue;
                }

                $regency = $this->regions->findRegency($code);

                if (! $regency) {
                    $errors[] = 'Pilih Kabupaten/Kota yang tersedia dari data wilayah.';

                    continue;
                }

                if ((string) ($row['province_code'] ?? '') !== substr($regency['code'], 0, 2)) {
                    $errors[] = 'Kabupaten/Kota harus berada di Provinsi yang dipilih.';
                }

                if (in_array($code, $codes, true)) {
                    $errors[] = 'Kabupaten/Kota yang sama tidak boleh dipilih lebih dari satu kali.';
                }

                $codes[] = $code;
            }
        }

        sort($codes);

        if ((! $zone->is_active || ! $region->is_active) && array_diff($codes, $currentCodes) !== []) {
            $errors[] = 'Aktifkan Wilayah LTS dan Zona LTS sebelum menambah cakupan.';
        }

        if ($zone->is_active && $region->is_active && $codes !== []) {
            $assignedElsewhere = LtsZoneRegency::query()
                ->whereIn('regency_code', $codes)
                ->where('lts_zone_id', '!=', $zone->getKey())
                ->exists();

            if ($assignedElsewhere) {
                $errors[] = 'Setiap Kabupaten/Kota hanya boleh tercakup oleh satu Zona LTS.';
            }
        }

        if ($errors !== []) {
            throw ValidationException::withMessages(['coverage' => array_values(array_unique($errors))]);
        }

        $zone->regencyCoverages()->whereNotIn('regency_code', $codes)->delete();

        foreach ($codes as $code) {
            LtsZoneRegency::query()->firstOrCreate([
                'lts_zone_id' => $zone->getKey(),
                'regency_code' => $code,
            ]);
        }

        $this->syncTenantsForZone($zone, $region, $codes);
    }

    /** @param list<string> $codes */
    private function syncTenantsForZone(LtsZone $zone, LtsRegion $region, array $codes): void
    {
        if (! $zone->is_active || ! $region->is_active || $codes === []) {
            Tenant::query()
                ->where('lts_zone_id', $zone->getKey())
                ->update(['lts_zone_id' => null]);

            return;
        }

        Tenant::query()
            ->whereIn('main_regency_code', $codes)
            ->update(['lts_zone_id' => $zone->getKey()]);

        Tenant::query()
            ->where('lts_zone_id', $zone->getKey())
            ->where(function (Builder $query) use ($codes): void {
                $query->whereNull('main_regency_code')
                    ->orWhereNotIn('main_regency_code', $codes);
            })
            ->update(['lts_zone_id' => null]);
    }
}
