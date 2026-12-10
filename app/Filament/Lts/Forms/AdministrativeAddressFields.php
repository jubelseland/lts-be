<?php

namespace App\Filament\Lts\Forms;

use App\Contracts\AdministrativeRegionProvider;
use App\Rules\ValidAdministrativeAddress;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Components\Component;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;

class AdministrativeAddressFields
{
    /** @return list<Component> */
    public static function make(bool $required = true, bool $requireCompleteHierarchy = true): array
    {
        return [
            Textarea::make('address_line')
                ->label('Alamat jalan / gedung')
                ->rows(3)
                ->maxLength(1000)
                ->columnSpanFull(),
            Select::make('province_code')
                ->label('Provinsi')
                ->options(fn (AdministrativeRegionProvider $regions): array => self::options($regions->provinces()))
                ->searchable()
                ->native(false)
                ->live()
                ->rules([new ValidAdministrativeAddress])
                ->afterStateUpdated(function (Set $set): void {
                    $set('regency_code', null);
                    $set('district_code', null);
                    $set('village_code', null);
                    $set('postal_code', null);
                })
                ->required($required),
            Select::make('regency_code')
                ->label('Kabupaten / Kota')
                ->options(fn (Get $get, AdministrativeRegionProvider $regions): array => $get('province_code')
                    ? self::options($regions->regencies((string) $get('province_code')))
                    : [])
                ->searchable()
                ->native(false)
                ->live()
                ->disabled(fn (Get $get): bool => blank($get('province_code')))
                ->afterStateUpdated(function (Set $set): void {
                    $set('district_code', null);
                    $set('village_code', null);
                    $set('postal_code', null);
                })
                ->required(fn (Get $get): bool => $required || ($requireCompleteHierarchy && filled($get('province_code')))),
            Select::make('district_code')
                ->label('Kecamatan')
                ->options(fn (Get $get, AdministrativeRegionProvider $regions): array => $get('regency_code')
                    ? self::options($regions->districts((string) $get('regency_code')))
                    : [])
                ->searchable()
                ->native(false)
                ->live()
                ->disabled(fn (Get $get): bool => blank($get('regency_code')))
                ->afterStateUpdated(function (Set $set): void {
                    $set('village_code', null);
                    $set('postal_code', null);
                })
                ->required(fn (Get $get): bool => $required || ($requireCompleteHierarchy && filled($get('province_code')))),
            Select::make('village_code')
                ->label('Desa / Kelurahan')
                ->options(fn (Get $get, AdministrativeRegionProvider $regions): array => $get('district_code')
                    ? self::options($regions->villages((string) $get('district_code')))
                    : [])
                ->searchable()
                ->native(false)
                ->live()
                ->disabled(fn (Get $get): bool => blank($get('district_code')))
                ->afterStateUpdated(function (?string $state, Set $set, AdministrativeRegionProvider $regions): void {
                    $set('postal_code', $state ? $regions->findVillage($state)['postal_code'] ?? null : null);
                })
                ->required(fn (Get $get): bool => $required || ($requireCompleteHierarchy && filled($get('province_code')))),
            TextInput::make('postal_code')
                ->label('Kode pos')
                ->helperText('Saran dari dataset dapat diubah untuk mengikuti alamat aktual.')
                ->maxLength(5)
                ->rules(['nullable', 'regex:/^\d{5}$/']),
        ];
    }

    /** @param list<array{code: string, name: string}>|list<array{code: string, name: string, postal_code: ?string}> $rows
     * @return array<string, string>
     */
    private static function options(array $rows): array
    {
        $options = [];

        foreach ($rows as $row) {
            $options[(string) $row['code']] = $row['name'];
        }

        return $options;
    }

    /** @param array<string, mixed> $address */
    public static function preview(array $address, AdministrativeRegionProvider $regions): string
    {
        $codes = [
            ['village_code', 'findVillage'],
            ['district_code', 'findDistrict'],
            ['regency_code', 'findRegency'],
            ['province_code', 'findProvince'],
        ];
        $names = [];

        foreach ($codes as [$key, $method]) {
            $code = $address[$key] ?? null;

            if (is_string($code) && $code !== '') {
                $row = $regions->{$method}($code);

                if ($row) {
                    $names[] = $row['name'];
                }
            }
        }

        return implode(', ', $names);
    }
}
