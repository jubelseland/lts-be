<?php

namespace App\Filament\App\Resources\Students\Schemas;

use App\Models\Student;
use App\Models\User;
use App\Rules\ValidStudentPhoneNumber;
use App\Services\PhoneNumberNormalizer;
use App\Support\EmailNormalizer;
use App\Support\ImageStorage;
use App\Support\StudentLoginCredentials;
use App\Support\StudentPhotoStorage;
use App\Support\StudentValueLabel;
use App\Support\TenantTimezone;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Infolists\Components\TextEntry;
use Filament\Schemas\Components\Component;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Schema;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rules\Unique;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;
use Throwable;

class StudentForm
{
    public static function configure(Schema $schema, bool $includeAccountSetup = false, bool $allowAccountEmailEdit = false): Schema
    {
        return $schema
            ->components([
                Section::make('Informasi Siswa')
                    ->schema([
                        Grid::make(1)->schema([
                            TextInput::make('name')
                                ->label('Nama lengkap')
                                ->trim()
                                ->required()
                                ->maxLength(150)
                                ->validationMessages([
                                    'required' => 'Nama lengkap wajib diisi.',
                                    'max' => 'Nama lengkap maksimal 150 karakter.',
                                ]),
                            DatePicker::make('birth_date')
                                ->label('Tanggal lahir')
                                ->maxDate(fn (): string => TenantTimezone::todayForUser(auth()->user())->toDateString())
                                ->required()
                                ->validationMessages([
                                    'required' => 'Tanggal lahir wajib diisi.',
                                    'date' => 'Format tanggal lahir tidak valid.',
                                    'before_or_equal' => 'Tanggal lahir tidak boleh melebihi hari ini.',
                                ]),
                            TextInput::make('birth_place')
                                ->label('Tempat lahir')
                                ->trim()
                                ->nullable()
                                ->maxLength(150)
                                ->validationMessages(['max' => 'Tempat lahir maksimal 150 karakter.']),
                            TextInput::make('nik')
                                ->label('NIK')
                                ->trim()
                                ->nullable()
                                ->inputMode('numeric')
                                ->regex('/^\d+$/')
                                ->maxLength(32)
                                ->scopedUnique(
                                    Student::class,
                                    'nik',
                                    ignoreRecord: true,
                                    modifyQueryUsing: fn (Builder $query): Builder => $query->where('tenant_id', auth()->user()?->tenant_id),
                                )
                                ->validationMessages([
                                    'regex' => 'NIK hanya boleh berisi angka.',
                                    'max' => 'NIK maksimal 32 karakter.',
                                    'unique' => 'NIK sudah digunakan oleh siswa lain.',
                                ]),
                            Select::make('nationality')
                                ->label('Kewarganegaraan')
                                ->options(Student::nationalityOptions())
                                ->default(Student::NATIONALITY_WNI)
                                ->required()
                                ->in(array_keys(Student::nationalityOptions()))
                                ->validationMessages([
                                    'required' => 'Kewarganegaraan wajib dipilih.',
                                    'in' => 'Kewarganegaraan tidak valid.',
                                ]),
                            TextInput::make('nisn')
                                ->label('NIS/NISN')
                                ->trim()
                                ->nullable()
                                ->required(fn (string $operation): bool => $operation === 'create')
                                ->regex(Student::NIS_NISN_PATTERN)
                                ->maxLength(32)
                                ->scopedUnique(
                                    Student::class,
                                    'nisn',
                                    ignoreRecord: true,
                                    modifyQueryUsing: fn (Builder $query): Builder => $query->where('tenant_id', auth()->user()?->tenant_id),
                                )
                                ->helperText('Isi NIS dari sekolah atau NISN. Siswa dapat login memakai nomor ini.')
                                ->validationMessages([
                                    'required' => 'NIS/NISN wajib diisi.',
                                    'regex' => 'NIS/NISN hanya boleh berisi angka, boleh dipisah titik, garis miring, atau tanda hubung.',
                                    'max' => 'NIS/NISN maksimal 32 karakter.',
                                    'unique' => 'NIS/NISN sudah digunakan oleh siswa lain.',
                                ]),
                            TextInput::make('origin_school')
                                ->label('Nama sekolah asal')
                                ->trim()
                                ->nullable()
                                ->required(fn (string $operation): bool => $operation === 'create')
                                ->minLength(3)
                                ->maxLength(150)
                                ->validationMessages([
                                    'required' => 'Nama sekolah asal wajib diisi.',
                                    'min' => 'Nama sekolah asal minimal 3 karakter.',
                                    'max' => 'Nama sekolah asal maksimal 150 karakter.',
                                ]),
                            Select::make('gender')
                                ->label('Jenis kelamin')
                                ->options([
                                    'male' => 'Laki-laki',
                                    'female' => 'Perempuan',
                                ])
                                ->nullable()
                                ->in(['male', 'female'])
                                ->validationMessages(['in' => 'Jenis kelamin tidak valid.']),
                            Select::make('religion')
                                ->label('Agama')
                                ->options(StudentValueLabel::religionOptions())
                                ->nullable()
                                ->in(array_keys(StudentValueLabel::religionOptions()))
                                ->validationMessages(['in' => 'Agama yang dipilih tidak valid.']),
                        ]),
                        TextInput::make('phone')
                            ->label('No. telepon')
                            ->trim()
                            ->inputMode('tel')
                            ->live(onBlur: true)
                            ->required()
                            ->maxLength(30)
                            ->rules(fn (?Student $record): array => [new ValidStudentPhoneNumber(
                                app(PhoneNumberNormalizer::class),
                                $record?->getKey(),
                            )])
                            ->validationMessages([
                                'required' => 'No. telepon wajib diisi.',
                                'max' => 'No. telepon maksimal 30 karakter.',
                            ]),
                        Textarea::make('address')
                            ->label('Alamat')
                            ->trim()
                            ->nullable()
                            ->maxLength(1000)
                            ->rows(3)
                            ->columnSpanFull()
                            ->validationMessages(['max' => 'Alamat maksimal 1000 karakter.']),
                        FileUpload::make('photo_path')
                            ->label('Foto siswa')
                            ->image()
                            ->nullable()
                            ->previewable(false)
                            ->disk('s3')
                            ->visibility('private')
                            ->maxSize(ImageStorage::MAX_SIZE_KB)
                            ->acceptedFileTypes(ImageStorage::acceptedMimeTypes())
                            ->helperText('Kosongkan jika tidak ingin mengubah foto. Foto akan dikompres ke WebP otomatis. ' . ImageStorage::uploadHelperText())
                            ->saveUploadedFileUsing(function (TemporaryUploadedFile $file, ?Student $record): string {
                                $newPhotoPath = StudentPhotoStorage::store($file);

                                return $newPhotoPath;
                            })
                            ->dehydrateStateUsing(fn (mixed $state): mixed => ImageStorage::guardPath($state, 'students/photos'))
                            ->validationMessages([
                                'image' => 'Foto siswa harus berupa gambar.',
                                'max' => 'Ukuran Foto siswa maksimal 5 MB.',
                                'mimetypes' => 'Format Foto siswa harus JPG, JPEG, PNG, GIF, atau WEBP.',
                            ])
                            ->columnSpanFull(),

                        Grid::make(1)->schema([
                            DatePicker::make('join_date')
                                ->label('Tanggal bergabung')
                                ->minDate(fn (Get $get): ?string => self::birthDateString($get))
                                ->nullable()
                                ->validationMessages([
                                    'date' => 'Format tanggal bergabung tidak valid.',
                                    'after_or_equal' => 'Tanggal bergabung tidak boleh sebelum tanggal lahir.',
                                ]),
                            Select::make('registration_status')
                                ->label('Status pendaftaran')
                                ->options([
                                    'draft' => 'Draf',
                                    'submitted' => 'Diajukan',
                                    'under_review' => 'Sedang ditinjau',
                                    'accepted' => 'Diterima',
                                    'rejected' => 'Ditolak',
                                    'waitlisted' => 'Daftar tunggu',
                                ])
                                ->default('submitted')
                                ->required()
                                ->in(['draft', 'submitted', 'under_review', 'accepted', 'rejected', 'waitlisted'])
                                ->validationMessages([
                                    'required' => 'Status pendaftaran wajib dipilih.',
                                    'in' => 'Status pendaftaran tidak valid.',
                                ]),
                            Select::make('player_status')
                                ->label('Status pemain')
                                ->options([
                                    'pending' => 'Menunggu',
                                    'active' => 'Aktif',
                                    'inactive' => 'Tidak aktif',
                                    'alumni' => 'Alumni',
                                ])
                                ->default('pending')
                                ->required()
                                ->in(['pending', 'active', 'inactive', 'alumni'])
                                ->validationMessages([
                                    'required' => 'Status pemain wajib dipilih.',
                                    'in' => 'Status pemain tidak valid.',
                                ]),
                        ]),
                        Textarea::make('registration_notes')
                            ->label('Catatan pendaftaran')
                            ->trim()
                            ->nullable()
                            ->maxLength(1000)
                            ->rows(3)
                            ->columnSpanFull()
                            ->validationMessages(['max' => 'Catatan pendaftaran maksimal 1000 karakter.']),
                    ])
                    ->columnSpanFull(),
                ...($includeAccountSetup ? [
                    Section::make('Akun Pengguna')
                        ->description('Opsional. Akun dapat dibuat sekarang atau dihubungkan dengan akun siswa yang sudah tersedia.')
                        ->schema(self::accountSetupFields($allowAccountEmailEdit))
                        ->columnSpanFull(),
                ] : [
                    Section::make('Akun')
                        ->description('Akun siswa yang terhubung dengan profil ini.')
                        ->schema([self::accountField()])
                        ->columnSpanFull(),
                ]),
            ]);
    }

    public static function configureForCreate(Schema $schema): Schema
    {
        return self::configure($schema, true);
    }

    public static function configureForEdit(Schema $schema): Schema
    {
        return self::configure($schema, true, true);
    }

    /** @return array<int, Component> */
    private static function accountSetupFields(bool $allowAccountEmailEdit = false): array
    {
        return [
            ...($allowAccountEmailEdit ? [
                Grid::make(3)
                    ->schema([
                        TextEntry::make('login_username')
                            ->label('Username login')
                            ->state(fn (?Student $record): string => $record instanceof Student
                                ? StudentLoginCredentials::loginIdentifier($record)
                                : '-')
                            ->copyable(),
                        TextEntry::make('login_password')
                            ->label('Kata sandi awal')
                            ->state(fn (?Student $record): string => $record instanceof Student
                                ? StudentLoginCredentials::passwordLabel($record)
                                : '-'),
                        TextEntry::make('login_status')
                            ->label('Status akun')
                            ->badge()
                            ->state(fn (?Student $record): string => $record instanceof Student
                                && (StudentLoginCredentials::for($record)['is_active'] ?? false)
                                    ? 'Aktif'
                                    : 'Menunggu aktivasi pemain')
                            ->color(fn (string $state): string => $state === 'Aktif' ? 'success' : 'warning'),
                    ])
                    ->visible(fn (?Student $record): bool => $record?->user_id !== null)
                    ->columnSpanFull(),
            ] : []),
            Select::make('account_mode')
                ->label('Pilihan akun')
                ->options([
                    'none' => 'Simpan tanpa akun pengguna',
                    'assign' => 'Hubungkan akun siswa yang sudah ada',
                    'create' => 'Buat akun pengguna baru',
                ])
                ->default('none')
                ->live()
                ->required()
                ->in(['none', 'assign', 'create'])
                ->helperText('Role siswa ditetapkan otomatis jika Anda memilih atau membuat akun.')
                ->validationMessages([
                    'required' => 'Pilihan akun wajib ditentukan.',
                    'in' => 'Pilihan akun tidak valid.',
                ]),
            self::accountField()
                ->label('Akun siswa yang sudah ada')
                ->visible(fn (Get $get): bool => $get('account_mode') === 'assign')
                ->required(fn (Get $get): bool => $get('account_mode') === 'assign')
                ->validationMessages(['required' => 'Pilih akun siswa yang akan dihubungkan.']),
            Grid::make(1)
                ->schema([
                    TextInput::make('account_email')
                        ->label('Email akun')
                        ->placeholder('nama@contoh.com')
                        ->email()
                        ->nullable()
                        ->mutateStateForValidationUsing(fn (?string $state): ?string => EmailNormalizer::normalize($state))
                        ->dehydrateStateUsing(fn (?string $state): ?string => EmailNormalizer::normalize($state))
                        ->visible(fn (Get $get): bool => $get('account_mode') === 'create')
                        ->maxLength(150)
                        ->unique(
                            User::class,
                            'email',
                            ignoreRecord: false,
                            modifyRuleUsing: fn (Unique $rule): Unique => $rule->where('tenant_id', auth()->user()?->tenant_id),
                        )
                        ->validationMessages([
                            'email' => 'Format email akun tidak valid.',
                            'max' => 'Email akun maksimal 150 karakter.',
                            'unique' => 'Email akun sudah digunakan.',
                        ]),
                    TextInput::make('account_password')
                        ->label('Kata sandi akun (opsional)')
                        ->password()
                        ->revealable()
                        ->nullable()
                        ->visible(fn (Get $get): bool => $get('account_mode') === 'create')
                        ->helperText('Jika dikosongkan, sistem memakai tanggal lahir dengan format DDMMYY.')
                        ->minLength(6)
                        ->maxLength(150)
                        ->validationMessages([
                            'min' => 'Kata sandi akun minimal 6 karakter.',
                            'max' => 'Kata sandi akun maksimal 150 karakter.',
                        ]),
                    ...($allowAccountEmailEdit ? [
                        TextInput::make('user_email')
                            ->label('Email akun siswa')
                            ->placeholder('nama@contoh.com')
                            ->email()
                            ->nullable()
                            ->maxLength(150)
                            ->mutateStateForValidationUsing(fn (?string $state): ?string => EmailNormalizer::normalize($state))
                            ->dehydrateStateUsing(fn (?string $state): ?string => EmailNormalizer::normalize($state))
                            ->visible(fn (Get $get): bool => $get('account_mode') === 'assign' && filled($get('user_id')))
                            ->unique(
                                User::class,
                                'email',
                                ignorable: fn (Get $get): ?User => User::query()
                                    ->where('tenant_id', auth()->user()?->tenant_id)
                                    ->find($get('user_id')),
                                ignoreRecord: false,
                                modifyRuleUsing: fn (Unique $rule): Unique => $rule->where('tenant_id', auth()->user()?->tenant_id),
                            )
                            ->validationMessages([
                                'email' => 'Format email akun tidak valid.',
                                'max' => 'Email akun maksimal 150 karakter.',
                                'unique' => 'Email akun sudah digunakan.',
                            ]),
                        TextInput::make('user_password')
                            ->label('Kata sandi akun')
                            ->password()
                            ->revealable()
                            ->nullable()
                            ->minLength(8)
                            ->maxLength(150)
                            ->dehydrated(fn (?string $state): bool => filled($state))
                            ->visible(fn (Get $get): bool => $get('account_mode') === 'assign' && filled($get('user_id')))
                            ->helperText('Kosongkan jika tidak ingin mengubah kata sandi.')
                            ->validationMessages([
                                'min' => 'Kata sandi akun minimal 8 karakter.',
                                'max' => 'Kata sandi akun maksimal 150 karakter.',
                            ]),
                    ] : []),
                ])
                ->columnSpanFull(),
        ];
    }

    public static function accountField(): Select
    {
        return Select::make('user_id')
            ->label('Akun siswa')
            ->relationship(
                'user',
                'username',
                function (Builder $query, ?Student $record): Builder {
                    $tenantId = auth()->user()?->tenant_id;

                    return $query
                        ->where('tenant_id', $tenantId)
                        ->where(function (Builder $query) use ($record, $tenantId): void {
                            if ($record?->user_id !== null) {
                                $query->whereHas('student', fn (Builder $studentQuery): Builder => $studentQuery
                                    ->whereKey($record->getKey()));
                            }

                            $availableAccount = fn (Builder $availableQuery): Builder => $availableQuery
                                ->whereDoesntHave('student')
                                ->whereDoesntHave('employee')
                                ->whereExists(function (QueryBuilder $roleQuery) use ($tenantId): void {
                                    $roleQuery
                                        ->selectRaw('1')
                                        ->from('user_roles')
                                        ->join('roles', 'roles.id', '=', 'user_roles.role_id')
                                        ->whereColumn('user_roles.user_id', 'users.id')
                                        ->where('roles.tenant_id', $tenantId)
                                        ->where('roles.code', 'siswa');
                                })
                                ->whereNotExists(function (QueryBuilder $roleQuery) use ($tenantId): void {
                                    $roleQuery
                                        ->selectRaw('1')
                                        ->from('user_roles')
                                        ->join('roles', 'roles.id', '=', 'user_roles.role_id')
                                        ->whereColumn('user_roles.user_id', 'users.id')
                                        ->where('roles.tenant_id', $tenantId)
                                        ->where('roles.code', 'admin');
                                });

                            if ($record?->user_id !== null) {
                                $query->orWhere($availableAccount);

                                return;
                            }

                            $availableAccount($query);
                        });
                },
            )
            ->getOptionLabelFromRecordUsing(fn (User $record): string => $record->username ?: 'Akun siswa')
            ->searchable(['username', 'email'])
            ->preload()
            ->nullable()
            ->live()
            ->afterStateUpdated(fn (Set $set, ?string $state): mixed => $set(
                'user_email',
                User::query()->where('tenant_id', auth()->user()?->tenant_id)->whereKey($state)->value('email'),
            ))
            ->helperText('Akun yang belum terhubung ke personel atau profil siswa. Role Siswa akan ditetapkan otomatis.');
    }

    private static function birthDateString(Get $get): ?string
    {
        $birthDate = $get('birth_date');

        if (blank($birthDate)) {
            return null;
        }

        try {
            return Carbon::parse($birthDate)->toDateString();
        } catch (Throwable) {
            return null;
        }
    }
}
