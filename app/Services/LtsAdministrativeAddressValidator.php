<?php

namespace App\Services;

use Illuminate\Validation\ValidationException;

class LtsAdministrativeAddressValidator
{
    /** @param array<string, mixed> $address */
    public function validate(array $address, bool $requireCompleteHierarchy = true): void
    {
        $hierarchyKeys = ['province_code', 'regency_code', 'district_code', 'village_code'];
        $selectedHierarchyKeys = array_filter(
            $hierarchyKeys,
            fn (string $key): bool => filled($address[$key] ?? null),
        );

        if ($requireCompleteHierarchy && $selectedHierarchyKeys !== [] && count($selectedHierarchyKeys) !== count($hierarchyKeys)) {
            throw ValidationException::withMessages([
                'province_code' => 'Lengkapi Provinsi, Kabupaten/Kota, Kecamatan, dan Desa/Kelurahan.',
            ]);
        }

        app(AdministrativeAddressValidator::class)->validate($address);
    }
}
