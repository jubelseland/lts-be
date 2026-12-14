<?php

namespace App\Filament\Lts\Resources\Tenants\Tables;

use App\Filament\Lts\Resources\Tenants\TenantResource;
use App\Models\LtsUser;
use App\Models\Tenant;
use App\Models\User;
use App\Services\LtsTenantImpersonationService;
use App\Services\LtsTenantService;
use Filament\Actions\Action;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Actions\ViewAction;
use Filament\Notifications\Notification;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Enums\FiltersLayout;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Livewire\Component as LivewireComponent;

class TenantsTable
{
    /** @param class-string<TenantResource> $resource */
    public static function configure(Table $table, string $resource): Table
    {
        return $table
            ->columns([
                TextColumn::make('name')
                    ->label('Nama SSB')
                    ->searchable()
                    ->sortable()
                    ->weight('bold')
                    ->description(fn (Tenant $record): ?string => filled($record->subdomain)
                        ? $record->subdomain . '.' . config('tenancy.base_domain')
                        : null)
                    ->wrap(),
                TextColumn::make('zone.name')
                    ->label('Zona LTS')
                    ->placeholder('Belum masuk zona')
                    ->description(fn (Tenant $record): ?string => $record->zone?->region?->name)
                    ->sortable()
                    ->wrap(),
                TextColumn::make('main_city')
                    ->label('Kota / Provinsi')
                    ->placeholder('—')
                    ->description(fn (Tenant $record): ?string => $record->main_province)
                    ->searchable(['main_city', 'main_province'])
                    ->wrap(),
                TextColumn::make('email')
                    ->label('Kontak')
                    ->placeholder('—')
                    ->description(fn (Tenant $record): ?string => $record->phone)
                    ->copyable()
                    ->searchable(['email', 'phone']),
                TextColumn::make('super_admin_summary')
                    ->label('Super Admin SSB')
                    ->state(function (Tenant $record): string {
                        $admins = $record->users;
                        $activeCount = (int) ($record->active_super_admins_count ?? $admins->where('is_active', true)->count());

                        if ($activeCount === 0) {
                            return 'Belum ada admin aktif';
                        }

                        $primaryAdmin = $admins->firstWhere('is_active', true);
                        $primaryEmail = $primaryAdmin instanceof User ? $primaryAdmin->email : null;

                        return $activeCount === 1
                            ? ($primaryEmail ?? '1 admin aktif')
                            : "{$activeCount} akun ({$primaryEmail})";
                    })
                    ->badge()
                    ->color(fn (Tenant $record): string => (int) ($record->active_super_admins_count ?? 0) > 0 ? 'info' : 'warning')
                    ->wrap(),
                TextColumn::make('students_count')
                    ->label('Siswa')
                    ->numeric(locale: 'id')
                    ->sortable()
                    ->badge()
                    ->color('gray'),
                TextColumn::make('status')
                    ->label('Status')
                    ->badge()
                    ->formatStateUsing(fn (string $state): string => match ($state) {
                        'active' => 'Aktif',
                        'suspended' => 'Ditangguhkan',
                        'inactive' => 'Nonaktif',
                        default => $state,
                    })
                    ->color(fn (string $state): string => match ($state) {
                        'active' => 'success',
                        'suspended' => 'warning',
                        default => 'gray',
                    }),
            ])
            ->filters([
                SelectFilter::make('status')
                    ->label('Status SSB')
                    ->options([
                        'active' => 'Aktif',
                        'suspended' => 'Ditangguhkan',
                        'inactive' => 'Nonaktif',
                    ]),
                SelectFilter::make('lts_zone_id')
                    ->label('Zona LTS')
                    ->relationship('zone', 'name')
                    ->searchable()
                    ->preload(),
                SelectFilter::make('superadmin_status')
                    ->label('Akun Super Admin')
                    ->options([
                        'with_admin' => 'Sudah punya Super Admin',
                        'without_admin' => 'Belum punya Super Admin',
                    ])
                    ->query(function (Builder $query, array $data): Builder {
                        $value = $data['value'] ?? null;

                        if ($value === 'with_admin') {
                            return $query->whereHas('users', fn (Builder $userQuery): Builder => $userQuery
                                ->where('is_active', true)
                                ->whereHas('roles', fn (Builder $roleQuery): Builder => $roleQuery
                                    ->whereColumn('roles.tenant_id', 'users.tenant_id')
                                    ->where('roles.code', 'admin')));
                        }

                        if ($value === 'without_admin') {
                            return $query->whereDoesntHave('users', fn (Builder $userQuery): Builder => $userQuery
                                ->where('is_active', true)
                                ->whereHas('roles', fn (Builder $roleQuery): Builder => $roleQuery
                                    ->whereColumn('roles.tenant_id', 'users.tenant_id')
                                    ->where('roles.code', 'admin')));
                        }

                        return $query;
                    }),
            ])
            ->filtersLayout(FiltersLayout::AboveContent)
            ->filtersFormColumns(['default' => 1, 'sm' => 3])
            ->deferFilters(false)
            ->recordActions([
                ViewAction::make()
                    ->label('Lihat')
                    ->iconButton()
                    ->tooltip('Lihat detail SSB & daftar Super Admin')
                    ->visible(fn (Tenant $record): bool => $resource::canView($record) && ! $resource::canEdit($record)),
                EditAction::make()
                    ->label('Kelola SSB')
                    ->icon(Heroicon::OutlinedCog6Tooth)
                    ->iconButton()
                    ->tooltip('Kelola profil SSB & akun Super Admin SSB')
                    ->visible(fn (Tenant $record): bool => $resource::canEdit($record)),
                Action::make('toggleStatus')
                    ->label(fn (Tenant $record): string => $record->status === 'active' ? 'Tangguhkan SSB' : 'Aktifkan SSB')
                    ->icon(fn (Tenant $record): Heroicon => $record->status === 'active'
                        ? Heroicon::OutlinedPauseCircle
                        : Heroicon::OutlinedCheckCircle)
                    ->iconButton()
                    ->tooltip(fn (Tenant $record): string => $record->status === 'active'
                        ? 'Tangguhkan SSB sementara'
                        : 'Aktifkan kembali SSB')
                    ->color(fn (Tenant $record): string => $record->status === 'active' ? 'warning' : 'success')
                    ->requiresConfirmation()
                    ->modalHeading(fn (Tenant $record): string => ($record->status === 'active' ? 'Tangguhkan' : 'Aktifkan') . " {$record->name}?")
                    ->visible(fn (Tenant $record): bool => $resource::canEdit($record))
                    ->action(function (Tenant $record, LivewireComponent $livewire) use ($resource): void {
                        abort_unless($resource::canEdit($record), 403);

                        $nextStatus = $record->status === 'active' ? 'suspended' : 'active';
                        $record->forceFill(['status' => $nextStatus])->save();

                        Notification::make()
                            ->title($nextStatus === 'active' ? 'SSB diaktifkan' : 'SSB ditangguhkan')
                            ->success()
                            ->send();

                        $livewire->dispatch('tenant-summary-updated');
                    }),
                Action::make('enterDashboard')
                    ->label('Masuk Dashboard SSB')
                    ->icon(Heroicon::OutlinedArrowRightOnRectangle)
                    ->iconButton()
                    ->tooltip('Masuk ke Dashboard SSB ini sebagai Super Admin LTS')
                    ->color('primary')
                    ->visible(fn (Tenant $record): bool => self::canImpersonateTenant($record, $resource))
                    ->action(function (Tenant $record, LtsTenantImpersonationService $impersonation) use ($resource): ?RedirectResponse {
                        $operator = $resource::operator();
                        abort_unless($operator instanceof LtsUser && $operator->is_active && $operator->hasRole('superadmin'), 403);

                        $target = $record->users()
                            ->where('is_active', true)
                            ->whereHas('roles', fn (Builder $query): Builder => $query
                                ->where('roles.tenant_id', $record->getKey())
                                ->where('roles.code', 'admin'))
                            ->orderByDesc('last_login_at')
                            ->orderBy('created_at')
                            ->first();

                        if (! $target instanceof User) {
                            Notification::make()
                                ->danger()
                                ->title('SSB belum memiliki Super Admin aktif')
                                ->body('Tambahkan atau aktifkan akun Super Admin SSB di halaman Kelola SSB terlebih dahulu.')
                                ->send();

                            return null;
                        }

                        return $impersonation->start(request(), $operator, $record, $target);
                    }),
                DeleteAction::make()
                    ->label('Hapus SSB')
                    ->iconButton()
                    ->tooltip('Hapus SSB (hanya jika belum ada data operasional)')
                    ->modalHeading(fn (Tenant $record): string => "Hapus {$record->name}?")
                    ->modalDescription('SSB hanya dapat dihapus jika belum memiliki data siswa, tim, kompetisi, atau transaksi.')
                    ->visible(fn (Tenant $record): bool => $resource::canDelete($record))
                    ->action(function (Tenant $record, LtsTenantService $tenantService, LivewireComponent $livewire) use ($resource): void {
                        $operator = $resource::operator();
                        abort_unless($operator !== null && $resource::canDelete($record), 403);

                        $error = $tenantService->delete($record, $operator);

                        if ($error !== null) {
                            Notification::make()
                                ->danger()
                                ->title('SSB tidak dapat dihapus')
                                ->body($error)
                                ->send();

                            return;
                        }

                        Notification::make()
                            ->success()
                            ->title('SSB berhasil dihapus')
                            ->send();

                        $livewire->dispatch('tenant-summary-updated');
                    }),
            ])
            ->defaultSort('name')
            ->emptyStateHeading('Belum ada SSB terdaftar')
            ->emptyStateDescription('SSB yang disetujui dari Pendaftaran SSB atau dibuat melalui sistem akan tampil di sini.');
    }

    /** @param class-string<TenantResource> $resource */
    private static function canImpersonateTenant(Tenant $tenant, string $resource): bool
    {
        $operator = $resource::operator();

        if (! $operator instanceof LtsUser || ! $operator->is_active || ! $operator->hasRole('superadmin')) {
            return false;
        }

        return (int) ($tenant->active_super_admins_count ?? 0) > 0;
    }
}
