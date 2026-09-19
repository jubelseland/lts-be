<?php

namespace App\Filament\App\Resources\Employees;

use App\Filament\App\Resources\Employees\Pages\CreateEmployee;
use App\Filament\App\Resources\Roles\RoleResource;
use App\Filament\App\Resources\TenantResource;
use App\Filament\App\Widgets\EmployeeSummaryStats;
use App\Models\Employee;
use App\Models\Role;
use App\Models\User;
use App\Services\EmployeeNumberService;
use App\Services\EmployeeService;
use App\Support\EmailNormalizer;
use App\Support\EmployeePhotoStorage;
use App\Support\ImageStorage;
use App\Support\StudentValueLabel;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\DeleteAction;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Schemas\Components\Component;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Validation\Rules\Unique;
use Illuminate\Validation\ValidationException;
use Livewire\Component as LivewireComponent;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;
use UnitEnum;

class EmployeeResource extends TenantResource
{
    protected static ?string $model = Employee::class;

    protected static string | BackedEnum | null $navigationIcon = Heroicon::OutlinedRectangleStack;

    protected static string | UnitEnum | null $navigationGroup = 'Personel';

    protected static ?int $navigationSort = 1;

    protected static ?string $navigationLabel = 'Data Official & Pelatih';

    protected static ?string $modelLabel = 'Official & Pelatih';

    protected static ?string $pluralModelLabel = 'Official & Pelatih';

    protected static string $viewPermission = 'employee.view';

    protected static ?string $createPermission = 'employee.create';

    protected static ?string $updatePermission = 'employee.update';

    protected static ?string $deletePermission = 'employee.update';

    protected static array $formFields = [];

    protected static array $tableFields = [];

    protected static array $filters = [];

    public static function form(Schema $schema): Schema
    {
        return $schema->components(static::employeeFormComponents());
    }

    public static function table(Table $table): Table
    {
        return $table->columns([
            TextColumn::make('employee_number')->label('Nomor')->searchable()->sortable(),
            TextColumn::make('full_name')->label('Nama')->searchable()->sortable(),
            TextColumn::make('birth_place')->label('Tempat lahir')->searchable()->toggleable(isToggledHiddenByDefault: true),
            TextColumn::make('gender')->label('Jenis kelamin')->formatStateUsing(fn (?string $state): ?string => StudentValueLabel::gender($state))->toggleable(isToggledHiddenByDefault: true),
            TextColumn::make('religion')->label('Agama')->formatStateUsing(fn (?string $state): ?string => StudentValueLabel::religion($state)),
            TextColumn::make('role_name')
                ->label('Peran')
                ->state(fn (Employee $record): string => $record->user?->roles()->pluck('name')->join(', ') ?: 'Belum ditetapkan')
                ->badge()
                ->color(fn (string $state): string => $state === 'Belum ditetapkan' ? 'gray' : 'info')
                ->toggleable(isToggledHiddenByDefault: true),
            TextColumn::make('employment_status')->label('Status')->formatStateUsing(fn (?string $state): ?string => StudentValueLabel::employmentStatus($state))->badge(),
            TextColumn::make('deletion_status')
                ->label('Keterangan')
                ->state(fn (Employee $record): ?string => $record->hasRelatedRecords() ? 'Ada data terkait' : null)
                ->badge()
                ->color('warning')
                ->tooltip(fn (Employee $record): ?string => $record->hasRelatedRecords() ? $record->deletionRestrictionMessage() : null)
                ->toggleable(isToggledHiddenByDefault: true),
            IconColumn::make('is_active')->label('Aktif')->boolean(),
        ])->recordActions([
            Action::make('editEmployee')
                ->label('Edit')
                ->icon(Heroicon::OutlinedPencilSquare)
                ->iconButton()
                ->tooltip('Edit Official')
                ->url(fn (Employee $record): string => static::getUrl('edit', ['record' => $record]))
                ->visible(fn (Employee $record): bool => static::canEdit($record)),
            Action::make('activate')
                ->label('Aktifkan')
                ->icon(Heroicon::OutlinedCheckCircle)
                ->iconButton()
                ->tooltip('Aktifkan Official')
                ->color('success')
                ->visible(fn (Employee $record): bool => ! $record->is_active && static::canStatus($record, 'employee.activate'))
                ->action(function (Employee $record, LivewireComponent $livewire): void {
                    $user = auth()->user();
                    abort_unless($user instanceof User && static::canStatus($record, 'employee.activate'), 403);
                    app(EmployeeService::class)->setActive($user, (string) $record->id, true);
                    Notification::make()->success()->title('Official diaktifkan')->send();
                    $livewire->dispatch('employee-summary-updated');
                }),
            Action::make('deactivate')
                ->label('Nonaktifkan')
                ->icon(Heroicon::OutlinedXCircle)
                ->iconButton()
                ->tooltip('Nonaktifkan Official')
                ->color('warning')
                ->requiresConfirmation()
                ->visible(fn (Employee $record): bool => $record->is_active && static::canStatus($record, 'employee.deactivate'))
                ->action(function (Employee $record, LivewireComponent $livewire): void {
                    $user = auth()->user();
                    abort_unless($user instanceof User && static::canStatus($record, 'employee.deactivate'), 403);
                    app(EmployeeService::class)->setActive($user, (string) $record->id, false);
                    Notification::make()->success()->title('Official dinonaktifkan')->send();
                    $livewire->dispatch('employee-summary-updated');
                }),
            DeleteAction::make()
                ->icon(Heroicon::OutlinedTrash)
                ->iconButton()
                ->tooltip(fn (Employee $record): string => $record->hasRelatedRecords() ? $record->deletionRestrictionMessage() : 'Hapus Official')
                ->visible(fn (Employee $record): bool => static::canManageDelete($record))
                ->disabled(fn (Employee $record): bool => ! static::canDelete($record))
                ->before(function (Employee $record, DeleteAction $action): void {
                    if (static::canDelete($record)) {
                        return;
                    }

                    Notification::make()
                        ->warning()
                        ->title('Official tidak dapat dihapus')
                        ->body($record->deletionRestrictionMessage())
                        ->send();

                    $action->halt();
                }),
        ]);
    }

    /** @return array<class-string> */
    public static function getWidgets(): array
    {
        return [EmployeeSummaryStats::class];
    }

    /** @return array<int, Component> */
    public static function employeeFormComponents(bool $includeAccountSetup = false): array
    {
        $accountFields = $includeAccountSetup
            ? [
                Select::make('account_mode')
                    ->label('Pilihan akun')
                    ->options([
                        'assign' => 'Hubungkan akun pengguna yang sudah ada',
                        'create' => 'Buat akun pengguna baru',
                    ])
                    ->default('create')
                    ->native(false)
                    ->live()
                    ->required()
                    ->helperText('Akun akan menerima role yang dipilih pada bagian Peran Official.'),
                static::accountField()
                    ->visible(fn (Get $get): bool => $get('account_mode') === 'assign')
                    ->required(fn (Get $get): bool => $get('account_mode') === 'assign'),
                Grid::make(['default' => 1, 'md' => 2])
                    ->schema([
                        TextInput::make('account_email')
                            ->label('Email akun')
                            ->placeholder('nama@contoh.com')
                            ->email()
                            ->mutateStateForValidationUsing(fn (?string $state): ?string => EmailNormalizer::normalize($state))
                            ->dehydrateStateUsing(fn (?string $state): ?string => EmailNormalizer::normalize($state))
                            ->required(fn (Get $get): bool => $get('account_mode') === 'create')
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
                            ->label('Kata sandi akun')
                            ->password()
                            ->revealable()
                            ->required(fn (Get $get): bool => $get('account_mode') === 'create')
                            ->visible(fn (Get $get): bool => $get('account_mode') === 'create')
                            ->minLength(8)
                            ->maxLength(150),
                    ])
                    ->columnSpanFull(),
            ]
            : [static::accountField()];

        return [
            Section::make('Akun dan Peran')
                ->description('Satu langkah untuk menghubungkan atau membuat akun, lalu menetapkan peran Official.')
                ->columnSpanFull()
                ->schema([
                    ...$accountFields,
                    static::roleField(),
                ]),
            Section::make('Data Official')
                ->columnSpanFull()
                ->schema([
                    Grid::make(['default' => 1, 'md' => 2])->schema([
                        TextInput::make('employee_number')
                            ->label('Nomor Official')
                            ->readOnly()
                            ->maxLength(50)
                            ->helperText('Nomor dibuat otomatis dari role dengan suffix angka acak 6 digit dan tidak dapat diubah manual.'),
                        TextInput::make('full_name')
                            ->label('Nama lengkap')
                            ->required()
                            ->maxLength(150)
                            ->live(onBlur: true)
                            ->afterStateUpdated(function (Set $set, Get $get): void {
                                if (blank($get('employee_number')) && filled($get('role_id'))) {
                                    $set('employee_number', static::nextEmployeeNumber($get('role_id')));
                                }
                            }),
                        TextInput::make('nik')->label('NIK')->maxLength(32)->nullable(),
                        TextInput::make('ktp_number')->label('No. KTP')->maxLength(32)->nullable(),
                        TextInput::make('kta_number')->label('No. KTA')->maxLength(32)->nullable(),
                        Select::make('gender')
                            ->label('Jenis kelamin')
                            ->options(StudentValueLabel::genderOptions())
                            ->native(false)
                            ->nullable(),
                        Select::make('religion')
                            ->label('Agama')
                            ->options(['islam' => 'Islam', 'kristen' => 'Kristen', 'katolik' => 'Katolik', 'hindu' => 'Hindu', 'buddha' => 'Buddha', 'konghucu' => 'Konghucu', 'lainnya' => 'Lainnya'])
                            ->native(false)
                            ->nullable(),
                        TextInput::make('license_number')
                            ->label('Lisensi Pelatih')
                            ->maxLength(100)
                            ->nullable()
                            ->visible(fn (Get $get): bool => static::selectedRoleCode($get('role_id')) === 'pelatih'),
                        TextInput::make('phone')->label('Telepon')->maxLength(30),
                        DatePicker::make('birth_date')->label('Tanggal lahir')->nullable(),
                        TextInput::make('birth_place')->label('Tempat lahir')->maxLength(150),
                        DatePicker::make('join_date')->label('Tanggal bergabung')->nullable(),
                        static::employmentStatusField(),
                        FileUpload::make('photo_path')
                            ->label('Foto Profile')
                            ->image()
                            ->disk('s3')
                            ->visibility('private')
                            ->fetchFileInformation(false)
                            ->maxSize(ImageStorage::MAX_SIZE_KB)
                            ->acceptedFileTypes(ImageStorage::acceptedMimeTypes())
                            ->saveUploadedFileUsing(fn (TemporaryUploadedFile $file): string => EmployeePhotoStorage::store($file))
                            ->dehydrateStateUsing(fn (mixed $state): mixed => ImageStorage::guardPath($state, 'employees/photos')),
                        Textarea::make('address')->label('Alamat')->rows(3)->columnSpanFull(),
                    ]),
                ]),
        ];
    }

    public static function accountField(): Select
    {
        return Select::make('user_id')
            ->label('Akun pengguna yang sudah ada')
            ->relationship(
                'user',
                'email',
                fn (Builder $query, ?Employee $record): Builder => $query
                    ->where('tenant_id', auth()->user()?->tenant_id)
                    ->whereDoesntHave('student')
                    ->where(function (Builder $query) use ($record): void {
                        $query->whereNotExists(function (QueryBuilder $roleQuery): void {
                            $roleQuery
                                ->selectRaw('1')
                                ->from('user_roles')
                                ->join('roles', 'roles.id', '=', 'user_roles.role_id')
                                ->whereColumn('user_roles.user_id', 'users.id')
                                ->where('roles.tenant_id', auth()->user()?->tenant_id)
                                ->where('roles.code', 'admin');
                        });

                        if ($record?->user_id !== null) {
                            $query->orWhereKey($record->user_id);
                        }
                    })
                    ->where(function (Builder $query) use ($record): void {
                        $query->whereDoesntHave('employee');

                        if ($record?->user_id !== null) {
                            $query->orWhereHas('employee', fn (Builder $employeeQuery): Builder => $employeeQuery
                                ->whereKey($record->getKey()));
                        }
                    }),
            )
            ->searchable()
            ->preload()
            ->native(false)
            ->nullable()
            ->helperText('Role Official akan ditetapkan otomatis setelah akun dipilih.');
    }

    public static function employmentStatusField(): Select
    {
        return Select::make('employment_status')
            ->label('Status Official')
            ->options([
                'active' => 'Aktif',
                'inactive' => 'Tidak aktif',
            ])
            ->native(false)
            ->default('active')
            ->required();
    }

    public static function roleField(): Select
    {
        return Select::make('role_id')
            ->label('Peran Official')
            ->options(fn (): array => Role::query()
                ->where('tenant_id', auth()->user()?->tenant_id)
                ->whereNotIn('code', ['admin', 'siswa'])
                ->orderBy('name')
                ->pluck('name', 'id')
                ->all())
            ->native(false)
            ->searchable()
            ->preload()
            ->live()
            ->visible(fn (Get $get): bool => ! static::accountHasAdminRole($get('user_id')))
            ->required(fn (Get $get): bool => ! static::accountHasAdminRole($get('user_id')))
            ->validationMessages(['required' => 'Peran Official wajib dipilih.'])
            ->afterStateUpdated(function (Set $set, Get $get, ?string $state): void {
                if (blank($get('employee_number')) && filled($state)) {
                    $set('employee_number', static::nextEmployeeNumber($state));
                }
            })
            ->createOptionForm(static::roleCreateFormComponents())
            ->createOptionUsing(fn (array $data): string => static::createRoleOption($data))
            ->helperText('Gunakan role Pelatih untuk coach. Staff menggunakan role custom sesuai tugasnya; akses modul diatur kemudian di Peran & Izin.');
    }

    private static function accountHasAdminRole(mixed $userId): bool
    {
        if (blank($userId)) {
            return false;
        }

        return User::query()
            ->where('tenant_id', auth()->user()?->tenant_id)
            ->whereKey($userId)
            ->whereExists(function (QueryBuilder $roleQuery): void {
                $roleQuery
                    ->selectRaw('1')
                    ->from('user_roles')
                    ->join('roles', 'roles.id', '=', 'user_roles.role_id')
                    ->whereColumn('user_roles.user_id', 'users.id')
                    ->where('roles.tenant_id', auth()->user()?->tenant_id)
                    ->where('roles.code', 'admin');
            })
            ->exists();
    }

    public static function nextEmployeeNumber(?string $roleId = null): string
    {
        $tenantId = auth()->user()?->tenant_id;
        $roleCode = static::selectedRoleCode($roleId) ?? 'official';

        return $tenantId === null
            ? $roleCode . '_' . str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT)
            : app(EmployeeNumberService::class)->nextNumber((string) $tenantId, $roleCode);
    }

    private static function selectedRoleCode(?string $roleId): ?string
    {
        if ($roleId === null) {
            return null;
        }

        return Role::query()
            ->where('tenant_id', auth()->user()?->tenant_id)
            ->whereKey($roleId)
            ->value('code');
    }

    /** @return array<int, Component> */
    public static function roleCreateFormComponents(): array
    {
        return [
            TextInput::make('name')
                ->label('Nama Peran')
                ->placeholder('Contoh: Operator Keuangan')
                ->required()
                ->maxLength(150)
                ->live(onBlur: true)
                ->afterStateUpdated(fn (Set $set, ?string $state): mixed => $set('code', RoleResource::codeFromName($state))),
            TextInput::make('code')
                ->label('Role')
                ->placeholder('Terisi otomatis dari Nama Peran')
                ->readOnly()
                ->required()
                ->alphaDash()
                ->maxLength(100)
                ->unique(
                    Role::class,
                    'code',
                    ignoreRecord: false,
                    modifyRuleUsing: fn (Unique $rule): Unique => $rule->where('tenant_id', auth()->user()?->tenant_id),
                )
                ->validationMessages(['unique' => 'Role tersebut sudah tersedia. Gunakan nama role lain.']),
        ];
    }

    /** @param array<string, mixed> $data */
    private static function createRoleOption(array $data): string
    {
        $user = auth()->user();
        $name = trim((string) ($data['name'] ?? ''));
        $code = RoleResource::codeFromName($name);

        if (! $user instanceof User || ! ($user->hasRole('admin') || $user->hasPermission('role.create'))) {
            throw ValidationException::withMessages(['name' => 'Anda tidak memiliki izin membuat role baru.']);
        }

        if ($name === '' || $code === '') {
            throw ValidationException::withMessages(['name' => 'Nama peran wajib diisi.']);
        }

        if (in_array($code, ['admin', 'siswa', 'pelatih'], true)) {
            throw ValidationException::withMessages(['name' => 'Role sistem ini tidak dapat dibuat ulang.']);
        }

        if (Role::query()->where('tenant_id', $user->tenant_id)->where('code', $code)->exists()) {
            throw ValidationException::withMessages(['name' => 'Role tersebut sudah ada. Silakan pilih role yang sudah tersedia.']);
        }

        $role = Role::query()->create([
            'tenant_id' => $user->tenant_id,
            'name' => $name,
            'code' => $code,
            'is_system' => false,
        ]);
        $role->permissions()->sync(RoleResource::defaultPermissionIds());

        return (string) $role->getKey();
    }

    private static function canStatus(Employee $record, string $permission): bool
    {
        $user = auth()->user();

        return $user instanceof User
            && (string) $record->tenant_id === (string) $user->tenant_id
            && ($user->hasRole('admin') || $user->hasPermission($permission));
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ManageEmployees::route('/'),
            'create' => CreateEmployee::route('/create'),
            'edit' => Pages\EditEmployee::route('/{record}/edit'),
        ];
    }

    public static function canDelete(Model $record): bool
    {
        return $record instanceof Employee && static::canManageDelete($record) && ! $record->hasRelatedRecords();
    }

    public static function canManageDelete(Model $record): bool
    {
        return $record instanceof Employee && parent::canDelete($record);
    }
}
