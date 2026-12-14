<?php

namespace App\Filament\Lts\Resources\Tenants\RelationManagers;

use App\Filament\Lts\Resources\Tenants\TenantResource;
use App\Models\Employee;
use App\Models\LtsUser;
use App\Models\Tenant;
use App\Models\User;
use App\Services\LtsTenantAdminAccountService;
use App\Services\LtsTenantImpersonationService;
use App\Support\EmailNormalizer;
use Filament\Actions\Action;
use Filament\Actions\CreateAction;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\Page as ResourcePage;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Arr;
use Illuminate\Validation\ValidationException;

class TenantAdminUsersRelationManager extends RelationManager
{
    protected static bool $isLazy = false;

    protected static string $relationship = 'users';

    protected static ?string $title = 'Akun Super Admin SSB';

    protected static ?string $modelLabel = 'Super Admin SSB';

    protected static ?string $pluralModelLabel = 'Akun Super Admin SSB';

    public function isReadOnly(): bool
    {
        return ! $this->resource()::canEdit($this->getOwnerRecord());
    }

    /** @return class-string<TenantResource> */
    private function resource(): string
    {
        $pageClass = $this->getPageClass();
        abort_unless(is_subclass_of($pageClass, ResourcePage::class), 404);

        $resource = $pageClass::getResource();
        abort_unless(is_a($resource, TenantResource::class, true), 404);

        return $resource;
    }

    public function form(Schema $schema): Schema
    {
        return $schema->components([
            TextInput::make('name')
                ->label('Nama Super Admin')
                ->placeholder('Contoh: Budi Santoso')
                ->required()
                ->maxLength(150),
            TextInput::make('email')
                ->label('Email login')
                ->email()
                ->required()
                ->maxLength(150)
                ->mutateStateForValidationUsing(fn (?string $state): ?string => EmailNormalizer::normalize($state))
                ->dehydrateStateUsing(fn (?string $state): ?string => EmailNormalizer::normalize($state))
                ->unique(User::class, 'email', ignoreRecord: true)
                ->validationMessages([
                    'unique' => 'Email ini sudah digunakan akun SSB lain.',
                ]),
            TextInput::make('password')
                ->label(fn (string $operation): string => $operation === 'create'
                    ? 'Kata sandi awal (opsional)'
                    : 'Kata sandi baru (opsional)')
                ->password()
                ->revealable()
                ->minLength(8)
                ->maxLength(150)
                ->helperText(fn (string $operation): string => $operation === 'create'
                    ? 'Kosongkan untuk mengirim tautan atur kata sandi ke email di atas.'
                    : 'Kosongkan jika tidak ingin mengubah kata sandi saat ini.')
                ->dehydrated(fn (?string $state): bool => filled($state)),
            Toggle::make('is_active')
                ->label('Akun aktif')
                ->default(true),
        ]);
    }

    public function table(Table $table): Table
    {
        $tenant = $this->getOwnerRecord();
        abort_unless($tenant instanceof Tenant, 404);
        $resource = $this->resource();

        return $table
            ->modifyQueryUsing(fn (Builder $query): Builder => $query
                ->with('employee:id,user_id,full_name')
                ->whereHas('roles', fn (Builder $roleQuery): Builder => $roleQuery
                    ->where('roles.tenant_id', $tenant->getKey())
                    ->where('roles.code', 'admin')))
            ->columns([
                TextColumn::make('employee.full_name')
                    ->label('Nama')
                    ->state(fn (User $record): string => ($record->employee instanceof Employee ? $record->employee->full_name : null) ?: 'Administrator SSB')
                    ->searchable()
                    ->weight('bold'),
                TextColumn::make('email')
                    ->label('Email login')
                    ->searchable()
                    ->copyable(),
                TextColumn::make('is_active')
                    ->label('Status')
                    ->badge()
                    ->formatStateUsing(fn (bool $state): string => $state ? 'Aktif' : 'Nonaktif')
                    ->color(fn (bool $state): string => $state ? 'success' : 'gray'),
                TextColumn::make('last_login_at')
                    ->label('Login terakhir')
                    ->dateTime('d M Y H:i')
                    ->placeholder('Belum pernah login')
                    ->sortable(),
                TextColumn::make('created_at')
                    ->label('Dibuat')
                    ->dateTime('d M Y')
                    ->sortable(),
            ])
            ->headerActions([
                CreateAction::make()
                    ->label('Tambah Super Admin')
                    ->icon(Heroicon::OutlinedUserPlus)
                    ->modalHeading('Tambah Akun Super Admin SSB')
                    ->modalSubmitActionLabel('Buat Akun')
                    ->visible(fn (): bool => $resource::canEdit($tenant))
                    ->using(function (array $data) use ($tenant, $resource): User {
                        $actor = $resource::operator();
                        abort_unless($actor !== null, 403);

                        try {
                            return app(LtsTenantAdminAccountService::class)->createSuperAdmin($tenant, $data, $actor);
                        } catch (ValidationException $exception) {
                            Notification::make()
                                ->danger()
                                ->title('Gagal membuat akun Super Admin')
                                ->body(implode(' ', Arr::flatten($exception->errors())))
                                ->send();

                            throw $exception;
                        }
                    })
                    ->successNotificationTitle('Akun Super Admin SSB berhasil ditambahkan'),
            ])
            ->recordActions([
                EditAction::make()
                    ->label('Ubah')
                    ->iconButton()
                    ->tooltip('Ubah nama, email, kata sandi, atau status akun')
                    ->visible(fn (User $record): bool => $resource::canEdit($tenant))
                    ->mutateRecordDataUsing(function (array $data, User $record): array {
                        $data['name'] = ($record->employee instanceof Employee ? $record->employee->full_name : null) ?: 'Administrator SSB';

                        return $data;
                    })
                    ->using(function (User $record, array $data) use ($tenant, $resource): User {
                        $actor = $resource::operator();
                        abort_unless($actor !== null, 403);

                        try {
                            return app(LtsTenantAdminAccountService::class)->updateSuperAdmin($tenant, $record, $data, $actor);
                        } catch (ValidationException $exception) {
                            Notification::make()
                                ->danger()
                                ->title('Gagal memperbarui akun Super Admin')
                                ->body(implode(' ', Arr::flatten($exception->errors())))
                                ->send();

                            throw $exception;
                        }
                    })
                    ->successNotificationTitle('Akun Super Admin SSB diperbarui'),
                Action::make('toggleActive')
                    ->label(fn (User $record): string => $record->is_active ? 'Nonaktifkan' : 'Aktifkan')
                    ->icon(fn (User $record): Heroicon => $record->is_active
                        ? Heroicon::OutlinedPauseCircle
                        : Heroicon::OutlinedCheckCircle)
                    ->iconButton()
                    ->tooltip(fn (User $record): string => $record->is_active
                        ? 'Nonaktifkan akun Super Admin ini'
                        : 'Aktifkan kembali akun Super Admin ini')
                    ->color(fn (User $record): string => $record->is_active ? 'warning' : 'success')
                    ->requiresConfirmation()
                    ->visible(fn (User $record): bool => $resource::canEdit($tenant))
                    ->action(function (User $record) use ($tenant, $resource): void {
                        $actor = $resource::operator();
                        abort_unless($actor !== null, 403);

                        $nextActive = ! $record->is_active;

                        app(LtsTenantAdminAccountService::class)->updateSuperAdmin($tenant, $record, [
                            'name' => ($record->employee instanceof Employee ? $record->employee->full_name : null) ?: 'Administrator SSB',
                            'email' => $record->email,
                            'is_active' => $nextActive,
                        ], $actor);

                        Notification::make()
                            ->success()
                            ->title($nextActive ? 'Akun Super Admin diaktifkan' : 'Akun Super Admin dinonaktifkan')
                            ->send();
                    }),
                Action::make('sendResetLink')
                    ->label('Kirim link reset sandi')
                    ->icon(Heroicon::OutlinedEnvelope)
                    ->iconButton()
                    ->tooltip('Kirim tautan atur/reset kata sandi ke email akun ini')
                    ->color('info')
                    ->requiresConfirmation()
                    ->modalHeading('Kirim tautan reset kata sandi?')
                    ->modalDescription(fn (User $record): string => "Tautan untuk mengatur kata sandi baru akan dikirim ke {$record->email}.")
                    ->visible(fn (User $record): bool => $resource::canEdit($tenant) && filled($record->email))
                    ->action(function (User $record) use ($tenant, $resource): void {
                        $actor = $resource::operator();
                        abort_unless($actor !== null, 403);

                        app(LtsTenantAdminAccountService::class)->sendPasswordResetLink($tenant, $record, $actor);

                        Notification::make()
                            ->success()
                            ->title('Tautan reset kata sandi dikirim')
                            ->body("Email reset kata sandi telah dikirim ke {$record->email}.")
                            ->send();
                    }),
                Action::make('impersonateAdmin')
                    ->label('Masuk sebagai admin ini')
                    ->icon(Heroicon::OutlinedArrowRightOnRectangle)
                    ->iconButton()
                    ->tooltip('Masuk ke Dashboard SSB menggunakan akun Super Admin ini')
                    ->color('primary')
                    ->visible(function (User $record) use ($resource): bool {
                        $operator = $resource::operator();

                        return $operator instanceof LtsUser
                            && $operator->is_active
                            && $operator->hasRole('superadmin')
                            && $record->is_active;
                    })
                    ->action(function (User $record, LtsTenantImpersonationService $impersonation) use ($tenant, $resource): RedirectResponse {
                        $operator = $resource::operator();
                        abort_unless($operator instanceof LtsUser && $operator->is_active && $operator->hasRole('superadmin'), 403);

                        return $impersonation->start(request(), $operator, $tenant, $record);
                    }),
                DeleteAction::make()
                    ->label('Hapus')
                    ->iconButton()
                    ->tooltip('Hapus akun Super Admin ini')
                    ->visible(fn (User $record): bool => $resource::canEdit($tenant) && $record->canBeDeletedBy())
                    ->using(function (User $record) use ($tenant, $resource): void {
                        $actor = $resource::operator();
                        abort_unless($actor !== null, 403);

                        try {
                            app(LtsTenantAdminAccountService::class)->deleteSuperAdmin($tenant, $record, $actor);
                        } catch (ValidationException $exception) {
                            Notification::make()
                                ->danger()
                                ->title('Akun tidak dapat dihapus')
                                ->body(implode(' ', Arr::flatten($exception->errors())))
                                ->send();

                            throw $exception;
                        }
                    }),
            ])
            ->defaultSort('created_at', 'asc')
            ->emptyStateHeading('Belum ada akun Super Admin SSB')
            ->emptyStateDescription('Tambahkan akun Super Admin agar pengelola SSB dapat masuk ke dashboardnya.');
    }
}
