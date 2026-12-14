<?php

namespace App\Filament\Lts\Resources\Tenants\Pages;

use App\Filament\Lts\Resources\Tenants\TenantResource;
use App\Models\LtsUser;
use App\Models\Tenant;
use App\Models\User;
use App\Services\LtsTenantImpersonationService;
use App\Services\LtsTenantService;
use Filament\Actions\Action;
use Filament\Actions\DeleteAction;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\EditRecord;
use Filament\Support\Icons\Heroicon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;

class EditTenant extends EditRecord
{
    protected static string $resource = TenantResource::class;

    protected function getSavedNotificationTitle(): ?string
    {
        return 'Data SSB diperbarui';
    }

    /** @return array<Action> */
    protected function getHeaderActions(): array
    {
        return [
            Action::make('openPortal')
                ->label('Lihat Portal Publik')
                ->icon(Heroicon::OutlinedGlobeAlt)
                ->color('gray')
                ->url(fn (): ?string => $this->portalUrl(), shouldOpenInNewTab: true)
                ->visible(fn (): bool => filled($this->portalUrl())),
            Action::make('enterDashboard')
                ->label('Masuk Dashboard SSB')
                ->icon(Heroicon::OutlinedArrowRightOnRectangle)
                ->color('primary')
                ->visible(function (): bool {
                    $operator = static::getResource()::operator();

                    return $operator instanceof LtsUser
                        && $operator->is_active
                        && $operator->hasRole('superadmin');
                })
                ->action(function (LtsTenantImpersonationService $impersonation): ?RedirectResponse {
                    $operator = static::getResource()::operator();
                    $tenant = $this->getRecord();
                    abort_unless($operator instanceof LtsUser && $operator->is_active && $operator->hasRole('superadmin'), 403);
                    abort_unless($tenant instanceof Tenant, 404);

                    $target = $tenant->users()
                        ->where('is_active', true)
                        ->whereHas('roles', fn (Builder $query): Builder => $query
                            ->where('roles.tenant_id', $tenant->getKey())
                            ->where('roles.code', 'admin'))
                        ->orderByDesc('last_login_at')
                        ->orderBy('created_at')
                        ->first();

                    if (! $target instanceof User) {
                        Notification::make()
                            ->danger()
                            ->title('SSB belum memiliki Super Admin aktif')
                            ->body('Tambahkan atau aktifkan akun Super Admin SSB di bagian bawah terlebih dahulu.')
                            ->send();

                        return null;
                    }

                    return $impersonation->start(request(), $operator, $tenant, $target);
                }),
            DeleteAction::make()
                ->label('Hapus SSB')
                ->modalHeading(fn (): string => 'Hapus ' . $this->getRecord()->name . '?')
                ->modalDescription('SSB hanya dapat dihapus jika belum memiliki data siswa, tim, kompetisi, atau transaksi.')
                ->visible(fn (): bool => static::getResource()::canDelete($this->getRecord()))
                ->action(function (LtsTenantService $tenantService): ?RedirectResponse {
                    $operator = static::getResource()::operator();
                    $tenant = $this->getRecord();
                    abort_unless($operator !== null && static::getResource()::canDelete($tenant), 403);
                    abort_unless($tenant instanceof Tenant, 404);

                    $error = $tenantService->delete($tenant, $operator);

                    if ($error !== null) {
                        Notification::make()
                            ->danger()
                            ->title('SSB tidak dapat dihapus')
                            ->body($error)
                            ->send();

                        return null;
                    }

                    Notification::make()
                        ->success()
                        ->title('SSB berhasil dihapus')
                        ->send();

                    return redirect()->to(static::getResource()::getUrl('index'));
                }),
        ];
    }

    private function portalUrl(): ?string
    {
        $tenant = $this->getRecord();

        if (! $tenant instanceof Tenant || blank($tenant->subdomain)) {
            return null;
        }

        $scheme = request()->getScheme();

        return "{$scheme}://{$tenant->subdomain}." . config('tenancy.base_domain');
    }
}
