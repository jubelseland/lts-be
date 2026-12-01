<?php

namespace App\Filament\Platform\Pages;

use App\Enums\DeploymentMode;
use App\Exceptions\BtnProviderActivationBlocked;
use App\Exceptions\BtnSnapException;
use App\Exceptions\ModeSwitchBlocked;
use App\Exceptions\ModeSwitchConflict;
use App\Models\PlatformSetting;
use App\Models\PlatformUser;
use App\Services\BtnCredentialOwnershipConfirmationService;
use App\Services\BtnPaymentReadiness;
use App\Services\BtnProviderControlService;
use App\Services\DeploymentModeSwitcher;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\Checkbox;
use Filament\Forms\Components\Hidden;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Concerns\InteractsWithTable;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Table;
use UnitEnum;

class DeploymentModeSettings extends Page implements HasTable
{
    use InteractsWithTable;

    protected static string | BackedEnum | null $navigationIcon = Heroicon::OutlinedArrowsRightLeft;

    protected static string | UnitEnum | null $navigationGroup = 'Operasional Platform';

    protected static ?string $navigationLabel = 'Mode Operasional';

    protected static ?string $title = 'Mode Operasional';

    protected static ?int $navigationSort = 1;

    protected string $view = 'filament.platform.pages.deployment-mode-settings';

    public static function canAccess(): bool
    {
        $user = auth('platform')->user();

        return $user instanceof PlatformUser && $user->canManageDeployment();
    }

    /** @return array<int, Action> */
    protected function getHeaderActions(): array
    {
        $actions = [
            'switchMode' => Action::make('switchMode')
                ->label('Ganti Mode')
                ->icon(Heroicon::OutlinedArrowsRightLeft)
                ->modalHeading('Konfirmasi perubahan mode')
                ->modalDescription('Dedicated Binna Banua memakai Giro default merchant untuk pembayaran Siswa, mengizinkan semua Tenant, dan memberi SaaS gratis. LTS memakai Giro Tenant untuk pembayaran Siswa dan mengaktifkan kebijakan subscription. Perubahan ini tidak mengganti credential BTN. Periksa preflight keselamatan sebelum mengonfirmasi.')
                ->schema([
                    Select::make('target_mode')
                        ->label('Mode target')
                        ->options([
                            DeploymentMode::DedicatedTenant->value => DeploymentMode::DedicatedTenant->label(),
                            DeploymentMode::SaaSMultiTenant->value => DeploymentMode::SaaSMultiTenant->label(),
                        ])
                        ->required(),
                    Toggle::make('impact_confirmed')
                        ->label('Saya memahami bahwa mode mengubah kebijakan billing dan rute penerima pembayaran berikutnya.')
                        ->accepted()
                        ->required(),
                    Hidden::make('expected_version')
                        ->default(function (): int {
                            $setting = PlatformSetting::query()->find(1);

                            return $setting === null ? 0 : $setting->version;
                        }),
                ])
                ->requiresConfirmation()
                ->action(function (array $data): void {
                    $actor = auth('platform')->user();

                    abort_unless($actor instanceof PlatformUser && $actor->canManageDeployment(), 403);

                    $targetMode = DeploymentMode::from($data['target_mode']);
                    if (PlatformSetting::query()->find(1)?->mode() === $targetMode) {
                        Notification::make()->title('Mode sudah aktif.')->info()->send();

                        return;
                    }

                    try {
                        app(DeploymentModeSwitcher::class)->switch(
                            $actor,
                            $targetMode,
                            (int) $data['expected_version'],
                        );

                        Notification::make()->title('Mode operasional diperbarui.')->success()->send();
                    } catch (ModeSwitchBlocked $exception) {
                        Notification::make()
                            ->title('Mode tidak dapat diubah')
                            ->body(implode(' ', $exception->blockers))
                            ->danger()
                            ->send();
                    } catch (ModeSwitchConflict) {
                        Notification::make()->title('Preflight kedaluwarsa; muat ulang halaman.')->warning()->send();
                    }
                }),
            'enableBtnProvider' => Action::make('enableBtnProvider')
                ->label('Aktifkan Provider BTN')
                ->icon(Heroicon::OutlinedPlay)
                ->color('success')
                ->visible(fn (): bool => ! (bool) PlatformSetting::query()->find(1)?->btn_provider_enabled)
                ->requiresConfirmation()
                ->modalHeading('Aktifkan Provider BTN?')
                ->modalDescription('Aktivasi hanya menyalakan kontrol Provider. Jika readiness belum lengkap, operasi pembayaran tetap tertahan; aktivasi tidak membuat VA, mengirim request, atau mengubah invoice.')
                ->action(function (): void {
                    $actor = auth('platform')->user();
                    abort_unless($actor instanceof PlatformUser && $actor->canManageDeployment(), 403);

                    try {
                        app(BtnProviderControlService::class)->setEnabled($actor, true);
                        Notification::make()->title('Provider BTN diaktifkan.')->success()->send();
                    } catch (BtnProviderActivationBlocked $exception) {
                        Notification::make()->title('Provider BTN belum dapat diaktifkan')->body(implode(' ', $exception->blockers))->danger()->send();
                    }
                }),
            'disableBtnProvider' => Action::make('disableBtnProvider')
                ->label('Nonaktifkan Provider BTN')
                ->icon(Heroicon::OutlinedStop)
                ->color('danger')
                ->visible(fn (): bool => (bool) PlatformSetting::query()->find(1)?->btn_provider_enabled)
                ->requiresConfirmation()
                ->modalHeading('Nonaktifkan Provider BTN?')
                ->modalDescription('Emergency stop hanya menonaktifkan provider. Data VA dan invoice tetap disimpan.')
                ->action(function (): void {
                    $actor = auth('platform')->user();
                    abort_unless($actor instanceof PlatformUser && $actor->canManageDeployment(), 403);
                    app(BtnProviderControlService::class)->setEnabled($actor, false);
                    Notification::make()->title('Provider BTN dinonaktifkan.')->success()->send();
                }),
            'refreshReadiness' => Action::make('refreshReadiness')
                ->label('Periksa Ulang Kesiapan')
                ->icon(Heroicon::OutlinedArrowPath)
                ->action(function (): void {
                    $actor = auth('platform')->user();
                    abort_unless($actor instanceof PlatformUser && $actor->canManageDeployment(), 403);
                    $readiness = app(BtnPaymentReadiness::class)->evaluate(PlatformSetting::query()->find(1)?->mode());
                    Notification::make()
                        ->title($readiness->ready ? 'Kesiapan pembayaran BTN lulus.' : 'Kesiapan pembayaran BTN belum lulus.')
                        ->body($readiness->blockers === [] ? 'Tidak ada blocker readiness.' : implode(' ', $readiness->blockers))
                        ->{$readiness->ready ? 'success' : 'warning'}()
                        ->send();
                }),
            'confirmCredentialOwnership' => Action::make('confirmCredentialOwnership')
                ->label('Konfirmasi merchant BTN')
                ->icon(Heroicon::OutlinedShieldCheck)
                ->modalHeading('Konfirmasi merchant deployment ini')
                ->modalDescription('Dedicated menargetkan merchant Binna Banua; SaaS Multi Tenant menargetkan merchant Jubelse. Konfirmasi hanya jika credential BTN dan signing key yang terpasang memang diprovisikan untuk merchant target pada deployment ini. Nilai rahasia tidak ditampilkan atau disimpan.')
                ->schema([
                    Checkbox::make('ownership_confirmed')
                        ->label('Saya sudah memastikan credential BTN yang terpasang dimiliki merchant target untuk mode aktif.')
                        ->accepted()
                        ->required(),
                ])
                ->visible(fn (): bool => PlatformSetting::query()->find(1)?->mode() !== null)
                ->requiresConfirmation()
                ->action(function (array $data): void {
                    $actor = auth('platform')->user();
                    abort_unless($actor instanceof PlatformUser && $actor->canManageDeployment(), 403);

                    if (! ($data['ownership_confirmed'] ?? false)) {
                        return;
                    }

                    try {
                        app(BtnCredentialOwnershipConfirmationService::class)->confirm($actor);
                        Notification::make()->title('Konfirmasi merchant BTN tercatat.')->success()->send();
                    } catch (BtnSnapException $exception) {
                        Notification::make()->title('Konfirmasi belum dapat dicatat')->body($exception->getMessage())->danger()->send();
                    }
                }),
        ];

        return [
            $actions['switchMode'],
            $actions['confirmCredentialOwnership'],
            $actions['refreshReadiness'],
            $actions['enableBtnProvider'],
            $actions['disableBtnProvider'],
        ];
    }

    /** @return array<string, mixed> */
    protected function getViewData(): array
    {
        $setting = PlatformSetting::query()->find(1);

        return [
            'setting' => $setting,
            'paymentReadiness' => app(BtnPaymentReadiness::class)->evaluate($setting?->mode()),
        ];
    }

    public function table(Table $table): Table
    {
        return $table
            ->records(fn (): array => $this->getPaymentReadinessRows())
            ->columns([
                TextColumn::make('component')
                    ->label('Komponen'),
                TextColumn::make('status')
                    ->label('Status')
                    ->badge()
                    ->color(fn (array $record): string => $record['color']),
            ])
            ->paginated(false)
            ->emptyStateHeading('Rincian kesiapan belum tersedia');
    }

    /** @return array<int, array{component: string, status: string, color: string}> */
    private function getPaymentReadinessRows(): array
    {
        $setting = PlatformSetting::query()->find(1);
        $readiness = app(BtnPaymentReadiness::class)->evaluate($setting?->mode());

        return [
            ['component' => 'Mode saat ini', 'status' => $setting?->deployment_mode?->label() ?? 'Belum dipilih', 'color' => 'primary'],
            ['component' => 'Merchant internal', 'status' => $readiness->merchantIdentityDerivedFromMode ? ($setting?->mode()?->value === 'dedicated_tenant' ? 'Binna Banua' : 'Jubelse') : 'Belum ditentukan', 'color' => $readiness->merchantIdentityDerivedFromMode ? 'success' : 'warning'],
            ['component' => 'Credential BTN', 'status' => $readiness->credentialsAvailable ? 'Terkonfigurasi' : 'Belum lengkap', 'color' => $readiness->credentialsAvailable ? 'success' : 'warning'],
            ['component' => 'Signing key dan OpenSSL', 'status' => $readiness->signingKeysAvailable ? 'Siap' : 'Belum siap', 'color' => $readiness->signingKeysAvailable ? 'success' : 'warning'],
            ['component' => 'Host BTN', 'status' => $readiness->developmentHost ? 'BTN DEV' : 'Tidak sesuai', 'color' => $readiness->developmentHost ? 'success' : 'warning'],
            ['component' => 'Prefix VA', 'status' => $readiness->partnerPrefixEligible ? 'Valid (5 digit)' : 'Tidak valid', 'color' => $readiness->partnerPrefixEligible ? 'success' : 'warning'],
            ['component' => 'Konfirmasi merchant', 'status' => $readiness->credentialOwnershipConfirmed ? 'Sesuai fingerprint saat ini' : 'Belum dikonfirmasi / fingerprint berubah', 'color' => $readiness->credentialOwnershipConfirmed ? 'success' : 'warning'],
            ['component' => 'Provider BTN', 'status' => $readiness->providerEnabled ? 'Aktif' : 'Nonaktif', 'color' => $readiness->providerEnabled ? 'success' : 'gray'],
            ['component' => 'Routing dan isolasi Tenant', 'status' => $readiness->dedicatedRoutePolicyValid && $readiness->tenantIsolationAvailable ? 'Sesuai' : 'Perlu diperiksa', 'color' => $readiness->dedicatedRoutePolicyValid && $readiness->tenantIsolationAvailable ? 'success' : 'warning'],
            ['component' => 'Giro Tenant', 'status' => $readiness->tenantsMissingGiro === null ? 'Tidak berlaku untuk mode Dedicated' : ($readiness->tenantsMissingGiro === 0 ? 'Semua Tenant sudah menyimpan Giro' : "{$readiness->tenantsMissingGiro} Tenant belum menyimpan Giro"), 'color' => $readiness->tenantsMissingGiro === 0 || $readiness->tenantsMissingGiro === null ? 'success' : 'warning'],
        ];
    }
}
