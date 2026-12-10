<?php

namespace App\Services;

use Aliziodev\Wilayah\Facades\Wilayah;
use App\Contracts\AdministrativeRegionProvider;
use Illuminate\Database\Eloquent\Model;

class WilayahAdministrativeRegionProvider implements AdministrativeRegionProvider
{
    public function provinces(): array
    {
        return $this->dropdown('provinces');
    }

    public function allRegencies(): array
    {
        return Wilayah::regencies()
            ->orderBy('name')
            ->get(['code', 'name'])
            ->map(fn (Model $row): array => [
                'code' => trim((string) $row->getAttribute('code')),
                'name' => trim((string) $row->getAttribute('name')),
            ])
            ->values()
            ->all();
    }

    public function regencies(string $provinceCode): array
    {
        return $this->dropdown('regencies', $provinceCode);
    }

    public function districts(string $regencyCode): array
    {
        return $this->dropdown('districts', regencyCode: $regencyCode);
    }

    public function villages(string $districtCode): array
    {
        $districtId = Wilayah::districts()->where('code', $districtCode)->value('id');

        if ($districtId === null) {
            return [];
        }

        return Wilayah::villages()
            ->where('district_id', $districtId)
            ->orderBy('name')
            ->get(['code', 'name', 'postal_code'])
            ->map(fn (Model $row): array => $this->normalizeVillage($row))
            ->all();
    }

    public function findProvince(string $code): ?array
    {
        return $this->find('provinces', $code);
    }

    public function findRegency(string $code): ?array
    {
        return $this->find('regencies', $code);
    }

    public function findDistrict(string $code): ?array
    {
        return $this->find('districts', $code);
    }

    public function findVillage(string $code): ?array
    {
        return $this->find('villages', $code, withPostalCode: true);
    }

    public function findRegencies(array $codes): array
    {
        if ($codes === []) {
            return [];
        }

        return Wilayah::regencies()
            ->whereIn('code', array_values(array_unique($codes)))
            ->orderBy('name')
            ->get(['code', 'name'])
            ->map(fn (Model $row): array => $this->normalize($row))
            ->all();
    }

    public function villagesWithPostalCode(string $postalCode): array
    {
        return Wilayah::villages()
            ->where('postal_code', $postalCode)
            ->orderBy('name')
            ->get(['code', 'name', 'postal_code'])
            ->map(fn (Model $row): array => $this->normalizeVillage($row))
            ->all();
    }

    /** @return list<array{code: string, name: string}> */
    private function dropdown(
        string $level,
        ?string $provinceCode = null,
        ?string $regencyCode = null,
        ?string $districtCode = null,
    ): array {
        $options = Wilayah::forDropdown(
            $level,
            province: $provinceCode,
            regency: $regencyCode,
            district: $districtCode,
        );

        return array_map(
            static fn (string | int $code, string $name): array => [
                'code' => (string) $code,
                'name' => $name,
            ],
            array_keys($options),
            array_values($options),
        );
    }

    /** @return array{code: string, name: string, postal_code?: ?string}|null */
    private function find(string $level, string $code, bool $withPostalCode = false): ?array
    {
        $columns = $withPostalCode ? ['code', 'name', 'postal_code'] : ['code', 'name'];
        $query = match ($level) {
            'provinces' => Wilayah::provinces(),
            'regencies' => Wilayah::regencies(),
            'districts' => Wilayah::districts(),
            'villages' => Wilayah::villages(),
        };
        $row = $query->where('code', $code)->first($columns);

        if (! $row instanceof Model) {
            return null;
        }

        return $withPostalCode ? $this->normalizeVillage($row) : $this->normalize($row);
    }

    /** @return array{code: string, name: string} */
    private function normalize(Model $row): array
    {
        return [
            'code' => (string) $row->getAttribute('code'),
            'name' => (string) $row->getAttribute('name'),
        ];
    }

    /** @return array{code: string, name: string, postal_code: ?string} */
    private function normalizeVillage(Model $row): array
    {
        $postalCode = $row->getAttribute('postal_code');

        return [
            ...$this->normalize($row),
            'postal_code' => $postalCode === null ? null : (string) $postalCode,
        ];
    }
}
