<?php

namespace App\Filament\App\Pages;

use App\Contracts\AdministrativeRegionProvider;
use App\Exceptions\PhoneNumberValidationException;
use App\Models\LtsZone;
use App\Models\Tenant;
use App\Models\User;
use App\Services\AdministrativeAddressValidator;
use App\Services\DeploymentModePolicy;
use App\Services\LtsZoneResolver;
use App\Services\PhoneNumberNormalizer;
use App\Services\TenantBtnGiroDestinationWriter;
use App\Support\EmailNormalizer;
use App\Support\ImageStorage;
use App\Support\TenantLogoStorage;
use App\Support\TenantTimezone;
use BackedEnum;
use Closure;
use Filament\Actions\Action;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Hidden;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\TimePicker;
use Filament\Forms\Components\Toggle;
use Filament\Infolists\Components\TextEntry;
use Filament\Notifications\Notification;
use Filament\Pages\PageConfiguration;
use Filament\Pages\Tenancy\EditTenantProfile;
use Filament\Panel;
use Filament\Schemas\Components\Actions as SchemaActions;
use Filament\Schemas\Components\Callout;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Tabs;
use Filament\Schemas\Components\Tabs\Tab;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Components\View;
use Filament\Schemas\Schema;
use Filament\Support\Enums\IconSize;
use Filament\Support\Icons\Heroicon;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;
use UnitEnum;

class TenantProfile extends EditTenantProfile
{
    private const MAX_ATTENDANCE_LOCATIONS = 10;

    /**
     * @var array<string, mixed>
     */
    protected array $extraBodyAttributes = [
        'class' => 'ssb-tenant-profile-page',
    ];

    protected static string | BackedEnum | null $navigationIcon = Heroicon::OutlinedBuildingOffice2;

    protected static string | UnitEnum | null $navigationGroup = 'Data Master';

    protected static ?string $navigationLabel = 'Profil Akademi & Pengaturan';

    protected static ?int $navigationSort = -1;

    public static function getLabel(): string
    {
        return 'Profil Akademi & Pengaturan';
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
        return 'Kelola identitas Akademi, absensi, dan pengaturan dasar.';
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
                Tabs::make('Pengaturan Akademi')
                    ->contained(false)
                    ->persistTabInQueryString('pengaturan')
                    ->extraAttributes([
                        'class' => 'ssb-profile-tabs',
                    ])
                    ->tabs([
                        Tab::make('Profil Akademi')
                            ->icon(Heroicon::OutlinedBuildingOffice2)
                            ->schema([
                                Section::make('Profil Akademi')
                                    ->description('Informasi utama Akademi yang digunakan di dashboard dan aplikasi.')
                                    ->icon(Heroicon::OutlinedBuildingOffice2)
                                    ->iconSize(IconSize::Small)
                                    ->schema([
                                        TextInput::make('name')
                                            ->label('Nama Akademi')
                                            ->placeholder('Contoh: Akademi Binna Banua')
                                            ->helperText('Nama ini tampil pada identitas panel admin.')
                                            ->trim()
                                            ->maxLength(150)
                                            ->required()
                                            ->validationMessages([
                                                'required' => 'Nama akademi wajib diisi.',
                                                'max' => 'Nama akademi maksimal 150 karakter.',
                                            ]),
                                        FileUpload::make('logo_path')
                                            ->label('Logo Akademi')
                                            ->image()
                                            ->disk('s3')
                                            ->visibility('public')
                                            ->previewable(false)
                                            ->maxSize(ImageStorage::MAX_SIZE_KB)
                                            ->acceptedFileTypes(ImageStorage::acceptedMimeTypes())
                                            ->helperText(ImageStorage::uploadHelperText())
                                            ->saveUploadedFileUsing(fn (TemporaryUploadedFile $file): string => TenantLogoStorage::store($file))
                                            ->dehydrateStateUsing(fn (mixed $state): mixed => ImageStorage::guardPath($state, TenantLogoStorage::DIRECTORY))
                                            ->disabled(fn (): bool => ! $this->canUpdateProfile())
                                            ->validationMessages([
                                                'image' => 'Logo akademi harus berupa file gambar.',
                                                'max' => 'Ukuran logo akademi melebihi batas maksimal.',
                                                'mimetypes' => 'Format file logo akademi tidak didukung.',
                                            ]),
                                    ])
                                    ->columns(1),
                                Section::make('Identitas Akademi')
                                    ->description('Kelola identitas resmi yang tampil pada profil publik Akademi.')
                                    ->icon(Heroicon::OutlinedIdentification)
                                    ->iconSize(IconSize::Small)
                                    ->schema([
                                        TextInput::make('academy_code')
                                            ->label('ID Akademi')
                                            ->trim()
                                            ->maxLength(30)
                                            ->nullable()
                                            ->validationMessages([
                                                'max' => 'ID Akademi maksimal 30 karakter.',
                                            ]),
                                        TextInput::make('owner_name')
                                            ->label('Pemilik / Ketua / CEO')
                                            ->trim()
                                            ->maxLength(150)
                                            ->nullable()
                                            ->validationMessages([
                                                'max' => 'Nama pemilik / ketua / CEO maksimal 150 karakter.',
                                            ]),
                                        DatePicker::make('founded_at')
                                            ->label('Tanggal Berdiri')
                                            ->native(false)
                                            ->maxDate(fn (): string => TenantTimezone::todayForTenant($this->tenant)->toDateString())
                                            ->nullable()
                                            ->validationMessages([
                                                'date' => 'Tanggal berdiri harus berupa tanggal yang valid.',
                                                'before_or_equal' => 'Tanggal berdiri tidak boleh melebihi hari ini.',
                                            ]),
                                        TextInput::make('short_name')
                                            ->label('Nama Singkatan')
                                            ->trim()
                                            ->maxLength(80)
                                            ->nullable()
                                            ->validationMessages([
                                                'max' => 'Nama singkatan maksimal 80 karakter.',
                                            ]),
                                        TextInput::make('official_nickname')
                                            ->label('Julukan Resmi')
                                            ->trim()
                                            ->maxLength(100)
                                            ->nullable()
                                            ->validationMessages([
                                                'max' => 'Julukan resmi maksimal 100 karakter.',
                                            ]),
                                        Textarea::make('description')
                                            ->label('Deskripsi Akademi')
                                            ->trim()
                                            ->maxLength(2000)
                                            ->rows(3)
                                            ->nullable()
                                            ->columnSpanFull()
                                            ->validationMessages([
                                                'max' => 'Deskripsi akademi maksimal 2000 karakter.',
                                            ]),
                                    ])
                                    ->columns(2),
                                Section::make('Alamat Utama')
                                    ->description('Alamat resmi Akademi yang digunakan pada header dan tanggal kwitansi. Data ini terpisah dari lokasi absensi.')
                                    ->icon(Heroicon::OutlinedMapPin)
                                    ->iconSize(IconSize::Small)
                                    ->schema([
                                        TextInput::make('email')
                                            ->label('Email')
                                            ->placeholder('email@akademi.id')
                                            ->trim()
                                            ->email()
                                            ->maxLength(150)
                                            ->dehydrateStateUsing(fn (mixed $state): ?string => EmailNormalizer::normalize($state))
                                            ->nullable()
                                            ->columnSpanFull()
                                            ->validationMessages([
                                                'email' => 'Format email tidak valid.',
                                                'max' => 'Email maksimal 150 karakter.',
                                            ]),
                                        Textarea::make('main_address')
                                            ->label('Alamat Lengkap')
                                            ->placeholder('Jalan, nomor, dan patokan alamat resmi Akademi')
                                            ->trim()
                                            ->maxLength(1000)
                                            ->rows(3)
                                            ->nullable()
                                            ->columnSpanFull()
                                            ->validationMessages([
                                                'max' => 'Alamat lengkap maksimal 1000 karakter.',
                                            ]),
                                        Select::make('main_province_code')
                                            ->label('Provinsi')
                                            ->placeholder('Pilih provinsi')
                                            ->options(fn (AdministrativeRegionProvider $regions): array => $this->regionSelectOptions($regions->provinces()))
                                            ->searchable()
                                            ->native(false)
                                            ->live()
                                            ->afterStateUpdated(function (Set $set): void {
                                                $set('main_regency_code', null);
                                                $set('main_district_code', null);
                                                $set('main_village_code', null);
                                                $set('main_postal_code', null);
                                            })
                                            ->required(fn (Get $get): bool => $this->hasAnyMainRegionSelection($get))
                                            ->helperText(fn (): string => $this->provinceHelperText())
                                            ->validationMessages([
                                                'required' => 'Provinsi wajib dipilih.',
                                            ]),
                                        Select::make('main_regency_code')
                                            ->label('Kota/Kabupaten')
                                            ->placeholder('Pilih kota/kabupaten')
                                            ->options(fn (Get $get, AdministrativeRegionProvider $regions): array => filled($get('main_province_code'))
                                                ? $this->regionSelectOptions($regions->regencies((string) $get('main_province_code')))
                                                : [])
                                            ->searchable()
                                            ->native(false)
                                            ->live()
                                            ->disabled(fn (Get $get): bool => blank($get('main_province_code')))
                                            ->afterStateUpdated(function (Set $set): void {
                                                $set('main_district_code', null);
                                                $set('main_village_code', null);
                                                $set('main_postal_code', null);
                                            })
                                            ->required(fn (Get $get): bool => $this->hasAnyMainRegionSelection($get))
                                            ->validationMessages([
                                                'required' => 'Kota/Kabupaten wajib dipilih sesuai provinsi.',
                                            ]),
                                        Select::make('main_district_code')
                                            ->label('Kecamatan')
                                            ->placeholder('Pilih kecamatan')
                                            ->options(fn (Get $get, AdministrativeRegionProvider $regions): array => filled($get('main_regency_code'))
                                                ? $this->regionSelectOptions($regions->districts((string) $get('main_regency_code')))
                                                : [])
                                            ->searchable()
                                            ->native(false)
                                            ->live()
                                            ->disabled(fn (Get $get): bool => blank($get('main_regency_code')))
                                            ->afterStateUpdated(function (Set $set): void {
                                                $set('main_village_code', null);
                                                $set('main_postal_code', null);
                                            })
                                            ->required(fn (Get $get): bool => $this->hasAnyMainRegionSelection($get))
                                            ->validationMessages([
                                                'required' => 'Kecamatan wajib dipilih sesuai kota/kabupaten.',
                                            ]),
                                        Select::make('main_village_code')
                                            ->label('Desa/Kelurahan')
                                            ->placeholder('Pilih desa/kelurahan')
                                            ->options(fn (Get $get, AdministrativeRegionProvider $regions): array => filled($get('main_district_code'))
                                                ? $this->regionSelectOptions($regions->villages((string) $get('main_district_code')))
                                                : [])
                                            ->searchable()
                                            ->native(false)
                                            ->live()
                                            ->disabled(fn (Get $get): bool => blank($get('main_district_code')))
                                            ->afterStateUpdated(function (?string $state, Set $set, AdministrativeRegionProvider $regions): void {
                                                $set('main_postal_code', filled($state) ? ($regions->findVillage($state)['postal_code'] ?? null) : null);
                                            })
                                            ->required(fn (Get $get): bool => $this->hasAnyMainRegionSelection($get))
                                            ->validationMessages([
                                                'required' => 'Desa/Kelurahan wajib dipilih sesuai kecamatan.',
                                            ]),
                                        TextInput::make('main_postal_code')
                                            ->label('Kode Pos')
                                            ->trim()
                                            ->inputMode('numeric')
                                            ->extraInputAttributes([
                                                'inputmode' => 'numeric',
                                                'pattern' => '[0-9]*',
                                                'oninput' => "this.value = this.value.replace(/[^0-9]/g, '')",
                                            ])
                                            ->regex('/^\d{5}$/')
                                            ->maxLength(5)
                                            ->nullable()
                                            ->helperText('Terisi otomatis dari desa/kelurahan dan dapat disesuaikan (5 digit angka).')
                                            ->validationMessages([
                                                'regex' => 'Kode pos harus terdiri dari 5 digit angka.',
                                                'max' => 'Kode pos harus terdiri dari 5 digit angka.',
                                            ]),
                                        TextEntry::make('competition_zone_preview')
                                            ->label('Zona Wilayah Kompetisi')
                                            ->state(fn (Get $get, LtsZoneResolver $zoneResolver): string => $this->competitionZonePreviewText($get('main_regency_code'), $zoneResolver))
                                            ->badge()
                                            ->color(fn (Get $get, LtsZoneResolver $zoneResolver): string => $this->competitionZonePreviewColor($get('main_regency_code'), $zoneResolver))
                                            ->helperText('Zona kompetisi mengikuti Kota/Kabupaten untuk menentukan kompetisi LTS yang dapat diikuti SSB ini.')
                                            ->columnSpanFull(),
                                    ])
                                    ->columns(2),
                                Section::make('Informasi Kontak')
                                    ->description('Gunakan kontak aktif untuk kebutuhan komunikasi Akademi.')
                                    ->icon(Heroicon::OutlinedPhone)
                                    ->iconSize(IconSize::Small)
                                    ->schema([
                                        TextInput::make('phone')
                                            ->label('Telepon Resmi Akademi')
                                            ->placeholder('08xxxxxxxxxx')
                                            ->helperText('Nomor resmi organisasi Akademi. Masukkan angka 0–9 saja.')
                                            ->trim()
                                            ->maxLength(30)
                                            ->rules([
                                                'regex:/^[0-9]+$/',
                                                fn (): Closure => function (string $attribute, mixed $value, Closure $fail): void {
                                                    if (! $this->isValidAcademyPhone($value)) {
                                                        $fail('Format telepon resmi Akademi tidak valid. Gunakan nomor Indonesia yang benar.');
                                                    }
                                                },
                                            ])
                                            ->formatStateUsing(function (mixed $state): string {
                                                $digits = preg_replace('/[^0-9]/', '', (string) $state);

                                                return str_starts_with($digits, '62') ? '0' . substr($digits, 2) : $digits;
                                            })
                                            ->extraInputAttributes([
                                                'inputmode' => 'numeric',
                                                'pattern' => '[0-9]*',
                                                'oninput' => "this.value = this.value.replace(/[^0-9]/g, '')",
                                            ])
                                            ->validationMessages([
                                                'regex' => 'Telepon resmi Akademi hanya boleh berisi angka 0–9.',
                                                'max' => 'Telepon resmi Akademi maksimal 30 digit.',
                                            ])
                                            ->nullable(),
                                        Repeater::make('admin_contacts')
                                            ->label('Daftar Kontak')
                                            ->schema([
                                                Hidden::make('contact_id'),
                                                TextInput::make('name')
                                                    ->label('Nama / Label Kontak')
                                                    ->placeholder('Kontak Utama, Admin 1, Finance')
                                                    ->trim()
                                                    ->required()
                                                    ->maxLength(100)
                                                    ->validationMessages([
                                                        'required' => 'Nama / label kontak wajib diisi.',
                                                        'max' => 'Nama / label kontak maksimal 100 karakter.',
                                                    ]),
                                                TextInput::make('number')
                                                    ->label('Nomor')
                                                    ->placeholder('08xxxxxxxxxx')
                                                    ->helperText('Hanya angka 0–9.')
                                                    ->trim()
                                                    ->required()
                                                    ->maxLength(30)
                                                    ->rules([
                                                        'regex:/^[0-9]+$/',
                                                        fn (): Closure => function (string $attribute, mixed $value, Closure $fail): void {
                                                            if (! $this->isValidAcademyPhone($value)) {
                                                                $fail('Format nomor kontak tidak valid. Gunakan nomor Indonesia yang benar.');
                                                            }
                                                        },
                                                    ])
                                                    ->formatStateUsing(fn (mixed $state): string => preg_replace('/[^0-9]/', '', (string) $state))
                                                    ->extraInputAttributes([
                                                        'inputmode' => 'numeric',
                                                        'pattern' => '[0-9]*',
                                                        'oninput' => "this.value = this.value.replace(/[^0-9]/g, '')",
                                                    ])
                                                    ->validationMessages([
                                                        'required' => 'Nomor kontak wajib diisi.',
                                                        'regex' => 'Nomor kontak hanya boleh berisi angka 0–9.',
                                                        'max' => 'Nomor kontak maksimal 30 digit.',
                                                    ]),
                                            ])
                                            ->columns(2)
                                            ->addActionLabel('Tambah Kontak')
                                            ->columnSpanFull(),
                                    ])
                                    ->columnSpanFull(),
                                SchemaActions::make([
                                    Action::make('saveAcademyProfile')
                                        ->label('Simpan Profil Akademi')
                                        ->icon(Heroicon::OutlinedCheck)
                                        ->visible(fn (): bool => $this->canUpdateProfile())
                                        ->action(function (): void {
                                            $this->saveTab('Profil Akademi');
                                        }),
                                ])->alignEnd(),
                            ]),
                        Tab::make('Pengaturan Absensi')
                            ->icon(Heroicon::OutlinedClock)
                            ->schema([
                                Section::make('Lokasi Absensi')
                                    ->description('Kelola titik lokasi yang diperbolehkan untuk absensi Official, pelatih, dan siswa, maksimal 10 titik. Titik Lokasi 1 juga menjadi lokasi utama SSB di halaman detail SSB.')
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
                                            ->required()
                                            ->validationMessages([
                                                'required' => 'Jam masuk kerja wajib diisi.',
                                            ]),
                                        TextInput::make('late_tolerance_minutes')
                                            ->label('Toleransi Keterlambatan')
                                            ->helperText('Batas waktu setelah jam masuk sebelum status menjadi terlambat.')
                                            ->numeric()
                                            ->integer()
                                            ->minValue(0)
                                            ->maxValue(1440)
                                            ->suffix('menit')
                                            ->required()
                                            ->validationMessages([
                                                'required' => 'Toleransi keterlambatan wajib diisi.',
                                                'integer' => 'Toleransi keterlambatan harus berupa bilangan bulat.',
                                                'numeric' => 'Toleransi keterlambatan harus berupa angka.',
                                                'min' => 'Toleransi keterlambatan minimal 0 menit.',
                                                'max' => 'Toleransi keterlambatan maksimal 1440 menit.',
                                            ]),
                                        TextInput::make('attendance_radius_meters')
                                            ->label('Radius Absensi')
                                            ->helperText('Jarak maksimal Official dari salah satu titik lokasi Akademi.')
                                            ->numeric()
                                            ->integer()
                                            ->minValue(1)
                                            ->maxValue(50000)
                                            ->suffix('meter')
                                            ->required()
                                            ->validationMessages([
                                                'required' => 'Radius absensi wajib diisi.',
                                                'integer' => 'Radius absensi harus berupa bilangan bulat.',
                                                'numeric' => 'Radius absensi harus berupa angka.',
                                                'min' => 'Radius absensi minimal 1 meter.',
                                                'max' => 'Radius absensi maksimal 50000 meter.',
                                            ]),
                                        Toggle::make('attendance_require_selfie')->label('Wajib selfie'),
                                    ])
                                    ->columns(3),
                                Section::make('Konfigurasi Absensi Siswa')
                                    ->description('Pengaturan absen mandiri siswa lewat scan QR atau selfie pada sesi latihan.')
                                    ->icon(Heroicon::OutlinedUserGroup)
                                    ->iconSize(IconSize::Small)
                                    ->schema([
                                        TextInput::make('student_late_tolerance_minutes')
                                            ->label('Toleransi Keterlambatan Siswa')
                                            ->helperText('Dihitung dari jam mulai tiap sesi latihan. Isi 0 bila siswa langsung terlambat setelah jam mulai.')
                                            ->numeric()
                                            ->integer()
                                            ->minValue(0)
                                            ->maxValue(240)
                                            ->suffix('menit')
                                            ->required()
                                            ->validationMessages([
                                                'required' => 'Toleransi keterlambatan siswa wajib diisi.',
                                                'integer' => 'Toleransi keterlambatan siswa harus berupa bilangan bulat.',
                                                'numeric' => 'Toleransi keterlambatan siswa harus berupa angka.',
                                                'min' => 'Toleransi keterlambatan siswa minimal 0 menit.',
                                                'max' => 'Toleransi keterlambatan siswa maksimal 240 menit.',
                                            ]),
                                    ])
                                    ->columns(3),
                                SchemaActions::make([
                                    Action::make('saveAttendanceSettings')
                                        ->label('Simpan Pengaturan Absensi')
                                        ->icon(Heroicon::OutlinedCheck)
                                        ->visible(fn (): bool => $this->canUpdateLocation() || $this->canUpdateAttendance())
                                        ->action(function (): void {
                                            $this->saveTab('Pengaturan Absensi');
                                        }),
                                ])->alignEnd(),
                            ]),
                        Tab::make('Pengaturan Umum')
                            ->icon(Heroicon::OutlinedCog6Tooth)
                            ->schema([
                                Section::make('Konfigurasi Umum')
                                    ->description('Tentukan pengaturan dasar yang digunakan oleh panel Akademi.')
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
                                            ->in(['Asia/Jakarta', 'Asia/Makassar', 'Asia/Jayapura'])
                                            ->default(TenantTimezone::DEFAULT)
                                            ->native(false)
                                            ->searchable()
                                            ->required()
                                            ->validationMessages([
                                                'required' => 'Zona waktu wajib dipilih.',
                                                'in' => 'Zona waktu yang dipilih tidak valid.',
                                            ]),
                                    ])
                                    ->columns([
                                        'default' => 1,
                                        'sm' => 2,
                                    ]),
                                SchemaActions::make([
                                    Action::make('saveGeneralSettings')
                                        ->label('Simpan Pengaturan Umum')
                                        ->icon(Heroicon::OutlinedCheck)
                                        ->visible(fn (): bool => $this->canUpdateSettings())
                                        ->action(function (): void {
                                            $this->saveTab('Pengaturan Umum');
                                        }),
                                ])->alignEnd(),
                            ]),
                        Tab::make('Rekening Penerimaan')
                            ->icon(Heroicon::OutlinedBanknotes)
                            ->visible(fn (): bool => app(DeploymentModePolicy::class)->tenantReceivingAccountEnabled())
                            ->schema([
                                Section::make('BTN Giro Tujuan')
                                    ->description('Simpan rekening penerimaan BTN untuk pembayaran siswa. Data tersimpan langsung di SIMS-SSB; tidak ada pemeriksaan atau persetujuan bank pada tahap ini.')
                                    ->icon(Heroicon::OutlinedBanknotes)
                                    ->iconSize(IconSize::Small)
                                    ->schema([
                                        Select::make('giro_bank_identifier')
                                            ->label('Bank')
                                            ->options(['BTN' => 'BTN'])
                                            ->in(['BTN'])
                                            ->default('BTN')
                                            ->required()
                                            ->validationMessages([
                                                'required' => 'Bank penerimaan wajib dipilih.',
                                                'in' => 'Bank penerimaan harus BTN.',
                                            ]),
                                        TextInput::make('giro_account_number')
                                            ->label('Nomor Rekening Giro BTN')
                                            ->trim()
                                            ->inputMode('numeric')
                                            ->regex('/^\d+$/')
                                            ->maxLength(16)
                                            ->nullable()
                                            ->helperText(fn (): string => $this->savedGiroAccountNumber())
                                            ->validationMessages([
                                                'regex' => 'Nomor Rekening Giro BTN hanya boleh berisi angka.',
                                                'max' => 'Nomor Rekening Giro BTN maksimal 16 digit.',
                                            ]),
                                        TextInput::make('giro_account_name')
                                            ->label('Nama pemilik rekening')
                                            ->trim()
                                            ->maxLength(150)
                                            ->nullable()
                                            ->helperText('Kosongkan kedua kolom rekening untuk mempertahankan data tersimpan.')
                                            ->validationMessages([
                                                'max' => 'Nama pemilik rekening maksimal 150 karakter.',
                                            ]),
                                    ])
                                    ->columns(2),
                                SchemaActions::make([
                                    Action::make('saveReceivingAccount')
                                        ->label('Simpan Rekening Penerimaan')
                                        ->icon(Heroicon::OutlinedCheck)
                                        ->visible(fn (): bool => $this->canUpdateProfile())
                                        ->action(function (): void {
                                            $this->saveTab('Rekening Penerimaan');
                                        }),
                                ])->alignEnd(),
                            ]),
                    ]),
            ]);
    }

    public function save(): void
    {
        Notification::make()
            ->warning()
            ->title('Gunakan tombol simpan pada tab yang ingin disimpan.')
            ->send();
    }

    /**
     * @return array<Action>
     */
    protected function getFormActions(): array
    {
        return [];
    }

    private function saveTab(string $tabLabel): void
    {
        $tabs = collect($this->form->getComponents())
            ->first(fn ($component): bool => $component instanceof Tabs);

        abort_unless($tabs instanceof Tabs, 500);

        $tab = collect($tabs->getChildSchema()?->getComponents() ?? [])
            ->first(fn ($component): bool => $component instanceof Tab && $component->getLabel() === $tabLabel);

        abort_unless($tab instanceof Tab, 404);

        try {
            $data = $tab->getChildSchema()?->getState() ?? [];

            if ($tabLabel === 'Profil Akademi') {
                Validator::make(
                    $data,
                    [
                        'name' => ['required', 'string', 'max:150'],
                        'admin_contacts' => ['nullable', 'array'],
                        'admin_contacts.*.name' => ['required', 'string', 'max:100'],
                        'admin_contacts.*.number' => ['required', 'string', 'max:30', 'regex:/^[0-9]+$/'],
                    ],
                    [
                        'name.required' => 'Nama akademi wajib diisi.',
                        'name.max' => 'Nama akademi maksimal 150 karakter.',
                        'admin_contacts.*.name.required' => 'Nama / label kontak wajib diisi.',
                        'admin_contacts.*.name.max' => 'Nama / label kontak maksimal 100 karakter.',
                        'admin_contacts.*.number.required' => 'Nomor kontak wajib diisi.',
                        'admin_contacts.*.number.max' => 'Nomor kontak maksimal 30 digit.',
                        'admin_contacts.*.number.regex' => 'Nomor kontak hanya boleh berisi angka 0–9.',
                    ],
                )->validate();
                $this->validateAcademyContactNumbers($data);
                $this->validateMainAdministrativeAddress($data);
                $data = $this->preserveExistingAcademyPhone($data);
            }

            DB::transaction(fn (): Model => $this->handleRecordUpdate($this->tenant, $data));
        } catch (ValidationException $exception) {
            $errors = $exception->errors();
            $hasUnprefixedKey = collect(array_keys($errors))
                ->contains(fn (string $key): bool => ! str_starts_with($key, 'data.'));
            $firstMessage = collect($errors)->flatten()->first();

            Notification::make()
                ->danger()
                ->title("Gagal menyimpan {$tabLabel}")
                ->body(is_string($firstMessage) && $firstMessage !== '' ? $firstMessage : 'Periksa kembali kolom yang tidak sesuai.')
                ->send();

            if (! $hasUnprefixedKey) {
                throw $exception;
            }

            throw ValidationException::withMessages($this->prefixFormValidationErrors($errors));
        }

        Notification::make()
            ->success()
            ->title("{$tabLabel} berhasil disimpan.")
            ->send();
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
                ->trim()
                ->maxLength(100)
                ->required($isConfigured)
                ->validationMessages([
                    'required' => "Nama Titik Lokasi {$slot} wajib diisi.",
                    'max' => "Nama Titik Lokasi {$slot} maksimal 100 karakter.",
                ]),
            TextInput::make($fields['address'])
                ->label($isPrimary ? 'Alamat Lengkap' : 'Alamat atau Patokan')
                ->placeholder($isPrimary ? 'Jalan, nomor, dan patokan lokasi' : 'Alamat atau keterangan titik lokasi')
                ->trim()
                ->maxLength(1000)
                ->required($isPrimary)
                ->validationMessages([
                    'required' => 'Alamat lengkap lokasi wajib diisi.',
                    'max' => 'Alamat lokasi maksimal 1000 karakter.',
                ]),
        ];

        if ($isPrimary) {
            $schema = [
                Callout::make('Titik Lokasi 1 adalah lokasi utama SSB')
                    ->description('Alamat dan titik peta pada Titik Lokasi 1 dijadikan lokasi utama SSB Anda dan ditampilkan pada peta di halaman detail SSB (portal publik). Titik Lokasi 1 tetap berlaku sebagai lokasi absensi, sama seperti titik lokasi lainnya.')
                    ->info()
                    ->columnSpanFull(),
                $schema[1]->columnSpanFull(),
                $schema[0],
                TextInput::make($fields['province'])
                    ->label('Provinsi')
                    ->trim()
                    ->maxLength(100)
                    ->nullable()
                    ->validationMessages([
                        'max' => 'Provinsi maksimal 100 karakter.',
                    ]),
                TextInput::make($fields['city'])
                    ->label('Kota/Kabupaten')
                    ->trim()
                    ->maxLength(100)
                    ->nullable()
                    ->validationMessages([
                        'max' => 'Kota/Kabupaten maksimal 100 karakter.',
                    ]),
                TextInput::make($fields['district'])
                    ->label('Kecamatan')
                    ->trim()
                    ->maxLength(100)
                    ->nullable()
                    ->validationMessages([
                        'max' => 'Kecamatan maksimal 100 karakter.',
                    ]),
                TextInput::make($fields['postal_code'])
                    ->label('Kode Pos')
                    ->trim()
                    ->inputMode('numeric')
                    ->regex('/^\d{5}$/')
                    ->maxLength(5)
                    ->nullable()
                    ->validationMessages([
                        'regex' => 'Kode pos harus terdiri dari 5 digit angka.',
                        'max' => 'Kode pos harus terdiri dari 5 digit angka.',
                    ]),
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
            ->minValue(-90)
            ->maxValue(90)
            ->helperText($isPrimary ? 'Bisa diisi manual jika Google Maps belum tersedia.' : null)
            ->required($isConfigured)
            ->validationMessages([
                'required' => "Latitude Titik Lokasi {$slot} wajib diisi.",
                'numeric' => "Latitude Titik Lokasi {$slot} harus berupa angka.",
                'min' => "Latitude Titik Lokasi {$slot} minimal -90.",
                'max' => "Latitude Titik Lokasi {$slot} maksimal 90.",
            ]);
        $schema[] = TextInput::make($fields['longitude'])
            ->label('Longitude')
            ->numeric()
            ->minValue(-180)
            ->maxValue(180)
            ->required($isConfigured)
            ->validationMessages([
                'required' => "Longitude Titik Lokasi {$slot} wajib diisi.",
                'numeric' => "Longitude Titik Lokasi {$slot} harus berupa angka.",
                'min' => "Longitude Titik Lokasi {$slot} minimal -180.",
                'max' => "Longitude Titik Lokasi {$slot} maksimal 180.",
            ]);

        return Tab::make("Titik Lokasi {$slot}")
            ->icon($isPrimary ? Heroicon::OutlinedMap : Heroicon::OutlinedMapPin)
            ->schema([
                Section::make($isPrimary ? 'Informasi Lokasi Akademi' : "Informasi Titik Lokasi {$slot}")
                    ->iconSize(IconSize::Small)
                    ->description($isPrimary
                        ? 'Lengkapi alamat Akademi dan tentukan titik lokasi melalui Google Maps.'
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
            6 => 'location_six_',
            7 => 'location_seven_',
            8 => 'location_eight_',
            9 => 'location_nine_',
            10 => 'location_ten_',
            default => throw new InvalidArgumentException('Lokasi absensi maksimal 10 titik.'),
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
        $tenant = $this->tenant;
        abort_unless($tenant instanceof Tenant, 404);

        $tenant->loadMissing(['settings', 'attendanceSettings', 'locations', 'btnGiroDestination']);
        $settings = $tenant->settings;
        $attendance = $tenant->attendanceSettings;
        $locations = $tenant->locations->keyBy('slot');
        $primaryLocation = $locations->get(1);
        $locationCount = max(1, min(self::MAX_ATTENDANCE_LOCATIONS, (int) ($locations->max('slot') ?? 1)));
        $defaults = [
            'attendance_location_count' => $locationCount,
            'timezone' => $settings?->timezone ?: TenantTimezone::DEFAULT,
            'location_address' => $primaryLocation?->address ?? $tenant->address,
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
            'student_late_tolerance_minutes' => $attendance?->student_late_tolerance_minutes ?? 0,
            'attendance_radius_meters' => $attendance?->radius_meters,
            'attendance_require_selfie' => $attendance?->require_selfie,
        ];

        $contacts = collect($tenant->admin_contacts ?? [])
            ->map(function (array $contact): ?array {
                $type = $contact['type'] ?? null;
                $name = $contact['name'] ?? $contact['label'] ?? null;
                $number = $contact['number'] ?? ($type === 'phone' ? ($contact['value'] ?? null) : null);

                if (! filled($number)) {
                    return null;
                }

                return [
                    ...(isset($contact['contact_id']) ? ['contact_id' => $contact['contact_id']] : []),
                    'name' => filled($name) ? $name : 'Kontak Admin',
                    'number' => $number,
                ];
            })
            ->filter()
            ->values();

        $data['admin_contacts'] = $contacts->all();
        $giroDestination = $tenant->btnGiroDestination;
        $data['giro_bank_identifier'] = $giroDestination?->bank_identifier ?? 'BTN';
        $data['giro_account_number'] = $giroDestination?->account_number_encrypted;
        $data['giro_account_name'] = $giroDestination?->account_name_encrypted;

        if (! filled($data['email'] ?? null)) {
            $legacyEmail = collect($tenant->admin_contacts ?? [])
                ->first(fn (array $contact): bool => ($contact['type'] ?? null) === 'email');

            if (filled($legacyEmail['value'] ?? null)) {
                $data['email'] = $legacyEmail['value'];
            }
        }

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

        abort_unless((string) $user->tenant_id === (string) $tenant->getKey(), 403);

        $hasLocationData = array_key_exists('attendance_location_count', $data);
        $locationCount = max(1, min(self::MAX_ATTENDANCE_LOCATIONS, (int) ($data['attendance_location_count'] ?? 1)));

        if ($this->canUpdateLocation() && $hasLocationData) {
            $coordinateRules = [];
            $coordinateAttributes = [];

            for ($slot = 1; $slot <= $locationCount; $slot++) {
                $fields = $this->attendanceLocationFieldNames($slot);
                $coordinateRules[$fields['latitude']] = ['required', 'numeric', 'between:-90,90'];
                $coordinateRules[$fields['longitude']] = ['required', 'numeric', 'between:-180,180'];
                $coordinateAttributes[$fields['latitude']] = 'latitude';
                $coordinateAttributes[$fields['longitude']] = 'longitude';
            }

            Validator::make(
                $data,
                $coordinateRules,
                [
                    'required' => ':attribute wajib diisi.',
                    'numeric' => ':attribute harus berupa angka.',
                    'between' => ':attribute harus berada di antara :min sampai :max.',
                ],
                $coordinateAttributes,
            )->validate();
        }

        $profileFieldNames = [
            'name',
            'email',
            'logo_path',
            'academy_code',
            'owner_name',
            'founded_at',
            'short_name',
            'official_nickname',
            'description',
            'phone',
            'admin_contacts',
            'main_address',
            'main_province_code',
            'main_province',
            'main_regency_code',
            'main_city',
            'main_district_code',
            'main_district',
            'main_village_code',
            'main_village',
            'main_postal_code',
            'lts_zone_id',
        ];

        $profileData = array_intersect_key($data, array_flip($profileFieldNames));

        if ($this->canUpdateProfile() && $profileData !== []) {
            if (array_key_exists('admin_contacts', $profileData)) {
                $profileData['admin_contacts'] = $this->normalizeAdminContacts($profileData['admin_contacts']);
            }

            if ($this->hasMainRegionCodeFields($profileData)) {
                $this->validateMainAdministrativeAddress($profileData);
                $profileData = $this->resolveMainAdministrativeFields($tenant, $profileData);
            }

            $tenant->update($profileData);
        }

        if (
            $this->canUpdateProfile()
            && (array_key_exists('giro_account_number', $data) || array_key_exists('giro_account_name', $data))
        ) {
            app(TenantBtnGiroDestinationWriter::class)->save(
                $tenant,
                filled($data['giro_account_number'] ?? null) ? (string) $data['giro_account_number'] : null,
                filled($data['giro_account_name'] ?? null) ? (string) $data['giro_account_name'] : null,
                $user,
            );
        }

        $primaryLatitude = $this->normalizeCoordinate($data['maps_latitude'] ?? null);
        $primaryLongitude = $this->normalizeCoordinate($data['maps_longitude'] ?? null);

        if ($this->canUpdateLocation() && $hasLocationData) {
            $tenant->locations()->where('slot', '>', $locationCount)->delete();
            $existingLocations = $tenant->locations()
                ->whereIn('slot', range(1, $locationCount))
                ->get()
                ->keyBy('slot');
            $now = now();
            $locationRows = [];

            for ($slot = 1; $slot <= $locationCount; $slot++) {
                $fields = $this->attendanceLocationFieldNames($slot);
                $latitude = $this->normalizeCoordinate($data[$fields['latitude']] ?? null);
                $longitude = $this->normalizeCoordinate($data[$fields['longitude']] ?? null);

                abort_unless($latitude !== null && $longitude !== null, 422);

                $existingLocation = $existingLocations->get($slot);
                $locationRows[] = [
                    'id' => $existingLocation?->getKey() ?? (string) Str::uuid(),
                    'tenant_id' => $tenant->getKey(),
                    'slot' => $slot,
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
                    'created_at' => $existingLocation?->created_at ?? $now,
                    'updated_at' => $now,
                ];

                if ($slot === 1) {
                    $primaryLatitude = $latitude;
                    $primaryLongitude = $longitude;
                }
            }

            $tenant->locations()->upsert(
                $locationRows,
                ['tenant_id', 'slot'],
                [
                    'name',
                    'address',
                    'province',
                    'city',
                    'district',
                    'postal_code',
                    'maps_place_id',
                    'maps_formatted_address',
                    'maps_embed_url',
                    'maps_latitude',
                    'maps_longitude',
                    'updated_at',
                ],
            );
        }

        if ($this->canUpdateSettings() && array_key_exists('timezone', $data)) {
            $tenant->settings()->updateOrCreate([], [
                'timezone' => $data['timezone'],
            ]);
        }

        $attendanceFieldNames = [
            'work_start_time',
            'late_tolerance_minutes',
            'student_late_tolerance_minutes',
            'attendance_radius_meters',
            'attendance_require_selfie',
        ];

        if ($this->canUpdateAttendance() && array_intersect($attendanceFieldNames, array_keys($data)) !== []) {
            $tenant->attendanceSettings()->updateOrCreate([], [
                'latitude' => $primaryLatitude,
                'longitude' => $primaryLongitude,
                'work_start_time' => $data['work_start_time'],
                'late_tolerance_minutes' => $data['late_tolerance_minutes'],
                'student_late_tolerance_minutes' => $data['student_late_tolerance_minutes'] ?? 0,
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

    /** @param array<string, mixed> $data */
    private function validateAcademyContactNumbers(array $data): void
    {
        $phone = $data['phone'] ?? null;
        $existingPhone = (string) ($this->tenant->phone ?? '');
        $matchesExistingPhone = $existingPhone !== ''
            && (
                $existingPhone === (string) $phone
                || preg_replace('/[^0-9]/', '', $existingPhone) === (string) $phone
            );
        $contacts = $data['admin_contacts'] ?? [];

        $existingContacts = array_values($this->tenant->admin_contacts ?? []);
        $rules = [
            'phone' => $matchesExistingPhone
                ? ['nullable', 'string']
                : ['nullable', 'string', 'regex:/^[0-9]+$/'],
            'admin_contacts' => ['array'],
        ];
        $position = 0;

        foreach (is_array($contacts) ? $contacts : [] as $index => $contact) {
            $contactId = is_array($contact) ? ($contact['contact_id'] ?? null) : null;
            $existingContact = collect($existingContacts)->first(
                fn (array $existing): bool => filled($contactId)
                    && (string) ($existing['contact_id'] ?? '') === (string) $contactId,
            );
            $existingContact ??= $existingContacts[$position] ?? null;
            $existingNumber = is_array($existingContact) ? (string) ($existingContact['number'] ?? '') : '';
            $submittedNumber = is_array($contact) ? (string) ($contact['number'] ?? '') : '';
            $matchesExistingNumber = $existingNumber !== ''
                && (
                    $existingNumber === $submittedNumber
                    || preg_replace('/[^0-9]/', '', $existingNumber) === $submittedNumber
                );

            $rules["admin_contacts.{$index}.number"] = $matchesExistingNumber
                ? ['required', 'string']
                : ['required', 'string', 'regex:/^[0-9]+$/'];
            $position++;
        }

        Validator::make(
            [
                'phone' => $phone,
                'admin_contacts' => $contacts,
            ],
            $rules,
            [
                'phone.regex' => 'Telepon resmi Akademi hanya boleh berisi angka 0–9.',
                'admin_contacts.*.number.required' => 'Nomor kontak wajib diisi.',
                'admin_contacts.*.number.regex' => 'Nomor kontak hanya boleh berisi angka 0–9.',
            ],
            [
                'phone' => 'telepon resmi Akademi',
                'admin_contacts.*.number' => 'nomor kontak aktif',
            ],
        )->validate();
    }

    private function isValidAcademyPhone(mixed $value): bool
    {
        if (blank($value)) {
            return true;
        }

        try {
            app(PhoneNumberNormalizer::class)->normalize((string) $value, 'ID');

            return true;
        } catch (PhoneNumberValidationException) {
            return false;
        }
    }

    /**
     * @param  list<array{code: string, name: string, postal_code?: ?string}>  $rows
     * @return array<string, string>
     */
    private function regionSelectOptions(array $rows): array
    {
        $options = [];

        foreach ($rows as $row) {
            $options[(string) $row['code']] = $row['name'];
        }

        return $options;
    }

    private function hasAnyMainRegionSelection(Get $get): bool
    {
        return filled($get('main_province_code'))
            || filled($get('main_regency_code'))
            || filled($get('main_district_code'))
            || filled($get('main_village_code'));
    }

    private function provinceHelperText(): string
    {
        $tenant = $this->tenant;

        if (! $tenant instanceof Tenant || filled($tenant->main_province_code)) {
            return 'Pilih Provinsi hingga Desa/Kelurahan sesuai data wilayah resmi.';
        }

        $legacySummary = collect([
            $tenant->main_district,
            $tenant->main_city,
            $tenant->main_province,
        ])->filter(fn (mixed $part): bool => filled($part))->implode(', ');

        return filled($legacySummary)
            ? "Wilayah tersimpan sebelumnya: {$legacySummary}. Pilih ulang dari dropdown agar tersinkronisasi dengan zona kompetisi."
            : 'Pilih Provinsi hingga Desa/Kelurahan sesuai data wilayah resmi.';
    }

    private function competitionZonePreviewText(mixed $regencyCode, LtsZoneResolver $zoneResolver): string
    {
        if (! is_string($regencyCode) || trim($regencyCode) === '') {
            return 'Belum ditentukan — pilih wilayah hingga Kota/Kabupaten';
        }

        $zone = $zoneResolver->resolveForRegency($regencyCode);

        if (! $zone instanceof LtsZone) {
            return 'Belum tercakup oleh zona kompetisi LTS aktif';
        }

        $regionName = $zone->region?->name;

        return filled($regionName)
            ? "{$regionName} — {$zone->name}"
            : $zone->name;
    }

    private function competitionZonePreviewColor(mixed $regencyCode, LtsZoneResolver $zoneResolver): string
    {
        if (! is_string($regencyCode) || trim($regencyCode) === '') {
            return 'gray';
        }

        return $zoneResolver->resolveForRegency($regencyCode) instanceof LtsZone ? 'success' : 'warning';
    }

    /** @param array<string, mixed> $data */
    private function hasMainRegionCodeFields(array $data): bool
    {
        return array_key_exists('main_province_code', $data)
            || array_key_exists('main_regency_code', $data)
            || array_key_exists('main_district_code', $data)
            || array_key_exists('main_village_code', $data);
    }

    /** @param array<string, mixed> $data */
    private function validateMainAdministrativeAddress(array $data): void
    {
        $fields = [
            'main_province_code' => 'Provinsi wajib dipilih.',
            'main_regency_code' => 'Kota/Kabupaten wajib dipilih sesuai provinsi.',
            'main_district_code' => 'Kecamatan wajib dipilih sesuai kota/kabupaten.',
            'main_village_code' => 'Desa/Kelurahan wajib dipilih sesuai kecamatan.',
        ];
        $hasAnyCode = collect(array_keys($fields))
            ->contains(fn (string $key): bool => filled($data[$key] ?? null));

        if (! $hasAnyCode) {
            return;
        }

        $missingErrors = [];

        foreach ($fields as $key => $message) {
            if (blank($data[$key] ?? null)) {
                $missingErrors[$key] = [$message];
            }
        }

        $addressErrors = app(AdministrativeAddressValidator::class)->errors([
            'address_line' => $data['main_address'] ?? null,
            'province_code' => $data['main_province_code'] ?? null,
            'regency_code' => $data['main_regency_code'] ?? null,
            'district_code' => $data['main_district_code'] ?? null,
            'village_code' => $data['main_village_code'] ?? null,
            'postal_code' => $data['main_postal_code'] ?? null,
        ]);

        $keyMap = [
            'address_line' => 'main_address',
            'province_code' => 'main_province_code',
            'regency_code' => 'main_regency_code',
            'district_code' => 'main_district_code',
            'village_code' => 'main_village_code',
            'postal_code' => 'main_postal_code',
        ];

        $mappedErrors = $missingErrors;

        foreach ($addressErrors as $sourceKey => $messages) {
            $targetKey = $keyMap[$sourceKey] ?? $sourceKey;
            $mappedErrors[$targetKey] ??= $messages;
        }

        if ($mappedErrors !== []) {
            throw ValidationException::withMessages($mappedErrors);
        }
    }

    /**
     * @param  array<string, mixed>  $profileData
     * @return array<string, mixed>
     */
    private function resolveMainAdministrativeFields(Tenant $tenant, array $profileData): array
    {
        $provinceCode = filled($profileData['main_province_code'] ?? null)
            ? (string) $profileData['main_province_code']
            : null;
        $regencyCode = filled($profileData['main_regency_code'] ?? null)
            ? (string) $profileData['main_regency_code']
            : null;
        $districtCode = filled($profileData['main_district_code'] ?? null)
            ? (string) $profileData['main_district_code']
            : null;
        $villageCode = filled($profileData['main_village_code'] ?? null)
            ? (string) $profileData['main_village_code']
            : null;

        if ($provinceCode === null || $regencyCode === null || $districtCode === null || $villageCode === null) {
            $hadRegionCodes = filled($tenant->main_province_code)
                || filled($tenant->main_regency_code)
                || filled($tenant->main_district_code)
                || filled($tenant->main_village_code);

            if ($hadRegionCodes) {
                $profileData['main_province_code'] = null;
                $profileData['main_province'] = null;
                $profileData['main_regency_code'] = null;
                $profileData['main_city'] = null;
                $profileData['main_district_code'] = null;
                $profileData['main_district'] = null;
                $profileData['main_village_code'] = null;
                $profileData['main_village'] = null;
                $profileData['lts_zone_id'] = null;
            }

            return $profileData;
        }

        $regions = app(AdministrativeRegionProvider::class);
        $province = $regions->findProvince($provinceCode);
        $regency = $regions->findRegency($regencyCode);
        $district = $regions->findDistrict($districtCode);
        $village = $regions->findVillage($villageCode);

        $profileData['main_province_code'] = $province['code'] ?? $provinceCode;
        $profileData['main_province'] = $province['name'] ?? null;
        $profileData['main_regency_code'] = $regency['code'] ?? $regencyCode;
        $profileData['main_city'] = $regency['name'] ?? null;
        $profileData['main_district_code'] = $district['code'] ?? $districtCode;
        $profileData['main_district'] = $district['name'] ?? null;
        $profileData['main_village_code'] = $village['code'] ?? $villageCode;
        $profileData['main_village'] = $village['name'] ?? null;
        $profileData['main_postal_code'] = filled($profileData['main_postal_code'] ?? null)
            ? (string) $profileData['main_postal_code']
            : ($village['postal_code'] ?? null);
        $profileData['lts_zone_id'] = app(LtsZoneResolver::class)
            ->resolveForRegency($profileData['main_regency_code'])?->getKey();

        return $profileData;
    }

    /**
     * @param  array<string, array<int, string>|string>  $errors
     * @return array<string, array<int, string>|string>
     */
    private function prefixFormValidationErrors(array $errors): array
    {
        $prefixed = [];

        foreach ($errors as $key => $messages) {
            $targetKey = str_starts_with($key, 'data.') ? $key : "data.{$key}";
            $prefixed[$targetKey] = $messages;
        }

        return $prefixed;
    }

    /** @param array<string, mixed> $data
     * @return array<string, mixed>
     */
    private function preserveExistingAcademyPhone(array $data): array
    {
        $currentPhone = $this->tenant->phone;
        $submittedPhone = preg_replace('/[^0-9]/', '', (string) ($data['phone'] ?? ''));
        $normalizedSubmittedPhone = str_starts_with($submittedPhone, '62')
            ? '0' . substr($submittedPhone, 2)
            : $submittedPhone;
        $currentPhoneDigits = preg_replace('/[^0-9]/', '', (string) $currentPhone);
        $normalizedCurrentPhone = str_starts_with($currentPhoneDigits, '62')
            ? '0' . substr($currentPhoneDigits, 2)
            : $currentPhoneDigits;

        if (
            array_key_exists('phone', $data)
            && filled($currentPhone)
            && $normalizedCurrentPhone === $normalizedSubmittedPhone
        ) {
            $data['phone'] = $currentPhone;
        }

        return $data;
    }

    /**
     * @param  array<int, array<string, mixed>>  $contacts
     * @return array<int, array{name: string, number: string}>
     */
    private function normalizeAdminContacts(array $contacts): array
    {
        return collect($contacts)
            ->filter(fn (array $contact): bool => filled($contact['name'] ?? null) && filled($contact['number'] ?? null))
            ->map(fn (array $contact): array => [
                ...(filled($contact['contact_id'] ?? null)
                    ? ['contact_id' => (string) $contact['contact_id']]
                    : (config('phone_registry.writes_enabled', false) ? ['contact_id' => (string) Str::uuid()] : [])),
                'name' => (string) $contact['name'],
                'number' => (string) $contact['number'],
            ])
            ->values()
            ->all();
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

    private function savedGiroAccountNumber(): string
    {
        $tenant = $this->tenant;
        $accountNumber = $tenant instanceof Tenant ? $tenant->btnGiroDestination?->account_number_encrypted : null;

        return $accountNumber === null
            ? 'Belum ada rekening tersimpan.'
            : "Rekening tersimpan: {$accountNumber}. Isi nomor baru jika ingin menggantinya.";
    }
}
