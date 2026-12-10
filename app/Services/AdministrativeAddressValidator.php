<?php

namespace App\Services;

use App\Contracts\AdministrativeRegionProvider;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

class AdministrativeAddressValidator
{
    public function __construct(private readonly AdministrativeRegionProvider $regions) {}

    /** @param array<string, mixed> $address */
    public function validate(array $address): void
    {
        $errors = $this->errors($address);

        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }
    }

    /** @param array<string, mixed> $address
     * @return array<string, list<string>>
     */
    public function errors(array $address): array
    {
        foreach (['province_code', 'regency_code', 'district_code', 'village_code'] as $key) {
            if (is_int($address[$key] ?? null)) {
                $address[$key] = (string) $address[$key];
            }
        }

        $validator = Validator::make($address, [
            'address_line' => ['nullable', 'string', 'max:1000'],
            'province_code' => ['nullable', 'string', 'size:2'],
            'regency_code' => ['nullable', 'string', 'size:5'],
            'district_code' => ['nullable', 'string', 'size:8'],
            'village_code' => ['nullable', 'string', 'max:13'],
            'postal_code' => ['nullable', 'string', 'regex:/^\d{5}$/'],
        ]);

        $validator->after(function ($validator) use ($address): void {
            $provinceCode = $address['province_code'] ?? null;
            $regencyCode = $address['regency_code'] ?? null;
            $districtCode = $address['district_code'] ?? null;
            $villageCode = $address['village_code'] ?? null;

            if ($provinceCode !== null && $provinceCode !== '' && ! $this->regions->findProvince((string) $provinceCode)) {
                $validator->errors()->add('province_code', 'Provinsi yang dipilih tidak tersedia.');
            }

            if ($regencyCode !== null && $regencyCode !== '') {
                $regency = $this->regions->findRegency((string) $regencyCode);

                if (! $regency) {
                    $validator->errors()->add('regency_code', 'Kabupaten/Kota yang dipilih tidak tersedia.');
                } elseif (! $provinceCode || ! str_starts_with($regency['code'], (string) $provinceCode)) {
                    $validator->errors()->add('regency_code', 'Kabupaten/Kota harus berada di Provinsi yang dipilih.');
                }
            }

            if ($districtCode !== null && $districtCode !== '') {
                $district = $this->regions->findDistrict((string) $districtCode);

                if (! $district) {
                    $validator->errors()->add('district_code', 'Kecamatan yang dipilih tidak tersedia.');
                } elseif (! $regencyCode || ! str_starts_with($district['code'], (string) $regencyCode)) {
                    $validator->errors()->add('district_code', 'Kecamatan harus berada di Kabupaten/Kota yang dipilih.');
                }
            }

            if ($villageCode !== null && $villageCode !== '') {
                $village = $this->regions->findVillage((string) $villageCode);

                if (! $village) {
                    $validator->errors()->add('village_code', 'Desa/Kelurahan yang dipilih tidak tersedia.');
                } elseif (! $districtCode || ! str_starts_with($village['code'], (string) $districtCode)) {
                    $validator->errors()->add('village_code', 'Desa/Kelurahan harus berada di Kecamatan yang dipilih.');
                }
            }
        });

        $validator->passes();

        return $validator->errors()->messages();
    }
}
