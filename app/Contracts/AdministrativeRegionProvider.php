<?php

namespace App\Contracts;

interface AdministrativeRegionProvider
{
    /** @return list<array{code: string, name: string}> */
    public function provinces(): array;

    /** @return list<array{code: string, name: string}> */
    public function allRegencies(): array;

    /** @return list<array{code: string, name: string}> */
    public function regencies(string $provinceCode): array;

    /** @return list<array{code: string, name: string}> */
    public function districts(string $regencyCode): array;

    /** @return list<array{code: string, name: string, postal_code: ?string}> */
    public function villages(string $districtCode): array;

    /** @return array{code: string, name: string}|null */
    public function findProvince(string $code): ?array;

    /** @return array{code: string, name: string}|null */
    public function findRegency(string $code): ?array;

    /** @return array{code: string, name: string}|null */
    public function findDistrict(string $code): ?array;

    /** @return array{code: string, name: string, postal_code: ?string}|null */
    public function findVillage(string $code): ?array;

    /** @param list<string> $codes
     * @return list<array{code: string, name: string}>
     */
    public function findRegencies(array $codes): array;

    /** @return list<array{code: string, name: string, postal_code: ?string}> */
    public function villagesWithPostalCode(string $postalCode): array;
}
