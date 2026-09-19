<?php

namespace App\Filament\App\Pages;

use App\Models\Tenant;
use App\Models\User;
use App\Support\ImageStorage;
use App\Support\TenantLogoStorage;
use App\Support\TenantTimezone;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Hidden;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\TimePicker;
use Filament\Forms\Components\Toggle;
use Filament\Pages\PageConfiguration;
use Filament\Pages\Tenancy\EditTenantProfile;
use Filament\Panel;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Tabs;
use Filament\Schemas\Components\Tabs\Tab;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\View;
use Filament\Schemas\Schema;
use Filament\Support\Enums\IconSize;
use Filament\Support\Icons\Heroicon;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Route;
use InvalidArgumentException;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;
use UnitEnum;

class TenantProfile extends EditTenantProfile
{
    private const MAX_ATTENDANCE_LOCATIONS = 5;

    /**
     * @var array<string, mixed>
     */
    protected array $extraBodyAttributes = [
        'class' => 'ssb-tenant-profile-page',
    ];

    protected static string | BackedEnum | null $navigationIcon = Heroicon::OutlinedBuildingOffice2;

    protected static string | UnitEnum | null $navigationGroup = 'Data Master';

    protected static ?string $navigationLabel = 'Profil SSB & Pengaturan';

    protected static ?int $navigationSort = -1;

    public static function getLabel(): string
    {
        return 'Profil SSB & Pengaturan';
    }

    public function getBreadcrumbs(): array
    {
        return [
            'Data Master',
            static::getLabel(),
        ];
    }

    public function getBreadcrumb(): ?string
    {
        return static::getLabel();
    }

    public function getTitle(): string | Htmlable
    {
        return static::getLabel();
    }

    public function getSubheading(): string | Htmlable | null
    {
        return 'Kelola identitas SSB, absensi, dan pengaturan dasar.';
    }

    public static function canAccess(): bool
    {
        $user = auth()->user();

        return $user instanceof User
            && $user->tenant instanceof Tenant
            && static::canView($user->tenant);
    }

    public function form(Schema $schema): Schema
    {
        return $this->defaultForm($schema)
            ->components([
                Tabs::make('Pengaturan SSB')
                    ->contained(false)
                    ->persistTabInQueryString('pengaturan')
                    ->extraAttributes([
                        'class' => 'ssb-profile-tabs',
                    ])
                    ->tabs([
                        Tab::make('Profil SSB')
                            ->icon(Heroicon::OutlinedBuildingOffice2)
                            ->schema([
                                Section::make('Profil SSB')
                                    ->description('Informasi utama SSB yang digunakan di dashboard dan aplikasi.')
                                    ->icon(Heroicon::OutlinedBuildingOffice2)
                                    ->iconSize(IconSize::Small)
                                    ->schema([
                                        TextInput::make('name')
                                            ->label('Nama SSB')
                                            ->placeholder('Contoh: SSB Bina Banua')
                                            ->helperText('Nama ini tampil pada identitas panel admin.')
                                            ->required(),
                                        FileUpload::make('logo_path')
                                            ->label('Logo SSB')
                                            ->image()
                                            ->disk('s3')
                                            ->visibility('public')
                                            ->fetchFileInformation(false)
                                            ->maxSize(ImageStorage::MAX_SIZE_KB)
                                            ->acceptedFileTypes(ImageStorage::acceptedMimeTypes())
                                            ->saveUploadedFileUsing(fn (TemporaryUploadedFile $file): string => TenantLogoStorage::store($file))
                                            ->dehydrateStateUsing(fn (mixed $state): mixed => ImageStorage::guardPath($state, TenantLogoStorage::DIRECTORY))
                                            ->disabled(fn (): bool => ! $this->canUpdateProfile()),
                                    ])
                                    ->columns(1),
                                Section::make('Informasi Kontak')
                                    ->description('Gunakan kontak aktif untuk kebutuhan komunikasi SSB.')
                                    ->icon(Heroicon::OutlinedPhone)
                                    ->iconSize(IconSize::Small)
                                    ->schema([
                                        TextInput::make('email')
                                            ->label('Email')
                                            ->placeholder('email@ssb.id')
                                            ->email()
                                            ->nullable(),
                                        TextInput::make('phone')
                                            ->label('Telepon')
                                            ->placeholder('08xxxxxxxxxx')
                                            ->nullable(),
                                    ])
                                    ->columns(2),
                            ]),
                        Tab::make('Pengaturan Absensi')
                            ->icon(Heroicon::OutlinedClock)
                            ->schema([
                                Section::make('Lokasi Absensi')
                                    ->description('Kelola titik lokasi yang diperbolehkan untuk absensi staff, maksimal 5 titik.')
                                    ->icon(Heroicon::OutlinedMap)
                                    ->iconSize(IconSize::Small)
                                    ->headerActions([
                                        Action::make('addAttendanceLocation')
                                            ->label('Tambah Titik Lokasi Absen')
                                            ->icon(Heroicon::OutlinedPlus)
                                            ->visible(fn (): bool => $this->currentAttendanceLocationCount() < self::MAX_ATTENDANCE_LOCATIONS)
                                            ->action(function (): void {
                                                $this->addAttendanceLocation();
                                            }),
                                    ])
                                    ->schema([
                                        Hidden::make('attendance_location_count')
                                            ->default(1)
                                            ->live(),
                                        Tabs::make('Titik Lokasi Absensi')
                                            ->contained(false)
                                            ->extraAttributes(['class' => 'ssb-profile-location-tabs'])
                                            ->tabs(fn (Get $get): array => $this->attendanceLocationTabs($get))
                                            ->columnSpanFull(),
                                    ])
                                    ->columnSpanFull(),
                                Section::make('Konfigurasi Absensi')
                                    ->description('Pengaturan global check-in/check-out self attendance Official dan pelatih.')
                                    ->icon(Heroicon::OutlinedClock)
                                    ->iconSize(IconSize::Small)
                                    ->schema([
                                        TimePicker::make('work_start_time')
                                            ->label('Jam Masuk Kerja')
                                            ->helperText('Menjadi acuan penentuan hadir atau terlambat.')
                                            ->seconds(false)
                                            ->required(),
                                        TextInput::make('late_tolerance_minutes')
                                            ->label('Toleransi Keterlambatan')
                                            ->helperText('Batas waktu setelah jam masuk sebelum status menjadi terlambat.')
                                            ->numeric()
                                            ->integer()
                                            ->minValue(0)
                                            ->suffix('menit')
                                            ->required(),
                                        TextInput::make('attendance_radius_meters')
                                            ->label('Radius Absensi')
                                            ->helperText('Jarak maksimal Official dari salah satu titik lokasi SSB.')
                                            ->numeric()
                                            ->integer()
                                            ->minValue(1)
                                            ->suffix('meter')
                                            ->required(),
                                        Toggle::make('attendance_require_selfie')->label('Wajib selfie'),
                                    ])
                                    ->columns(3),
                            ]),
                        Tab::make('Pengaturan Umum')
                            ->icon(Heroicon::OutlinedCog6Tooth)
                            ->schema([
                                Section::make('Konfigurasi Umum')
                                    ->description('Tentukan pengaturan dasar yang digunakan oleh panel SSB.')
                                    ->icon(Heroicon::OutlinedCog6Tooth)
                                    ->iconSize(IconSize::Small)
                                    ->schema([
                                        Select::make('timezone')
                                            ->label('Zona waktu')
                                            ->options([
                                                'Asia/Jakarta' => 'WIB — Asia/Jakarta (UTC+07:00)',
                                                'Asia/Makassar' => 'WITA — Asia/Makassar (UTC+08:00)',
                                                'Asia/Jayapura' => 'WIT — Asia/Jayapura (UTC+09:00)',
                                            ])
                                            ->default(TenantTimezone::DEFAULT)
                                            ->native(false)
                                            ->searchable()
                                            ->required(),
                                    ])
                                    ->columns([
                                        'default' => 1,
                                        'sm' => 2,
                                    ]),
                            ]),
                    ]),
            ]);
    }

    /**
     * @return array<int, Tab>
     */
    private function attendanceLocationTabs(Get $get): array
    {
        $count = max(1, min(self::MAX_ATTENDANCE_LOCATIONS, (int) ($get('attendance_location_count') ?? 1)));

        return array_map(
            fn (int $slot): Tab => $this->attendanceLocationTab($slot),
            range(1, $count),
        );
    }

    private function attendanceLocationTab(int $slot): Tab
    {
        $fields = $this->attendanceLocationFieldNames($slot);
        $isPrimary = $slot === 1;
        $isConfigured = fn (Get $get): bool => $isPrimary || (int) ($get('attendance_location_count') ?? 1) >= $slot;

        $schema = [
            TextInput::make($fields['name'])
                ->label("Nama Titik Lokasi {$slot}")
                ->placeholder($isPrimary ? 'Contoh: Lapangan Utama' : 'Contoh: Lapangan Cabang')
                ->required($isConfigured),
            TextInput::make($fields['address'])
                ->label($isPrimary ? 'Alamat Lengkap' : 'Alamat atau Patokan')
                ->placeholder($isPrimary ? 'Jalan, nomor, dan patokan lokasi' : 'Alamat atau keterangan titik lokasi')
                ->required($isPrimary),
        ];

        if ($isPrimary) {
            $schema = [
                $schema[1]->columnSpanFull(),
                $schema[0],
                TextInput::make($fields['province'])->label('Provinsi')->nullable(),
                TextInput::make($fields['city'])->label('Kota/Kabupaten')->nullable(),
                TextInput::make($fields['district'])->label('Kecamatan')->nullable(),
                TextInput::make($fields['postal_code'])->label('Kode Pos')->nullable(),
            ];
        }

        $schema[] = View::make('filament.ssb.fields.google-map-picker')
            ->viewData($this->attendanceLocationMapViewData($slot, $fields))
            ->columnSpanFull()
            ->visible(fn (): bool => $this->canViewLocation());
        $schema[] = TextInput::make($fields['formatted_address'])
            ->label('Alamat dari Google Maps')
            ->helperText('Terisi otomatis setelah titik lokasi dipilih di peta.')
            ->readOnly()
            ->nullable()
            ->columnSpanFull()
            ->extraAttributes(['class' => 'ssb-auto-map-field']);
        $schema[] = TextInput::make($fields['place_id'])
            ->label('Google Place ID')
            ->helperText('ID referensi lokasi dari Google Maps.')
            ->readOnly()
            ->nullable()
            ->columnSpanFull()
            ->extraAttributes(['class' => 'ssb-auto-map-field']);
        $schema[] = TextInput::make($fields['latitude'])
            ->label('Latitude')
            ->numeric()
            ->helperText($isPrimary ? 'Bisa diisi manual jika Google Maps belum tersedia.' : null)
            ->required($isConfigured);
        $schema[] = TextInput::make($fields['longitude'])
            ->label('Longitude')
            ->numeric()
            ->required($isConfigured);

        return Tab::make("Titik Lokasi {$slot}")
            ->icon($isPrimary ? Heroicon::OutlinedMap : Heroicon::OutlinedMapPin)
            ->schema([
                Section::make($isPrimary ? 'Informasi Lokasi SSB' : "Informasi Titik Lokasi {$slot}")
                    ->iconSize(IconSize::Small)
                    ->description($isPrimary
                        ? 'Lengkapi alamat SSB dan tentukan titik lokasi melalui Google Maps.'
                        : 'Tentukan titik lokasi tambahan yang juga diperbolehkan untuk absensi staff.')
                    ->headerActions([
                        Action::make("removeAttendanceLocation{$slot}")
                            ->label('Hapus Titik Lokasi')
                            ->icon(Heroicon::OutlinedTrash)
                            ->color('danger')
                            ->requiresConfirmation()
                            ->visible(fn (): bool => $this->currentAttendanceLocationCount() > 1)
                            ->action(function () use ($slot): void {
                                $this->removeAttendanceLocation($slot);
                            }),
                    ])
                    ->schema($schema)
                    ->columns(2),
            ]);
    }

    /**
     * @param  array<string, string>  $fields
     * @return array<string, string>
     */
    private function attendanceLocationMapViewData(int $slot, array $fields): array
    {
        $data = [
            'title' => "Pilih titik lokasi absensi {$slot}",
            'latitudeField' => $fields['latitude'],
            'longitudeField' => $fields['longitude'],
            'addressField' => $fields['address'],
            'formattedAddressField' => $fields['formatted_address'],
            'placeIdField' => $fields['place_id'],
        ];

        if ($slot === 1) {
            $data += [
                'provinceField' => $fields['province'],
                'cityField' => $fields['city'],
                'districtField' => $fields['district'],
                'postalCodeField' => $fields['postal_code'],
            ];
        }

        return $data;
    }

    /**
     * @return array<string, string>
     */
    private function attendanceLocationFieldNames(int $slot): array
    {
        $prefix = match ($slot) {
            1 => '',
            2 => 'location_two_',
            3 => 'location_three_',
            4 => 'location_four_',
            5 => 'location_five_',
            default => throw new InvalidArgumentException('Lokasi absensi maksimal 5 titik.'),
        };

        return [
            'name' => $slot === 1 ? 'location_name' : $prefix . 'name',
            'address' => $slot === 1 ? 'location_address' : $prefix . 'address',
            'province' => $slot === 1 ? 'location_province' : '',
            'city' => $slot === 1 ? 'location_city' : '',
            'district' => $slot === 1 ? 'location_district' : '',
            'postal_code' => $slot === 1 ? 'location_postal_code' : '',
            'formatted_address' => $slot === 1 ? 'maps_formatted_address' : $prefix . 'maps_formatted_address',
            'place_id' => $slot === 1 ? 'maps_place_id' : $prefix . 'maps_place_id',
            'latitude' => $slot === 1 ? 'maps_latitude' : $prefix . 'latitude',
            'longitude' => $slot === 1 ? 'maps_longitude' : $prefix . 'longitude',
        ];
    }

    public static function registerRoutes(Panel $panel, ?PageConfiguration $configuration = null): void
    {
        Route::get('/profile', static::class)
            ->middleware(static::getRouteMiddleware($panel))
            ->withoutMiddleware(static::getWithoutRouteMiddleware($panel))
            ->name('tenant.profile');
    }

    protected function mutateFormDataBeforeFill(array $data): array
    {
        $settings = $this->tenant->settings;
        $attendance = $this->tenant->attendanceSettings;
        $locations = $this->tenant->locations->keyBy('slot');
        $primaryLocation = $locations->get(1);
        $locationCount = max(1, min(self::MAX_ATTENDANCE_LOCATIONS, (int) ($locations->max('slot') ?? 1)));
        $defaults = [
            'attendance_location_count' => $locationCount,
            'timezone' => $settings?->timezone ?: TenantTimezone::DEFAULT,
            'location_address' => $primaryLocation?->address ?? $this->tenant->address,
            'location_name' => $primaryLocation?->name ?? 'Lokasi 1',
            'location_province' => $primaryLocation?->province,
            'location_city' => $primaryLocation?->city,
            'location_district' => $primaryLocation?->district,
            'location_postal_code' => $primaryLocation?->postal_code,
            'maps_formatted_address' => $primaryLocation?->maps_formatted_address,
            'maps_place_id' => $primaryLocation?->maps_place_id,
            'maps_latitude' => $primaryLocation?->maps_latitude ?? $attendance?->latitude,
            'maps_longitude' => $primaryLocation?->maps_longitude ?? $attendance?->longitude,
            'work_start_time' => $attendance?->work_start_time ? substr($attendance->work_start_time, 0, 5) : '07:00',
            'late_tolerance_minutes' => $attendance?->late_tolerance_minutes ?? 30,
            'attendance_radius_meters' => $attendance?->radius_meters,
            'attendance_require_selfie' => $attendance?->require_selfie,
        ];

        for ($slot = 2; $slot <= $locationCount; $slot++) {
            $location = $locations->get($slot);
            $fields = $this->attendanceLocationFieldNames($slot);
            $defaults[$fields['name']] = $location?->name ?? "Lokasi {$slot}";
            $defaults[$fields['address']] = $location?->address;
            $defaults[$fields['formatted_address']] = $location?->maps_formatted_address;
            $defaults[$fields['place_id']] = $location?->maps_place_id;
            $defaults[$fields['latitude']] = $location?->maps_latitude;
            $defaults[$fields['longitude']] = $location?->maps_longitude;
        }

        return $data + $defaults;
    }

    protected function handleRecordUpdate(Model $record, array $data): Model
    {
        /** @var Tenant $tenant */
        $tenant = $record;
        $user = auth()->user();

        if (! $user instanceof User) {
            abort(403);
        }

        if ($this->canUpdateProfile()) {
            $tenant->update(array_intersect_key($data, array_flip(['name', 'email', 'phone', 'logo_path'])));
        }

        $locationCount = max(1, min(self::MAX_ATTENDANCE_LOCATIONS, (int) ($data['attendance_location_count'] ?? 1)));
        $primaryLatitude = $this->normalizeCoordinate($data['maps_latitude'] ?? null);
        $primaryLongitude = $this->normalizeCoordinate($data['maps_longitude'] ?? null);

        if ($this->canUpdateLocation()) {
            $tenant->locations()->where('slot', '>', $locationCount)->delete();

            for ($slot = 1; $slot <= $locationCount; $slot++) {
                $fields = $this->attendanceLocationFieldNames($slot);
                $latitude = $this->normalizeCoordinate($data[$fields['latitude']] ?? null);
                $longitude = $this->normalizeCoordinate($data[$fields['longitude']] ?? null);

                abort_unless($latitude !== null && $longitude !== null, 422);

                $tenant->locations()->updateOrCreate(['slot' => $slot], [
                    'name' => $data[$fields['name']],
                    'address' => $data[$fields['address']] ?? null,
                    'province' => $slot === 1 ? ($data[$fields['province']] ?? null) : null,
                    'city' => $slot === 1 ? ($data[$fields['city']] ?? null) : null,
                    'district' => $slot === 1 ? ($data[$fields['district']] ?? null) : null,
                    'postal_code' => $slot === 1 ? ($data[$fields['postal_code']] ?? null) : null,
                    'maps_place_id' => $data[$fields['place_id']] ?? null,
                    'maps_formatted_address' => $data[$fields['formatted_address']] ?? null,
                    'maps_embed_url' => "https://maps.google.com/maps?q={$latitude},{$longitude}&z=16&output=embed",
                    'maps_latitude' => $latitude,
                    'maps_longitude' => $longitude,
                ]);

                if ($slot === 1) {
                    $primaryLatitude = $latitude;
                    $primaryLongitude = $longitude;
                }
            }

            $tenant->update(['address' => $data['location_address']]);
        }

        if ($this->canUpdateSettings()) {
            $settings = $tenant->settings;

            $tenant->settings()->updateOrCreate([], [
                'timezone' => $data['timezone'],
            ]);
        }

        if ($this->canUpdateAttendance()) {
            $tenant->attendanceSettings()->updateOrCreate([], [
                'latitude' => $primaryLatitude,
                'longitude' => $primaryLongitude,
                'work_start_time' => $data['work_start_time'],
                'late_tolerance_minutes' => $data['late_tolerance_minutes'],
                'radius_meters' => $data['attendance_radius_meters'],
                'require_selfie' => (bool) ($data['attendance_require_selfie'] ?? true),
            ]);
        }

        return $tenant->refresh();
    }

    private function normalizeCoordinate(mixed $value): ?string
    {
        return filled($value) ? number_format((float) $value, 7, '.', '') : null;
    }

    private function currentAttendanceLocationCount(): int
    {
        return max(1, min(self::MAX_ATTENDANCE_LOCATIONS, (int) ($this->data['attendance_location_count'] ?? 1)));
    }

    private function addAttendanceLocation(): void
    {
        $this->data['attendance_location_count'] = min(
            self::MAX_ATTENDANCE_LOCATIONS,
            $this->currentAttendanceLocationCount() + 1,
        );
    }

    private function removeAttendanceLocation(int $slot): void
    {
        $locationCount = $this->currentAttendanceLocationCount();

        if ($slot < 1 || $slot > $locationCount || $locationCount === 1) {
            return;
        }

        $this->data ??= [];
        $fieldNames = ['name', 'address', 'formatted_address', 'place_id', 'latitude', 'longitude'];

        for ($currentSlot = $slot; $currentSlot < $locationCount; $currentSlot++) {
            $targetFields = $this->attendanceLocationFieldNames($currentSlot);
            $sourceFields = $this->attendanceLocationFieldNames($currentSlot + 1);

            foreach ($fieldNames as $fieldName) {
                $this->data[$targetFields[$fieldName]] = $this->data[$sourceFields[$fieldName]] ?? null;
            }

            if ($currentSlot === 1) {
                foreach (['province', 'city', 'district', 'postal_code'] as $fieldName) {
                    $this->data[$targetFields[$fieldName]] = null;
                }
            }
        }

        $lastFields = $this->attendanceLocationFieldNames($locationCount);

        foreach ($fieldNames as $fieldName) {
            unset($this->data[$lastFields[$fieldName]]);
        }

        $this->data['attendance_location_count'] = $locationCount - 1;
    }

    public static function canView(Model $tenant): bool
    {
        $user = auth()->user();

        return $user instanceof User
            && (string) $user->tenant_id === (string) $tenant->getKey()
            && ($user->hasRole('admin')
                || $user->hasPermission('tenant.profile.view')
                || $user->hasPermission('tenant.profile.update')
                || $user->hasPermission('tenant.settings.view')
                || $user->hasPermission('tenant.settings.update')
                || $user->hasPermission('tenant.attendance_settings.view')
                || $user->hasPermission('tenant.attendance_settings.update'));
    }

    private function canUpdateProfile(): bool
    {
        $user = auth()->user();

        return $user instanceof User && ($user->hasRole('admin') || $user->hasPermission('tenant.profile.update'));
    }

    private function canUpdateSettings(): bool
    {
        $user = auth()->user();

        return $user instanceof User && ($user->hasRole('admin') || $user->hasPermission('tenant.settings.update'));
    }

    private function canUpdateAttendance(): bool
    {
        $user = auth()->user();

        return $user instanceof User && ($user->hasRole('admin') || $user->hasPermission('tenant.attendance_settings.update'));
    }

    private function canUpdateLocation(): bool
    {
        return $this->canUpdateProfile() || $this->canUpdateAttendance();
    }

    private function canViewLocation(): bool
    {
        return $this->canView($this->tenant);
    }
}
