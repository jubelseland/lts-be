<?php

namespace App\Filament\App\Resources\Students\Schemas;

use App\Models\Student;
use App\Models\User;
use App\Support\EmailNormalizer;
use App\Support\ImageStorage;
use App\Support\StudentPhotoStorage;
use App\Support\TenantTimezone;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Components\Component;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Schema;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Validation\Rules\Unique;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;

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
                                ->required()
                                ->maxLength(150),
                            DatePicker::make('birth_date')
                                ->label('Tanggal lahir')
                                ->maxDate(fn (): string => TenantTimezone::todayForUser(auth()->user())->toDateString())
                                ->required(),
                            TextInput::make('birth_place')
                                ->label('Tempat lahir')
                                ->maxLength(150),
                            TextInput::make('nik')
                                ->label('NIK')
                                ->maxLength(32)
                                ->numeric()
                                ->scopedUnique(
                                    Student::class,
                                    'nik',
                                    ignoreRecord: true,
                                    modifyQueryUsing: fn (Builder $query): Builder => $query->where('tenant_id', auth()->user()?->tenant_id),
                                )
                                ->validationMessages(['unique' => 'NIK sudah digunakan oleh siswa lain.']),
                            Select::make('nationality')
                                ->label('Kewarganegaraan')
                                ->options(Student::nationalityOptions())
                                ->default(Student::NATIONALITY_WNI)
                                ->required(),
                            TextInput::make('nisn')
                                ->label('NISN')
                                ->maxLength(32)
                                ->numeric()
                                ->scopedUnique(
                                    Student::class,
                                    'nisn',
                                    ignoreRecord: true,
                                    modifyQueryUsing: fn (Builder $query): Builder => $query->where('tenant_id', auth()->user()?->tenant_id),
                                )
                                ->validationMessages(['unique' => 'NISN sudah digunakan oleh siswa lain.']),
                            Select::make('gender')
                                ->label('Jenis kelamin')
                                ->options([
                                    'male' => 'Laki-laki',
                                    'female' => 'Perempuan',
                                ])
                                ->nullable(),
                            Select::make('religion')
                                ->label('Agama')
                                ->options([
                                    'islam' => 'Islam',
                                    'kristen' => 'Kristen',
                                    'katolik' => 'Katolik',
                                    'hindu' => 'Hindu',
                                    'buddha' => 'Buddha',
                                    'konghucu' => 'Konghucu',
                                    'lainnya' => 'Lainnya',
                                ])
                                ->nullable(),
                        ]),
                        TextInput::make('phone')
                            ->label('No. telepon')
                            ->required()
                            ->maxLength(30),
                        Textarea::make('address')
                            ->label('Alamat')
                            ->rows(3)
                            ->columnSpanFull(),
                        FileUpload::make('photo_path')
                            ->label('Foto siswa')
                            ->image()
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
                            ->columnSpanFull(),

                        Grid::make(1)->schema([
                            DatePicker::make('join_date')
                                ->label('Tanggal bergabung')
                                ->nullable(),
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
                                ->required(),
                            Select::make('player_status')
                                ->label('Status pemain')
                                ->options([
                                    'pending' => 'Menunggu',
                                    'active' => 'Aktif',
                                    'inactive' => 'Tidak aktif',
                                    'alumni' => 'Alumni',
                                ])
                                ->default('pending')
                                ->required(),
                        ]),
                        Textarea::make('registration_notes')
                            ->label('Catatan pendaftaran')
                            ->rows(3)
                            ->columnSpanFull(),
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
                ->helperText('Role siswa ditetapkan otomatis jika Anda memilih atau membuat akun.'),
            self::accountField()
                ->label('Akun siswa yang sudah ada')
                ->visible(fn (Get $get): bool => $get('account_mode') === 'assign')
                ->required(fn (Get $get): bool => $get('account_mode') === 'assign'),
            Grid::make(1)
                ->schema([
                    TextInput::make('account_email')
                        ->label('Email akun')
                        ->placeholder('nama@contoh.com')
                        ->email()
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
                        ->validationMessages(['unique' => 'Email akun sudah digunakan.']),
                    TextInput::make('account_password')
                        ->label('Kata sandi akun (opsional)')
                        ->password()
                        ->revealable()
                        ->visible(fn (Get $get): bool => $get('account_mode') === 'create')
                        ->helperText('Jika dikosongkan, sistem memakai tanggal lahir dengan format DDMMYY.')
                        ->minLength(6)
                        ->maxLength(150),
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
                            ->validationMessages(['unique' => 'Email akun sudah digunakan.']),
                        TextInput::make('user_password')
                            ->label('Kata sandi akun')
                            ->password()
                            ->revealable()
                            ->nullable()
                            ->minLength(8)
                            ->maxLength(150)
                            ->dehydrated(fn (?string $state): bool => filled($state))
                            ->visible(fn (Get $get): bool => $get('account_mode') === 'assign' && filled($get('user_id')))
                            ->helperText('Kosongkan jika tidak ingin mengubah kata sandi.'),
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
}
