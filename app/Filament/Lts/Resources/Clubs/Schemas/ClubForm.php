<?php

namespace App\Filament\Lts\Resources\Clubs\Schemas;

use App\Filament\Lts\Forms\AdministrativeAddressFields;
use App\Models\LtsZone;
use App\Services\LtsZoneResolver;
use App\Support\CmsImageUpload;
use App\Support\CmsMediaPolicy;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\SpatieMediaLibraryFileUpload;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Illuminate\Database\Eloquent\Builder;

class ClubForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                Section::make('Identitas klub')->schema([
                    TextInput::make('name')->label('Nama klub')->required()->maxLength(180),
                    TextInput::make('short_name')->label('Nama singkat')->maxLength(80),
                    TextInput::make('contact_email')->label('Email kontak')->email()->maxLength(255),
                    TextInput::make('contact_phone')->label('Telepon kontak')->tel()->maxLength(40),
                    CmsImageUpload::saveAsWebp(SpatieMediaLibraryFileUpload::make('logo')->label('Logo klub')->collection('logo')->image()
                        ->acceptedFileTypes(CmsMediaPolicy::MIME_TYPES)->maxSize(CmsMediaPolicy::MAX_SIZE_KB)->disk(CmsMediaPolicy::STORAGE_DISK)
                        ->helperText('Format JPG, PNG, atau WebP; maksimal 5 MB. Gambar dikompres ke WebP.')),
                    Toggle::make('is_active')->label('Klub aktif')->default(true),
                ])->columns(2),
                Section::make('Alamat')->description('Alamat administrasi mengikuti data wilayah resmi. Alamat jalan dan gedung tetap berupa teks bebas.')
                    ->schema(AdministrativeAddressFields::make(required: false))->columns(2),
                Section::make('Penempatan operasional')->schema([
                    Select::make('lts_zone_id')->label('Zona LTS')->relationship(
                        'zone',
                        'name',
                        modifyQueryUsing: function (Builder $query, Get $get): Builder {
                            $zoneId = $get('lts_zone_id');

                            return $query->where(function (Builder $query) use ($zoneId): void {
                                $query->where('is_active', true);
                                if (filled($zoneId)) {
                                    $query->orWhereKey($zoneId);
                                }
                            });
                        },
                    )->searchable()->getOptionLabelFromRecordUsing(fn (LtsZone $record): string => ($regionName = $record->region?->name)
                        ? "{$regionName} — {$record->name}"
                        : $record->name)
                        ->helperText(function (Get $get, LtsZoneResolver $resolver): ?string {
                            $regencyCode = $get('regency_code');
                            $suggestedZone = is_string($regencyCode) ? $resolver->resolveForRegency($regencyCode) : null;
                            $regionName = $suggestedZone?->region?->name;

                            return $suggestedZone && $regionName

                                ? "Saran berdasarkan Kabupaten/Kota: {$regionName} — {$suggestedZone->name}. Pilihan tidak berubah otomatis."

                                : null;
                        }),
                ]),
            ]);
    }
}
