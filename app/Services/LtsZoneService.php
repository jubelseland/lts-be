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
use Illuminate\Support\Str;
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
            $newRegionId = $attributes['lts_region_id'] ?? $zone->lts_region_id;
            $region = LtsRegion::query()->whereKey($newRegionId)->firstOrFail();

            if ((string) $zone->lts_region_id !== (string) $region->getKey() && ! $region->is_active) {
                throw ValidationException::withMessages(['lts_region_id' => 'Pilih Wilayah LTS yang masih aktif.']);
            }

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
        $allInputCodes = [];

        foreach ($coverage as $row) {
            $rowCodes = $row['regency_codes'] ?? [$row['regency_code'] ?? null];

            if (! is_array($rowCodes)) {
                continue;
            }

            foreach ($rowCodes as $code) {
                if (is_string($code) && $code !== '') {
                    $allInputCodes[] = $code;
                }
            }
        }

        $regenciesByCode = collect($this->regions->findRegencies($allInputCodes))->keyBy('code');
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

                $regency = $regenciesByCode->get($code);

                if (! is_array($regency)) {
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

        if (! $region->is_active && array_diff($codes, $currentCodes) !== []) {
            $errors[] = 'Wilayah LTS sedang nonaktif. Aktifkan Wilayah LTS terlebih dahulu sebelum menambah cakupan.';
        }

        if (! $zone->is_active && array_diff($codes, $currentCodes) !== []) {
            $errors[] = 'Zona LTS sedang nonaktif. Aktifkan toggle Zona aktif terlebih dahulu sebelum menambah cakupan.';
        }

        if ($errors === [] && $codes !== []) {
            $conflicts = LtsZoneRegency::query()
                ->with('zone')
                ->whereIn('regency_code', $codes)
                ->where('lts_zone_id', '!=', $zone->getKey())
                ->get();

            if ($conflicts->isNotEmpty()) {
                $conflictLabels = $conflicts
                    ->map(function (LtsZoneRegency $conflict) use ($regenciesByCode): string {
                        $regencyName = $regenciesByCode->get($conflict->regency_code)['name'] ?? $conflict->regency_code;
                        $zoneName = $conflict->zone instanceof LtsZone ? $conflict->zone->name : null;

                        return filled($zoneName) ? "{$regencyName} ({$zoneName})" : $regencyName;
                    })
                    ->unique()
                    ->implode(', ');

                $errors[] = "Kabupaten/Kota berikut sudah tercakup oleh Zona LTS lain: {$conflictLabels}.";
            }
        }

        if ($errors !== []) {
            throw ValidationException::withMessages(['coverage' => array_values(array_unique($errors))]);
        }

        $zone->regencyCoverages()->whereNotIn('regency_code', $codes)->delete();

        $existingCodes = $zone->regencyCoverages()->pluck('regency_code')->all();
        $missingCodes = array_values(array_diff($codes, $existingCodes));

        if ($missingCodes !== []) {
            $now = now();

            foreach (array_chunk($missingCodes, 200) as $chunk) {
                LtsZoneRegency::query()->insert(array_map(
                    static fn (string $code): array => [
                        'id' => (string) Str::uuid(),
                        'lts_zone_id' => $zone->getKey(),
                        'regency_code' => $code,
                        'created_at' => $now,
                        'updated_at' => $now,
                    ],
                    $chunk,
                ));
            }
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
