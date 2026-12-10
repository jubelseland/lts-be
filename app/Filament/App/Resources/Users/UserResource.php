<?php

namespace App\Filament\App\Resources\Users;

use App\Filament\App\Resources\TenantResource;
use App\Models\Role;
use App\Models\User;
use App\Support\EmailNormalizer;
use BackedEnum;
use Closure;
use Filament\Actions\Action;
use Filament\Actions\DeleteAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Session;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Unique;
use UnitEnum;

class UserResource extends TenantResource
{
    protected static ?string $model = User::class;

    protected static string | BackedEnum | null $navigationIcon = Heroicon::OutlinedRectangleStack;

    protected static string | UnitEnum | null $navigationGroup = 'Akun & Akses';

    protected static ?int $navigationSort = 2;

    protected static ?string $navigationLabel = 'Data Pengguna';

    protected static ?string $modelLabel = 'Pengguna';

    protected static ?string $pluralModelLabel = 'Pengguna';

    protected static string $viewPermission = 'user.view';

    protected static ?string $createPermission = 'user.create';

    protected static ?string $updatePermission = 'user.update';

    protected static ?string $deletePermission = 'user.delete';

    protected static array $formFields = ['email' => 'text', 'password' => 'password'];

    protected static array $tableFields = ['email' => 'text', 'is_active' => 'badge'];

    protected static array $filters = [];

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            Section::make('Informasi Pengguna')
                ->description('Masukkan identitas dan kredensial untuk pengguna dashboard.')
                ->extraAttributes(['class' => 'ssb-user-form'])
                ->columnSpanFull()
                ->schema([
                    Grid::make(['default' => 1, 'md' => 2])->schema([
                        TextInput::make('email')
                            ->label('Alamat Email')
                            ->placeholder('nama@contoh.com')
                            ->email()
                            ->required()
                            ->maxLength(150)
                            ->mutateStateForValidationUsing(fn (?string $state): ?string => EmailNormalizer::normalize($state))
                            ->dehydrateStateUsing(fn (?string $state): ?string => EmailNormalizer::normalize($state))
                            ->unique(
                                User::class,
                                'email',
                                ignoreRecord: true,
                                modifyRuleUsing: function (Unique $rule): Unique {
                                    $user = auth()->user();

                                    return $user instanceof User
                                        ? $rule->where('tenant_id', $user->tenant_id)
                                        : $rule->whereNull('tenant_id');
                                },
                            )
                            ->rules(fn (TextInput $component): Closure => self::uniqueEmailRule($component))
                            ->validationMessages(['unique' => 'Alamat email sudah digunakan oleh pengguna lain.'])
                            ->columnSpan(1),
                        TextInput::make('password')
                            ->label('Kata Sandi')
                            ->password()
                            ->revealable()
                            ->helperText('Isi saat membuat pengguna baru. Kosongkan saat tidak ingin mengubahnya.')
                            ->required(fn (string $operation): bool => $operation === 'create')
                            ->minLength(8)
                            ->maxLength(150)
                            ->dehydrated(fn (?string $state): bool => filled($state))
                            ->columnSpanFull(),
                    ]),
                ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        return parent::table($table)
            ->columns([
                TextColumn::make('username')
                    ->label('Username')
                    ->searchable()
                    ->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('email')
                    ->label('Alamat Email')
                    ->searchable()
                    ->sortable(),
                TextColumn::make('role_name')
                    ->label('Peran')
                    ->state(fn (User $record): string => $record->roles->first()?->name ?? 'Belum diterapkan')
                    ->badge()
                    ->color(fn (string $state): string => $state === 'Belum diterapkan' ? 'gray' : 'info'),
                TextColumn::make('is_active')
                    ->label('Status Akun')
                    ->formatStateUsing(fn (bool $state): string => $state ? 'Aktif' : 'Nonaktif')
                    ->badge()
                    ->color(fn (bool $state): string => $state ? 'success' : 'danger')
                    ->sortable(),
            ])
            ->filters([
                SelectFilter::make('role')
                    ->label('Peran')
                    ->options(fn (): array => Role::query()
                        ->where('tenant_id', auth()->user()?->tenant_id)
                        ->orderBy('name')
                        ->pluck('name', 'id')
                        ->all())
                    ->searchable()
                    ->preload()
                    ->query(fn (Builder $query, array $data): Builder => $query->when(
                        filled($data['value'] ?? null),
                        fn (Builder $userQuery): Builder => $userQuery->whereHas(
                            'roles',
                            fn (Builder $roleQuery): Builder => $roleQuery->where('roles.id', $data['value']),
                        ),
                    )),
                SelectFilter::make('is_active')
                    ->label('Status akun')
                    ->options([
                        '1' => 'Aktif',
                        '0' => 'Nonaktif',
                    ]),
                SelectFilter::make('profile_type')
                    ->label('Jenis profil')
                    ->options([
                        'student' => 'Siswa',
                        'employee' => 'Official/Pelatih',
                        'none' => 'Tanpa profil',
                    ])
                    ->query(fn (Builder $query, array $data): Builder => match ($data['value'] ?? null) {
                        'student' => $query->whereHas('student'),
                        'employee' => $query->whereHas('employee'),
                        'none' => $query->whereDoesntHave('student')->whereDoesntHave('employee'),
                        default => $query,
                    }),
            ])
            ->recordActions([
                Action::make('assignRole')
                    ->label('Atur Peran')
                    ->icon(Heroicon::OutlinedUserCircle)
                    ->iconButton()
                    ->tooltip('Atur peran')
                    ->schema([
                        Section::make('Peran Pengguna')
                            ->description('Pilih satu peran yang akan digunakan pengguna ini.')
                            ->extraAttributes(['class' => 'ssb-user-role-form'])
                            ->schema([
                                Select::make('role_id')
                                    ->label('Peran')
                                    ->placeholder('Pilih peran')
                                    ->native(false)
                                    ->searchable()
                                    ->preload()
                                    ->options(fn (): array => Role::query()
                                        ->where('tenant_id', auth()->user()?->tenant_id)
                                        ->orderBy('name')
                                        ->pluck('name', 'id')
                                        ->all()),
                            ]),
                    ])
                    ->fillForm(fn (User $record): array => [
                        'role_id' => $record->roles()->value('roles.id'),
                    ])
                    ->visible(fn (User $record): bool => ($user = auth()->user()) instanceof User
                        && ! $record->hasRole('admin')
                        && ($user->hasRole('admin') || $user->hasPermission('user.assign_role')))
                    ->action(function (Action $action, User $record, array $data): void {
                        $user = auth()->user();
                        abort_unless($user instanceof User && ($user->hasRole('admin') || $user->hasPermission('user.assign_role')), 403);
                        abort_unless((string) $record->tenant_id === (string) $user->tenant_id, 404);
                        $roleId = $data['role_id'] ?? null;
                        $role = filled($roleId) ? Role::query()
                            ->where('tenant_id', $user->tenant_id)
                            ->whereKey($roleId)
                            ->first() : null;

                        if (filled($roleId) && ! $role instanceof Role) {
                            Notification::make()
                                ->danger()
                                ->title('Peran tidak valid')
                                ->body('Peran yang dipilih tidak tersedia pada tenant ini.')
                                ->send();
                            $action->halt();
                        }

                        if ($role instanceof Role && ! $role->is_system && $record->employee === null) {
                            Notification::make()
                                ->danger()
                                ->title('Data Official diperlukan')
                                ->body('User Custom Role wajib memiliki data Official sebelum peran dapat diterapkan.')
                                ->send();
                            $action->halt();
                        }

                        $record->roles()->sync($role instanceof Role ? [$role->getKey()] : []);
                        $record->forgetPermissionCache();
                        Notification::make()->success()->title('Peran pengguna diperbarui')->send();
                    }),
                Action::make('activate')
                    ->label('Aktifkan')
                    ->icon(Heroicon::OutlinedLockOpen)
                    ->iconButton()
                    ->tooltip('Aktifkan pengguna')
                    ->color('success')
                    ->visible(fn (User $record): bool => ! $record->is_active && static::canManageStatus($record, 'user.activate'))
                    ->action(function (User $record): void {
                        static::authorizeStatus($record, 'user.activate');
                        $record->update(['is_active' => true]);
                    }),
                Action::make('deactivate')
                    ->label('Nonaktifkan')
                    ->icon(Heroicon::OutlinedLockClosed)
                    ->iconButton()
                    ->tooltip('Nonaktifkan pengguna')
                    ->color('warning')
                    ->requiresConfirmation()
                    ->visible(fn (User $record): bool => $record->is_active
                        && ! $record->hasRole('admin')
                        && static::canManageStatus($record, 'user.deactivate'))
                    ->action(function (User $record): void {
                        static::authorizeStatus($record, 'user.deactivate');
                        $record->update(['is_active' => false]);
                    }),
                Action::make('resetPassword')
                    ->label('Atur Ulang Kata Sandi')
                    ->icon(Heroicon::OutlinedKey)
                    ->iconButton()
                    ->tooltip('Atur ulang kata sandi')
                    ->schema([TextInput::make('password')->label('Kata sandi baru')->password()->revealable()->required()->minLength(8)])
                    ->visible(fn (User $record): bool => static::canManageStatus($record, 'user.reset_password'))
                    ->action(function (User $record, array $data): void {
                        static::authorizeStatus($record, 'user.reset_password');
                        $record->update(['password' => Hash::make($data['password'])]);

                        $currentUser = auth()->user();

                        if ($currentUser instanceof User && $currentUser->is($record)) {
                            $updatedUser = $record->fresh('roles');
                            auth()->setUser($updatedUser);
                            $guard = auth()->guard();
                            Session::put(
                                'password_hash_' . auth()->getDefaultDriver(),
                                $guard->hashPasswordForCookie($updatedUser->getAuthPassword()),
                            );
                        }

                        Notification::make()->success()->title('Kata sandi pengguna berhasil diubah')->send();
                    }),
                DeleteAction::make()
                    ->label('Hapus Pengguna')
                    ->icon(Heroicon::OutlinedTrash)
                    ->iconButton()
                    ->tooltip(function (User $record): string {
                        $actor = auth()->user() instanceof User ? auth()->user() : null;

                        return static::canDelete($record) ? 'Hapus pengguna' : $record->deletionRestrictionMessage($actor);
                    })
                    ->visible(fn (User $record): bool => static::canShowDelete($record))
                    ->disabled(fn (User $record): bool => ! static::canDelete($record))
                    ->before(function (User $record, DeleteAction $action): void {
                        if (static::canDelete($record)) {
                            return;
                        }

                        Notification::make()
                            ->warning()
                            ->title('Pengguna tidak dapat dihapus')
                            ->body($record->deletionRestrictionMessage(auth()->user() instanceof User ? auth()->user() : null))
                            ->send();

                        $action->halt();
                    }),
            ]);
    }

    public static function canDelete(Model $record): bool
    {
        return $record instanceof User
            && parent::canDelete($record)
            && static::canDeleteSuperAdmin($record)
            && $record->canBeDeletedBy(auth()->user() instanceof User ? auth()->user() : null);
    }

    /** @return Builder<User> */
    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()
            ->with('roles')
            ->selectRaw(<<<'SQL'
                users.*,
                CASE
                    WHEN EXISTS (SELECT 1 FROM students WHERE students.user_id = users.id) THEN 'student'
                    WHEN EXISTS (SELECT 1 FROM employees WHERE employees.user_id = users.id) THEN 'employee'
                    WHEN EXISTS (SELECT 1 FROM student_attendance_entries WHERE student_attendance_entries.recorded_by = users.id) THEN 'student_attendance'
                    WHEN EXISTS (SELECT 1 FROM tournament_rosters WHERE tournament_rosters.assigned_by = users.id) THEN 'tournament_roster'
                    WHEN EXISTS (SELECT 1 FROM player_reports WHERE player_reports.uploaded_by = users.id) THEN 'player_report'
                    WHEN EXISTS (SELECT 1 FROM promotion_runs WHERE promotion_runs.executed_by = users.id) THEN 'promotion_run'
                    WHEN EXISTS (SELECT 1 FROM announcements WHERE announcements.created_by = users.id) THEN 'announcement'
                    WHEN EXISTS (SELECT 1 FROM marketplace_orders WHERE marketplace_orders.buyer_user_id = users.id) THEN 'marketplace_order'
                    ELSE NULL
                END AS deletion_reference
            SQL)
            ->orderBy('email')
            ->orderBy('id');
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ManageUsers::route('/'),
        ];
    }

    private static function canManageStatus(User $record, string $permission): bool
    {
        $user = auth()->user();

        return $user instanceof User
            && (string) $record->tenant_id === (string) $user->tenant_id
            && ($user->hasRole('admin') || $user->hasPermission($permission));
    }

    private static function canShowDelete(User $record): bool
    {
        $user = auth()->user();

        if (! $user instanceof User
            || (string) $user->getKey() === (string) $record->getKey()
            || ! parent::canDelete($record)) {
            return false;
        }

        return ! $record->isSuperAdmin() || $user->hasRole('admin');
    }

    private static function canDeleteSuperAdmin(User $record): bool
    {
        if (! $record->isSuperAdmin()) {
            return true;
        }

        $user = auth()->user();

        return $user instanceof User && $user->hasRole('admin');
    }

    private static function authorizeStatus(User $record, string $permission): void
    {
        abort_unless(static::canManageStatus($record, $permission), 403);
    }

    private static function uniqueEmailRule(TextInput $component): Closure
    {
        return function (string $attribute, mixed $value, Closure $fail) use ($component): void {
            $user = auth()->user();

            if (! $user instanceof User || ! is_string($value)) {
                return;
            }

            $query = User::query()
                ->where('tenant_id', $user->tenant_id)
                ->whereRaw('LOWER(email) = ?', [Str::lower(trim($value))]);
            $record = $component->getRecord();

            if ($record instanceof User) {
                $query->whereKeyNot($record->getKey());
            }

            if ($query->exists()) {
                $fail('Alamat email sudah digunakan oleh pengguna lain.');
            }
        };
    }
}
