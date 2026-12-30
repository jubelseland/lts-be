<?php

use App\DTOs\PaymentRouteRequest;
use App\Enums\BtnCredentialOwnerType;
use App\Enums\DeploymentMode;
use App\Enums\PaymentRecipientRoute;
use App\Enums\PaymentRouteStatus;
use App\Exceptions\BtnProviderActivationBlocked;
use App\Exceptions\ModeSwitchConflict;
use App\Filament\App\Pages\TenantProfile;
use App\Filament\Platform\Pages\DeploymentModeSettings;
use App\Jobs\AutoCompleteOpenedTrainingSessions;
use App\Models\BillType;
use App\Models\BtnCredentialOwnershipConfirmation;
use App\Models\BtnPaymentEvent;
use App\Models\BtnProviderStateChange;
use App\Models\DeploymentModeChange;
use App\Models\FinanceBill;
use App\Models\FinancePayment;
use App\Models\FinancePaymentAttempt;
use App\Models\PaymentMethod;
use App\Models\PlatformSetting;
use App\Models\PlatformUser;
use App\Models\Role;
use App\Models\Student;
use App\Models\Tenant;
use App\Models\User;
use App\Services\BtnCredentialFingerprint;
use App\Services\BtnCredentialOwnershipConfirmationService;
use App\Services\BtnPaymentReadiness;
use App\Services\BtnPaymentRouteResolver;
use App\Services\BtnProviderControlService;
use App\Services\DeploymentModePolicy;
use App\Services\DeploymentModeSwitcher;
use App\Services\FinancePaymentPostingService;
use App\Services\PrepareBtnStudentBillPaymentAttempt;
use App\Services\TenantBtnGiroDestinationWriter;
use Filament\Actions\Testing\TestAction;
use Filament\Facades\Filament;
use Filament\Forms\Components\FileUpload;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Symfony\Component\HttpKernel\Exception\HttpException;

beforeEach(function (): void {
    PlatformSetting::query()->findOrFail(1)->forceFill(['btn_provider_enabled' => false])->save();
});

function platformUser(): PlatformUser
{
    return PlatformUser::factory()->create();
}

/** @return array{0: string, 1: string} */
function temporaryBtnRsaKeyPair(): array
{
    $options = ['private_key_bits' => 2048, 'private_key_type' => OPENSSL_KEYTYPE_RSA];
    $herdOpenSslConfig = 'C:\\Program Files\\Herd\\resources\\app.asar.unpacked\\resources\\bin\\openssl.cnf';
    $exportOptions = [];
    if (is_file($herdOpenSslConfig)) {
        $options['config'] = $herdOpenSslConfig;
        $exportOptions['config'] = $herdOpenSslConfig;
    }
    $key = openssl_pkey_new($options);

    if (! $key instanceof OpenSSLAsymmetricKey || ! openssl_pkey_export($key, $privateKey, null, $exportOptions)) {
        throw new RuntimeException('Unable to generate test RSA key pair.');
    }

    $details = openssl_pkey_get_details($key);
    $privatePath = tempnam(sys_get_temp_dir(), 'btn-test-private-');
    $publicPath = tempnam(sys_get_temp_dir(), 'btn-test-public-');
    file_put_contents($privatePath, $privateKey);
    file_put_contents($publicPath, $details['key']);

    return [$privatePath, $publicPath];
}

function setDeploymentMode(DeploymentMode $mode): void
{
    PlatformSetting::query()->findOrFail(1)->forceFill([
        'deployment_mode' => $mode,
        'dedicated_tenant_id' => null,
    ])->save();
}

function studentInvoice(Tenant $tenant, ?Student $student = null): array
{
    $student ??= Student::factory()->create(['tenant_id' => $tenant->getKey(), 'phone' => null]);
    $billType = BillType::factory()->create(['tenant_id' => $tenant->getKey()]);
    $bill = FinanceBill::factory()->create([
        'tenant_id' => $tenant->getKey(),
        'student_id' => $student->getKey(),
        'bill_type_id' => $billType->getKey(),
    ]);

    return [$student, $bill];
}

function tenantAdmin(Tenant $tenant): User
{
    $user = User::factory()->create(['tenant_id' => $tenant->getKey()]);
    $role = Role::query()->firstOrCreate([
        'tenant_id' => $tenant->getKey(),
        'code' => 'admin',
    ], [
        'name' => 'Administrator',
        'is_system' => true,
    ]);
    $user->roles()->attach($role->getKey());

    return $user;
}

it('allows every active Platform user to access and change deployment mode', function (): void {
    $platformUser = platformUser();
    $otherPlatformUser = PlatformUser::factory()->create();

    expect($platformUser->canManageDeployment())->toBeTrue()
        ->and($otherPlatformUser->canManageDeployment())->toBeTrue();

    auth('platform')->login($platformUser);
    expect(DeploymentModeSettings::canAccess())->toBeTrue();

    auth('platform')->login($otherPlatformUser);
    expect(DeploymentModeSettings::canAccess())->toBeTrue();
    $this->actingAs($otherPlatformUser, 'platform')
        ->get('/platform/deployment-mode-settings')
        ->assertOk();

    $saved = app(DeploymentModeSwitcher::class)->switch($otherPlatformUser, DeploymentMode::SaaSMultiTenant, 0);
    expect($saved->mode())->toBe(DeploymentMode::SaaSMultiTenant);

    $otherPlatformUser->update(['is_active' => false]);
    expect($otherPlatformUser->fresh()->canManageDeployment())->toBeFalse();
});

it('renders interactive mode and BTN controls in the Filament Platform page', function (): void {
    $platformUser = platformUser();
    $this->actingAs($platformUser, 'platform');
    app(DeploymentModeSwitcher::class)->switch($platformUser, DeploymentMode::SaaSMultiTenant, 0);
    Tenant::factory()->create();

    $response = $this->get('/platform/deployment-mode-settings')
        ->assertOk()
        ->assertSee('Mode aktif')
        ->assertSee('Langkah 1 · Ganti mode')
        ->assertSee('Langkah 5 · Aktifkan Provider BTN')
        ->assertSee('Ganti Mode')
        ->assertSee('Konfirmasi merchant BTN')
        ->assertSee('Aktifkan Provider BTN')
        ->assertSee('Periksa Ulang Kesiapan')
        ->assertSee('Kesiapan Pembayaran BTN')
        ->assertSee('Catatan kesiapan pembayaran')
        ->assertSee('1 Tenant belum menyimpan Giro untuk rute pembayaran Siswa.')
        ->assertSee('Status provider aktif tidak otomatis berarti pembayaran siap.')
        ->assertSee('fi-ta-table', false)
        ->assertDontSee('Halaman Rincian dan Riwayat')
        ->assertDontSee('Urutan Pengaturan BTN')
        ->assertDontSee('Ringkasan Mode Operasional')
        ->assertDontSee('Migrasi kontrol status Provider BTN belum diterapkan');

    $html = $response->getContent();
    $readinessSummaryPosition = strpos($html, 'Catatan kesiapan pembayaran');
    $readinessTablePosition = strpos($html, 'fi-ta-table');
    $headerActionsStart = strpos($html, 'fi-header-actions-ctn');
    $headerActionsHtml = $headerActionsStart === false ? $html : substr($html, $headerActionsStart);
    $actionPositions = array_map(fn (string $label): int | false => strpos($headerActionsHtml, $label), [
        'Ganti Mode',
        'Konfirmasi merchant BTN',
        'Periksa Ulang Kesiapan',
        'Aktifkan Provider BTN',
    ]);

    expect($readinessSummaryPosition)->toBeLessThan($readinessTablePosition)
        ->and($actionPositions[0])->toBeLessThan($actionPositions[1])
        ->and($actionPositions[1])->toBeLessThan($actionPositions[2])
        ->and($actionPositions[2])->toBeLessThan($actionPositions[3]);
});

it('renders each BTN audit list as a native Filament table on its own Platform page', function (): void {
    $this->actingAs(platformUser(), 'platform');

    foreach ([
        ['/platform/deployment-mode-preflight', 'Preflight pergantian mode', 'fi-ta-table'],
        ['/platform/btn-merchant-confirmations', 'Riwayat Konfirmasi Merchant BTN', 'fi-ta-table'],
        ['/platform/btn-provider-history', 'Riwayat Provider BTN', 'fi-ta-table'],
        ['/platform/deployment-mode-history', 'Riwayat Perubahan Mode', 'fi-ta-table'],
    ] as [$url, $heading, $tableClass]) {
        $this->get($url)
            ->assertOk()
            ->assertSee($heading)
            ->assertSee($tableClass, false);
    }
});

it('treats a selected active mode as a no-op through the Filament action', function (): void {
    $owner = platformUser();
    setDeploymentMode(DeploymentMode::DedicatedTenant);
    $this->actingAs($owner, 'platform');
    Filament::setCurrentPanel(Filament::getPanel('platform'));

    Livewire::test(DeploymentModeSettings::class)
        ->callAction('switchMode', [
            'target_mode' => DeploymentMode::DedicatedTenant->value,
            'impact_confirmed' => true,
            'expected_version' => 0,
        ]);

    expect(PlatformSetting::query()->findOrFail(1)->version)->toBe(0)
        ->and(DeploymentModeChange::query()->count())->toBe(0);
});

it('allows switching to SaaS while tenants are missing Giro and payment readiness is incomplete', function (): void {
    $owner = platformUser();
    setDeploymentMode(DeploymentMode::DedicatedTenant);
    Tenant::factory()->count(2)->create(['phone' => null]);
    $this->actingAs($owner, 'platform');
    Filament::setCurrentPanel(Filament::getPanel('platform'));

    Livewire::test(DeploymentModeSettings::class)
        ->callAction('switchMode', [
            'target_mode' => DeploymentMode::SaaSMultiTenant->value,
            'impact_confirmed' => true,
            'expected_version' => 0,
        ]);

    $readiness = app(BtnPaymentReadiness::class)->evaluate(DeploymentMode::SaaSMultiTenant);

    expect(PlatformSetting::query()->findOrFail(1)->mode())->toBe(DeploymentMode::SaaSMultiTenant)
        ->and(DeploymentModeChange::query()->count())->toBe(1)
        ->and($readiness->ready)->toBeFalse()
        ->and($readiness->providerEnabled)->toBeFalse()
        ->and($readiness->tenantsMissingGiro)->toBe(2);
});

it('allows switching modes when only an offline payment attempt is pending', function (): void {
    $owner = platformUser();
    $tenant = Tenant::factory()->create(['phone' => null]);
    [$student, $bill] = studentInvoice($tenant);
    FinancePaymentAttempt::factory()->create([
        'tenant_id' => $tenant->getKey(),
        'finance_bill_id' => $bill->getKey(),
    ]);
    $this->actingAs($owner, 'platform');
    Filament::setCurrentPanel(Filament::getPanel('platform'));

    Livewire::test(DeploymentModeSettings::class)
        ->callAction('switchMode', [
            'target_mode' => DeploymentMode::DedicatedTenant->value,
            'impact_confirmed' => true,
            'expected_version' => 0,
        ]);

    expect(PlatformSetting::query()->findOrFail(1)->mode())->toBe(DeploymentMode::DedicatedTenant)
        ->and(DeploymentModeChange::query()->count())->toBe(1);
});

it('runs merchant, provider, emergency stop, and readiness actions without BTN requests', function (): void {
    $owner = platformUser();
    setDeploymentMode(DeploymentMode::DedicatedTenant);
    [$privateKeyPath, $publicKeyPath] = temporaryBtnRsaKeyPair();
    config([
        'btn.base_url' => 'https://devapi.btn.co.id',
        'btn.institution_code' => '9333',
        'btn.oauth_id' => 'test-oauth-id',
        'btn.api_key' => 'test-api-key',
        'btn.api_secret' => 'test-api-secret',
        'btn.private_key_path' => $privateKeyPath,
        'btn.public_key_path' => $publicKeyPath,
        'btn.origin' => 'https://ssb.test',
        'btn.channel_id' => '00001',
        'btn.partner_service_id' => '93333',
    ]);
    Http::fake();
    $this->actingAs($owner, 'platform');
    Filament::setCurrentPanel(Filament::getPanel('platform'));

    try {
        Livewire::test(DeploymentModeSettings::class)
            ->callAction('confirmCredentialOwnership', ['ownership_confirmed' => true]);
        expect(BtnCredentialOwnershipConfirmation::query()->count())->toBe(1);

        Livewire::test(DeploymentModeSettings::class)->callAction('enableBtnProvider');
        expect(PlatformSetting::query()->findOrFail(1)->btn_provider_enabled)->toBeTrue();

        Livewire::test(DeploymentModeSettings::class)->callAction('refreshReadiness');
        Livewire::test(DeploymentModeSettings::class)->callAction('disableBtnProvider');
        expect(PlatformSetting::query()->findOrFail(1)->btn_provider_enabled)->toBeFalse()
            ->and(BtnProviderStateChange::query()->count())->toBe(2);
        Http::assertNothingSent();
    } finally {
        @unlink($privateKeyPath);
        @unlink($publicKeyPath);
    }
});

it('keeps inactive Platform accounts out of the page and mutation service', function (): void {
    $inactive = PlatformUser::factory()->create(['is_active' => false]);
    $this->actingAs($inactive, 'platform')
        ->get('/platform/deployment-mode-settings')
        ->assertForbidden();

    expect(fn () => app(BtnProviderControlService::class)->setEnabled($inactive, false))
        ->toThrow(HttpException::class);
});

it('switches mode under a version lock and records an audit snapshot', function (): void {
    $owner = platformUser();

    $switcher = app(DeploymentModeSwitcher::class);
    $result = $switcher->preflight(DeploymentMode::SaaSMultiTenant);

    expect($result->allowed)->toBeTrue();

    $saved = $switcher->switch($owner, DeploymentMode::SaaSMultiTenant, $result->currentVersion);
    expect($saved->deployment_mode)->toBe(DeploymentMode::SaaSMultiTenant)
        ->and($saved->version)->toBe(1)
        ->and(DeploymentModeChange::query()->count())->toBe(1)
        ->and(DeploymentModeChange::query()->first()->actor_platform_user_id)->toBe($owner->getKey())
        ->and(DeploymentModeChange::query()->first()->credential_owner_type)->toBe(BtnCredentialOwnerType::Platform)
        ->and(DeploymentModeChange::query()->first()->credential_owner_key)->toBe('JUBELSE')
        ->and(app(BtnPaymentReadiness::class)->evaluate($saved->mode())->ready)->toBeFalse();
});

it('saves an initial mode without manual merchant metadata and derives the internal identity', function (): void {
    $owner = platformUser();
    PlatformSetting::query()->findOrFail(1)->forceFill(['btn_provider_enabled' => true])->save();

    $saved = app(DeploymentModeSwitcher::class)->switch($owner, DeploymentMode::DedicatedTenant, 0);

    expect($saved->mode())->toBe(DeploymentMode::DedicatedTenant)
        ->and(config('btn.credential_owner_type'))->toBeNull()
        ->and(config('btn.credential_owner_tenant_id'))->toBeNull()
        ->and(config('btn.credential_owner_key'))->toBeNull()
        ->and(DeploymentModeChange::query()->first()->credential_owner_type)->toBe(BtnCredentialOwnerType::DedicatedMerchant)
        ->and(DeploymentModeChange::query()->first()->credential_owner_key)->toBe('BINNA_BANUA')
        ->and($saved->btn_provider_enabled)->toBeFalse()
        ->and(BtnProviderStateChange::query()->first()->new_state)->toBeFalse();
});

it('is idempotent for a repeated target and rejects a stale competing mode change', function (): void {
    $owner = platformUser();
    $switcher = app(DeploymentModeSwitcher::class);

    $switcher->switch($owner, DeploymentMode::SaaSMultiTenant, 0);
    $sameTarget = $switcher->switch($owner, DeploymentMode::SaaSMultiTenant, 0);

    expect($sameTarget->version)->toBe(1)
        ->and(DeploymentModeChange::query()->count())->toBe(1);

    expect(fn () => $switcher->switch($owner, DeploymentMode::DedicatedTenant, 0))
        ->toThrow(ModeSwitchConflict::class);
});

it('derives merchant identity from mode without requiring manual owner metadata', function (): void {
    platformUser();

    $preflight = app(DeploymentModeSwitcher::class)->preflight(DeploymentMode::SaaSMultiTenant);
    $readiness = app(BtnPaymentReadiness::class)->evaluate(DeploymentMode::SaaSMultiTenant);

    expect($preflight->allowed)->toBeTrue()
        ->and($preflight->blockers)->toBeEmpty()
        ->and($readiness->ready)->toBeFalse()
        ->and($readiness->merchantIdentityDerivedFromMode)->toBeTrue()
        ->and(collect($readiness->blockers)->join(' '))->toContain('Kepemilikan credential BTN belum dikonfirmasi')
        ->and(collect($readiness->blockers)->join(' '))->not->toContain('Metadata pemilik merchant BTN');
});

it('requires credential ownership confirmation for the current mode and exact credential fingerprint', function (): void {
    $actor = platformUser();
    setDeploymentMode(DeploymentMode::DedicatedTenant);
    [$privateKeyPath, $publicKeyPath] = temporaryBtnRsaKeyPair();
    config([
        'btn.base_url' => 'https://devapi.btn.co.id',
        'btn.institution_code' => '9333',
        'btn.oauth_id' => 'test-oauth-id',
        'btn.api_key' => 'test-api-key',
        'btn.api_secret' => 'test-api-secret',
        'btn.private_key_path' => $privateKeyPath,
        'btn.public_key_path' => $publicKeyPath,
        'btn.origin' => 'https://ssb.test',
        'btn.channel_id' => '00001',
        'btn.partner_service_id' => '93333',
    ]);

    try {
        $beforeConfirmation = app(BtnPaymentReadiness::class)->evaluate(DeploymentMode::DedicatedTenant);
        expect($beforeConfirmation->credentialOwnershipConfirmed)->toBeFalse();

        $confirmation = app(BtnCredentialOwnershipConfirmationService::class)->confirm($actor);
        $afterConfirmation = app(BtnPaymentReadiness::class)->evaluate(DeploymentMode::DedicatedTenant);

        expect($confirmation->deployment_mode)->toBe(DeploymentMode::DedicatedTenant)
            ->and($confirmation->confirmed_by_platform_user_id)->toBe($actor->getKey())
            ->and($afterConfirmation->credentialOwnershipConfirmed)->toBeTrue()
            ->and($afterConfirmation->ready)->toBeFalse()
            ->and($afterConfirmation->providerEnabled)->toBeFalse()
            ->and(BtnCredentialOwnershipConfirmation::query()->count())->toBe(1);

        setDeploymentMode(DeploymentMode::SaaSMultiTenant);
        expect(app(BtnPaymentReadiness::class)->evaluate(DeploymentMode::SaaSMultiTenant)->credentialOwnershipConfirmed)->toBeFalse();

        setDeploymentMode(DeploymentMode::DedicatedTenant);
        config(['btn.api_secret' => 'rotated-test-api-secret']);
        expect(app(BtnPaymentReadiness::class)->evaluate(DeploymentMode::DedicatedTenant)->credentialOwnershipConfirmed)->toBeFalse()
            ->and(strlen(app(BtnCredentialFingerprint::class)->current()))->toBe(64);
    } finally {
        @unlink($privateKeyPath);
        @unlink($publicKeyPath);
    }
});

it('allows dedicated mode with multiple tenants and derived Binna Banua merchant identity', function (): void {
    $owner = platformUser();
    Tenant::factory()->count(2)->create(['phone' => null]);
    PlatformSetting::query()->findOrFail(1)->forceFill([
        'dedicated_tenant_id' => null,
    ])->save();
    $switcher = app(DeploymentModeSwitcher::class);
    $preflight = $switcher->preflight(DeploymentMode::DedicatedTenant);
    $saved = $switcher->switch($owner, DeploymentMode::DedicatedTenant, $preflight->currentVersion);

    expect($preflight->allowed)->toBeTrue()
        ->and($preflight->blockers)->toBeEmpty()
        ->and($saved->mode())->toBe(DeploymentMode::DedicatedTenant)
        ->and($saved->dedicated_tenant_id)->toBeNull()
        ->and(Tenant::query()->count())->toBe(2)
        ->and(app(BtnPaymentReadiness::class)->evaluate(DeploymentMode::DedicatedTenant)->merchantIdentityDerivedFromMode)->toBeTrue()
        ->and(app(BtnPaymentReadiness::class)->evaluate(DeploymentMode::DedicatedTenant)->dedicatedRoutePolicyValid)->toBeTrue()
        ->and(app(BtnPaymentReadiness::class)->evaluate(DeploymentMode::DedicatedTenant)->providerEnabled)->toBeFalse()
        ->and(collect(app(BtnPaymentReadiness::class)->evaluate(DeploymentMode::DedicatedTenant)->blockers)->join(' '))
        ->toContain('Provider BTN nonaktif')
        ->and(DeploymentModeChange::query()->firstOrFail()->credential_owner_key)->toBe('BINNA_BANUA');
});

it('allows Tenant creation while dedicated mode is active', function (): void {
    setDeploymentMode(DeploymentMode::DedicatedTenant);

    $tenants = Tenant::factory()->count(3)->create(['phone' => null]);

    expect($tenants)->toHaveCount(3)
        ->and(Tenant::query()->count())->toBe(3);
});

it('does not treat an unpaid invoice without a route snapshot as an unsafe financial operation', function (): void {
    $owner = platformUser();
    [$student, $bill] = studentInvoice(Tenant::factory()->create(['phone' => null]));

    $preflight = app(DeploymentModeSwitcher::class)->preflight(DeploymentMode::SaaSMultiTenant);

    expect($preflight->allowed)->toBeTrue()
        ->and($preflight->blockers)->toBeEmpty()
        ->and($bill->tenant_id)->toBe($student->tenant_id);
});

it('allows mode switching with historical finance attempts that have no snapshot', function (): void {
    $owner = platformUser();
    $tenant = Tenant::factory()->create(['phone' => null]);
    [$student, $bill] = studentInvoice($tenant);
    FinancePaymentAttempt::factory()->create([
        'tenant_id' => $tenant->getKey(),
        'finance_bill_id' => $bill->getKey(),
    ]);

    $preflight = app(DeploymentModeSwitcher::class)->preflight(DeploymentMode::SaaSMultiTenant);

    expect($preflight->allowed)->toBeTrue()
        ->and($preflight->blockers)->toBeEmpty();
});

it('allows production mode switching when BTN evidence tables are present without legacy history tables', function (): void {
    $owner = platformUser();
    $tenant = Tenant::factory()->create(['phone' => null]);
    [, $bill] = studentInvoice($tenant);
    FinancePaymentAttempt::factory()->create([
        'tenant_id' => $tenant->getKey(),
        'finance_bill_id' => $bill->getKey(),
        'provider' => 'btn_snap',
        'status' => 'paid',
    ]);
    $this->app->detectEnvironment(fn (): string => 'production');

    $preflight = app(DeploymentModeSwitcher::class)->preflight(DeploymentMode::SaaSMultiTenant);

    expect($preflight->allowed)->toBeTrue()
        ->and($preflight->blockers)->toBeEmpty();
});

it('blocks production mode switching when a required BTN evidence table is missing', function (): void {
    platformUser();
    $this->app->detectEnvironment(fn (): string => 'production');
    Schema::drop('btn_va_lifecycle_operations');

    $preflight = app(DeploymentModeSwitcher::class)->preflight(DeploymentMode::SaaSMultiTenant);

    expect($preflight->allowed)->toBeFalse()
        ->and(collect($preflight->blockers)->join(' '))
        ->toContain('btn_va_lifecycle_operations')
        ->toContain('jalankan migrasi sebelum mengubah mode');
});

it('does not rewrite completed payment history when switching deployment modes', function (): void {
    $owner = platformUser();
    $tenant = Tenant::factory()->create(['phone' => null]);
    [$student, $bill] = studentInvoice($tenant);
    $attempt = FinancePaymentAttempt::factory()->create([
        'tenant_id' => $tenant->getKey(),
        'finance_bill_id' => $bill->getKey(),
        'provider' => 'btn_snap',
        'status' => 'paid',
    ]);
    $payment = FinancePayment::factory()->create([
        'tenant_id' => $tenant->getKey(),
        'finance_bill_id' => $bill->getKey(),
        'payment_attempt_id' => $attempt->getKey(),
    ]);

    app(DeploymentModeSwitcher::class)->switch($owner, DeploymentMode::SaaSMultiTenant, 0);
    app(DeploymentModeSwitcher::class)->switch($owner, DeploymentMode::DedicatedTenant, 1);

    expect($attempt->fresh()->deployment_mode)->toBeNull()
        ->and($payment->fresh()->deployment_mode)->toBeNull()
        ->and(DeploymentModeChange::query()->count())->toBe(2);
});

it('snapshots deployment and merchant configuration when a BTN payment attempt is created', function (): void {
    setDeploymentMode(DeploymentMode::DedicatedTenant);
    $tenant = Tenant::factory()->create(['phone' => null]);
    [, $bill] = studentInvoice($tenant);
    PaymentMethod::query()->updateOrCreate([
        'tenant_id' => $tenant->getKey(),
        'code' => 'va',
    ], [
        'name' => 'Virtual Account',
        'is_active' => true,
    ]);

    $attempt = app(PrepareBtnStudentBillPaymentAttempt::class)->prepare($bill, 'snapshot-' . str()->uuid());

    expect($attempt->deployment_mode)->toBe(DeploymentMode::DedicatedTenant->value)
        ->and($attempt->deployment_mode_version)->toBe(PlatformSetting::query()->findOrFail(1)->version)
        ->and($attempt->merchant_owner_type)->toBe(BtnCredentialOwnerType::DedicatedMerchant->value)
        ->and($attempt->merchant_owner_key)->toBe('BINNA_BANUA')
        ->and($attempt->recipient_route)->toBeNull();
});

it('blocks switching while a BTN payment callback is unresolved', function (): void {
    BtnPaymentEvent::query()->create([
        'merchant_owner_type' => BtnCredentialOwnerType::Platform->value,
        'merchant_owner_key' => 'JUBELSE',
        'partner_service_id' => '93333',
        'customer_no' => '12345678901234',
        'virtual_account_no' => '93333123456789012',
        'payment_request_id' => 'request-1',
        'event_key' => 'event-' . str()->uuid(),
        'notification_fingerprint' => hash('sha256', str()->uuid()),
        'correlation_id' => str()->uuid()->toString(),
        'processing_status' => 'reconciliation_required',
    ]);

    $preflight = app(DeploymentModeSwitcher::class)->preflight(DeploymentMode::SaaSMultiTenant);

    expect($preflight->allowed)->toBeFalse()
        ->and(collect($preflight->blockers)->join(' '))->toContain('callback pembayaran BTN');
});

it('blocks switching while a non-expired BTN payment attempt remains pending', function (): void {
    $tenant = Tenant::factory()->create(['phone' => null]);
    [, $bill] = studentInvoice($tenant);
    FinancePaymentAttempt::factory()->create([
        'tenant_id' => $tenant->getKey(),
        'finance_bill_id' => $bill->getKey(),
        'provider' => 'btn_snap',
        'status' => 'pending',
        'expires_at' => now()->addHour(),
    ]);

    $preflight = app(DeploymentModeSwitcher::class)->preflight(DeploymentMode::SaaSMultiTenant);

    expect($preflight->allowed)->toBeFalse()
        ->and(collect($preflight->blockers)->join(' '))->toContain('payment attempt BTN');
});

it('copies the attempt snapshot to its posted payment', function (): void {
    $tenant = Tenant::factory()->create(['phone' => null]);
    [, $bill] = studentInvoice($tenant);
    $attempt = FinancePaymentAttempt::factory()->create([
        'tenant_id' => $tenant->getKey(),
        'finance_bill_id' => $bill->getKey(),
        'deployment_mode' => DeploymentMode::DedicatedTenant->value,
        'deployment_mode_version' => 4,
        'merchant_owner_type' => BtnCredentialOwnerType::DedicatedMerchant->value,
        'merchant_owner_key' => 'BINNA_BANUA',
        'recipient_route' => PaymentRecipientRoute::BankDefault->value,
        'destination_version' => null,
    ]);

    $payment = DB::transaction(fn (): FinancePayment => app(FinancePaymentPostingService::class)->post(
        $bill,
        $attempt,
        (string) $bill->amount_due,
        '0.00',
        now(),
        null,
    ));

    expect($payment->deployment_mode)->toBe(DeploymentMode::DedicatedTenant->value)
        ->and($payment->deployment_mode_version)->toBe(4)
        ->and($payment->merchant_owner_key)->toBe('BINNA_BANUA')
        ->and($payment->recipient_route)->toBe(PaymentRecipientRoute::BankDefault->value);
});

it('marks the academy name as required and enables logo previews', function (): void {
    $tenant = Tenant::factory()->create(['phone' => null]);
    $this->actingAs(tenantAdmin($tenant));
    Filament::setCurrentPanel(Filament::getPanel('ssb'));
    Filament::setTenant($tenant);

    Livewire::test(TenantProfile::class)
        ->assertFormFieldExists('name', fn ($field): bool => $field->isRequired())
        ->assertFormFieldExists('logo_path', fn ($field): bool => $field instanceof FileUpload
            && ! $field->isPreviewable()
            && $field->shouldFetchFileInformation());
});

it('rejects saving the academy profile without an academy name', function (): void {
    $tenant = Tenant::factory()->create(['name' => 'Nama Sebelumnya', 'phone' => null]);
    $this->actingAs(tenantAdmin($tenant));
    Filament::setCurrentPanel(Filament::getPanel('ssb'));
    Filament::setTenant($tenant);

    Livewire::test(TenantProfile::class)
        ->fillForm(['name' => ''])
        ->callAction(TestAction::make('saveAcademyProfile')->schemaComponent(true, 'form'))
        ->assertHasFormErrors(['name' => 'required']);

    expect($tenant->fresh()->name)->toBe('Nama Sebelumnya');
});

it('activates BTN provider only after current mode and credential ownership are ready, and audits it', function (): void {
    $actor = platformUser();
    setDeploymentMode(DeploymentMode::DedicatedTenant);
    [$privateKeyPath, $publicKeyPath] = temporaryBtnRsaKeyPair();
    config([
        'btn.base_url' => 'https://devapi.btn.co.id',
        'btn.institution_code' => '9333',
        'btn.oauth_id' => 'test-oauth-id',
        'btn.api_key' => 'test-api-key',
        'btn.api_secret' => 'test-api-secret',
        'btn.private_key_path' => $privateKeyPath,
        'btn.public_key_path' => $publicKeyPath,
        'btn.origin' => 'https://ssb.test',
        'btn.channel_id' => '00001',
        'btn.partner_service_id' => '93333',
    ]);

    try {
        Http::fake();
        expect(fn () => app(BtnProviderControlService::class)->setEnabled($actor, true))
            ->toThrow(BtnProviderActivationBlocked::class);

        app(BtnCredentialOwnershipConfirmationService::class)->confirm($actor);
        $enabled = app(BtnProviderControlService::class)->setEnabled($actor, true);

        expect($enabled->btn_provider_enabled)->toBeTrue()
            ->and(BtnProviderStateChange::query()->count())->toBe(1)
            ->and(BtnProviderStateChange::query()->first()->actor_platform_user_id)->toBe($actor->getKey())
            ->and(app(BtnPaymentReadiness::class)->evaluate(DeploymentMode::DedicatedTenant)->ready)->toBeTrue();
        Http::assertNothingSent();
    } finally {
        @unlink($privateKeyPath);
        @unlink($publicKeyPath);
    }
});

it('allows enabling BTN while SaaS tenants are missing Giro without making payment readiness pass', function (): void {
    $actor = platformUser();
    setDeploymentMode(DeploymentMode::SaaSMultiTenant);
    Tenant::factory()->count(2)->create(['phone' => null]);
    [$privateKeyPath, $publicKeyPath] = temporaryBtnRsaKeyPair();
    config([
        'btn.base_url' => 'https://devapi.btn.co.id',
        'btn.institution_code' => '9333',
        'btn.oauth_id' => 'test-oauth-id',
        'btn.api_key' => 'test-api-key',
        'btn.api_secret' => 'test-api-secret',
        'btn.private_key_path' => $privateKeyPath,
        'btn.public_key_path' => $publicKeyPath,
        'btn.origin' => 'https://ssb.test',
        'btn.channel_id' => '00001',
        'btn.partner_service_id' => '93333',
    ]);
    $this->actingAs($actor, 'platform');
    Filament::setCurrentPanel(Filament::getPanel('platform'));

    try {
        app(BtnCredentialOwnershipConfirmationService::class)->confirm($actor);

        Livewire::test(DeploymentModeSettings::class)->callAction('enableBtnProvider');

        $readiness = app(BtnPaymentReadiness::class)->evaluate(DeploymentMode::SaaSMultiTenant);

        expect(PlatformSetting::query()->findOrFail(1)->btn_provider_enabled)->toBeTrue()
            ->and(BtnProviderStateChange::query()->count())->toBe(1)
            ->and($readiness->ready)->toBeFalse()
            ->and($readiness->providerEnabled)->toBeTrue()
            ->and($readiness->tenantsMissingGiro)->toBe(2);
        Http::assertNothingSent();
    } finally {
        @unlink($privateKeyPath);
        @unlink($publicKeyPath);
    }
});

it('allows emergency provider disable without readiness and records the actor', function (): void {
    $actor = platformUser();
    PlatformSetting::query()->findOrFail(1)->forceFill([
        'deployment_mode' => DeploymentMode::DedicatedTenant,
        'btn_provider_enabled' => true,
    ])->save();

    $disabled = app(BtnProviderControlService::class)->setEnabled($actor, false);

    expect($disabled->btn_provider_enabled)->toBeFalse()
        ->and(BtnProviderStateChange::query()->first()->new_state)->toBeFalse()
        ->and(BtnProviderStateChange::query()->first()->actor_platform_user_id)->toBe($actor->getKey());
});

it('allows mode configuration while BTN is enabled but blocks unknown queue jobs', function (): void {
    platformUser();
    PlatformSetting::query()->findOrFail(1)->forceFill(['btn_provider_enabled' => true])->save();
    DB::table('jobs')->insert([
        'queue' => 'default',
        'payload' => '{}',
        'attempts' => 0,
        'reserved_at' => null,
        'available_at' => now()->timestamp,
        'created_at' => now()->timestamp,
    ]);

    $preflight = app(DeploymentModeSwitcher::class)->preflight(DeploymentMode::SaaSMultiTenant);

    expect($preflight->allowed)->toBeFalse()
        ->and(collect($preflight->blockers)->join(' '))->toContain('job yang jenis');
});

it('allows only classified mode-independent training completion jobs in the queue', function (): void {
    platformUser();
    DB::table('jobs')->insert([
        'queue' => 'default',
        'payload' => json_encode(['displayName' => AutoCompleteOpenedTrainingSessions::class], JSON_THROW_ON_ERROR),
        'attempts' => 0,
        'reserved_at' => null,
        'available_at' => now()->timestamp,
        'created_at' => now()->timestamp,
    ]);

    $preflight = app(DeploymentModeSwitcher::class)->preflight(DeploymentMode::SaaSMultiTenant);

    expect($preflight->allowed)->toBeTrue()
        ->and($preflight->blockers)->toBeEmpty();
});

it('routes independent Tenant student bills through one external Binna Banua merchant', function (): void {
    $payerTenant = Tenant::factory()->create(['phone' => null]);
    [$student, $bill] = studentInvoice($payerTenant);
    $secondTenant = Tenant::factory()->create(['phone' => null]);
    [$secondStudent, $secondBill] = studentInvoice($secondTenant);
    $foreignStudent = Student::factory()->create(['tenant_id' => $secondTenant->getKey(), 'phone' => null]);
    setDeploymentMode(DeploymentMode::DedicatedTenant);
    config([
    ]);

    $decision = app(BtnPaymentRouteResolver::class)->resolve(PaymentRouteRequest::forStudentBill($bill, $student, (string) $payerTenant->getKey()));

    expect($decision->status)->toBe(PaymentRouteStatus::Allowed)
        ->and($decision->recipientRoute)->toBe(PaymentRecipientRoute::BankDefault)
        ->and($decision->merchantOwnerType)->toBe(BtnCredentialOwnerType::DedicatedMerchant)
        ->and($decision->merchantOwnerTenantId)->toBeNull()
        ->and($decision->merchantOwnerKey)->toBe('BINNA_BANUA')
        ->and($decision->currentAccountNo)->toBe('')
        ->and($decision->additionalInfo())->toBe(['currentAccountNo' => ''])
        ->and(app(DeploymentModePolicy::class)->subscriptionBillingEnabled())->toBeFalse()
        ->and(app(DeploymentModePolicy::class)->tenantReceivingAccountEnabled())->toBeFalse()
        ->and(app(DeploymentModePolicy::class)->studentPaymentRecipientRoute(DeploymentMode::DedicatedTenant))
        ->toBe(PaymentRecipientRoute::BankDefault);

    $secondDecision = app(BtnPaymentRouteResolver::class)->resolve(
        PaymentRouteRequest::forStudentBill($secondBill, $secondStudent, (string) $secondTenant->getKey()),
    );

    expect($secondDecision->status)->toBe(PaymentRouteStatus::Allowed)
        ->and($secondDecision->currentAccountNo)->toBe('');

    $crossTenantDecision = app(BtnPaymentRouteResolver::class)->resolve(
        PaymentRouteRequest::forStudentBill($bill, $foreignStudent, (string) $payerTenant->getKey()),
    );

    expect($crossTenantDecision->status)->toBe(PaymentRouteStatus::Denied)
        ->and($crossTenantDecision->reasonCode)->toBe('cross_tenant_invoice');
});

it('marks Tenant subscription as free and unsupported in dedicated mode', function (): void {
    $tenant = Tenant::factory()->create(['phone' => null]);
    setDeploymentMode(DeploymentMode::DedicatedTenant);

    $decision = app(BtnPaymentRouteResolver::class)->resolve(PaymentRouteRequest::forTenantSubscription($tenant));

    expect($decision->status)->toBe(PaymentRouteStatus::NotSupported)
        ->and($decision->reasonCode)->toBe('subscription_free_in_dedicated_mode');
});

it('denies an LTS student route without a Giro instead of falling back to Jubelse default', function (): void {
    $tenant = Tenant::factory()->create(['phone' => null]);
    [$student, $bill] = studentInvoice($tenant);
    setDeploymentMode(DeploymentMode::SaaSMultiTenant);

    $decision = app(BtnPaymentRouteResolver::class)->resolve(PaymentRouteRequest::forStudentBill($bill, $student, (string) $tenant->getKey()));

    expect($decision->status)->toBe(PaymentRouteStatus::Denied)
        ->and($decision->currentAccountNo)->toBeNull()
        ->and($decision->reasonCode)->toBe('tenant_giro_required');
});

it('routes an LTS student bill only to that billed Tenant saved Giro', function (): void {
    $tenantA = Tenant::factory()->create(['phone' => null]);
    $tenantB = Tenant::factory()->create(['phone' => null]);
    [$studentA, $billA] = studentInvoice($tenantA);
    [$studentB, $billB] = studentInvoice($tenantB);
    setDeploymentMode(DeploymentMode::SaaSMultiTenant);

    $writer = app(TenantBtnGiroDestinationWriter::class);
    $writer->save($tenantA, 'GIR0-1234', 'Tenant A', tenantAdmin($tenantA));
    $writer->save($tenantB, 'GIR0-9876', 'Tenant B', tenantAdmin($tenantB));

    $resolver = app(BtnPaymentRouteResolver::class);
    $decisionA = $resolver->resolve(PaymentRouteRequest::forStudentBill($billA, $studentA, (string) $tenantA->getKey()));
    $decisionB = $resolver->resolve(PaymentRouteRequest::forStudentBill($billB, $studentB, (string) $tenantB->getKey()));

    expect($decisionA->status)->toBe(PaymentRouteStatus::Allowed)
        ->and($decisionA->recipientRoute)->toBe(PaymentRecipientRoute::TenantGiro)
        ->and($decisionA->merchantOwnerKey)->toBe('JUBELSE')
        ->and($decisionA->currentAccountNo)->toBe('GIR0-1234')
        ->and($decisionA->recipientDestinationVersion)->toBe(1)
        ->and($decisionB->currentAccountNo)->toBe('GIR0-9876');

    $crossTenant = $resolver->resolve(PaymentRouteRequest::forStudentBill($billA, $studentB, (string) $tenantA->getKey()));
    expect($crossTenant->status)->toBe(PaymentRouteStatus::Denied)
        ->and($crossTenant->reasonCode)->toBe('cross_tenant_invoice');
});

it('routes an LTS subscription payer Tenant to platform default with explicit empty currentAccountNo', function (): void {
    $tenant = Tenant::factory()->create(['phone' => null]);
    $tenant->phone = '+33612345678';
    $tenant->admin_contacts = [['name' => 'Admin', 'number' => '+33699999999']];
    setDeploymentMode(DeploymentMode::SaaSMultiTenant);

    $request = PaymentRouteRequest::forTenantSubscription($tenant);
    $decision = app(BtnPaymentRouteResolver::class)->resolve($request);

    expect($request->payer->phone)->toBe('+33612345678')
        ->and($request->payer->phone)->not->toBe($request->payer->admin_contacts[0]['number'])
        ->and($decision->status)->toBe(PaymentRouteStatus::Allowed)
        ->and($decision->recipientRoute)->toBe(PaymentRecipientRoute::BankDefault)
        ->and($decision->currentAccountNo)->toBe('')
        ->and($decision->additionalInfo())->toBe(['currentAccountNo' => '']);
});

it('shows the Tenant Giro controls only in SaaS mode with the BTN provider on', function (): void {
    $tenant = Tenant::factory()->create(['phone' => null]);
    $actor = tenantAdmin($tenant);
    $this->actingAs($actor);

    setDeploymentMode(DeploymentMode::SaaSMultiTenant);
    PlatformSetting::query()->findOrFail(1)->forceFill(['btn_provider_enabled' => true])->save();
    $this->get('/app/profile')->assertOk()->assertSee('BTN Giro Tujuan');

    setDeploymentMode(DeploymentMode::DedicatedTenant);
    $this->get('/app/profile')->assertOk()->assertDontSee('BTN Giro Tujuan');
});

it('offers BTN as the only Tenant receiving account bank option', function (): void {
    $tenant = Tenant::factory()->create(['phone' => null]);
    $this->actingAs(tenantAdmin($tenant));
    setDeploymentMode(DeploymentMode::SaaSMultiTenant);
    PlatformSetting::query()->findOrFail(1)->forceFill(['btn_provider_enabled' => true])->save();

    $this->get('/app/profile')
        ->assertOk()
        ->assertSee('value="BTN"', false);

    $profilePage = (string) file_get_contents(app_path('Filament/App/Pages/TenantProfile.php'));
    expect($profilePage)
        ->toContain("Select::make('giro_bank_identifier')")
        ->toContain("->options(['BTN' => 'BTN'])");
});

it('shows the saved Tenant Giro account number in the receiving account tab', function (): void {
    $tenant = Tenant::factory()->create(['phone' => null]);
    $actor = tenantAdmin($tenant);
    $this->actingAs($actor);
    setDeploymentMode(DeploymentMode::SaaSMultiTenant);
    PlatformSetting::query()->findOrFail(1)->forceFill(['btn_provider_enabled' => true])->save();

    app(TenantBtnGiroDestinationWriter::class)->save($tenant, '00123456789012', 'Tenant Test', $actor);

    Filament::setCurrentPanel(Filament::getPanel('ssb'));
    Filament::setTenant($tenant);

    Livewire::test(TenantProfile::class)
        ->assertFormSet([
            'giro_bank_identifier' => 'BTN',
            'giro_account_number' => '00123456789012',
            'giro_account_name' => 'Tenant Test',
        ]);
});

it('saves a Tenant Giro from the receiving account tab action', function (): void {
    $tenant = Tenant::factory()->create(['phone' => null]);
    $actor = tenantAdmin($tenant);
    $this->actingAs($actor);
    setDeploymentMode(DeploymentMode::SaaSMultiTenant);
    PlatformSetting::query()->findOrFail(1)->forceFill(['btn_provider_enabled' => true])->save();
    Filament::setCurrentPanel(Filament::getPanel('ssb'));
    Filament::setTenant($tenant);

    Livewire::test(TenantProfile::class)
        ->fillForm([
            'giro_bank_identifier' => 'BTN',
            'giro_account_number' => '00123456789012',
            'giro_account_name' => 'Tenant Test',
        ])
        ->callAction(TestAction::make('saveReceivingAccount')->schemaComponent(true, 'form'))
        ->assertNotified();

    expect($tenant->fresh()->btnGiroDestination?->account_number_encrypted)->toBe('00123456789012');

    Livewire::test(TenantProfile::class)
        ->callAction(TestAction::make('saveReceivingAccount')->schemaComponent(true, 'form'))
        ->assertNotified();

    expect($tenant->fresh()->btnGiroDestination?->version)->toBe(1);
});

it('saves profile fields from the academy profile tab action', function (): void {
    $tenant = Tenant::factory()->create(['phone' => null]);
    $this->actingAs(tenantAdmin($tenant));
    Filament::setCurrentPanel(Filament::getPanel('ssb'));
    Filament::setTenant($tenant);

    Livewire::test(TenantProfile::class)
        ->fillForm([
            'name' => 'Akademi Tersimpan',
            'email' => 'profil@example.test',
            'phone' => '081234567890',
            'admin_contacts' => [
                ['name' => 'Admin', 'number' => '081234567891'],
            ],
            'academy_code' => 'AKD-01',
            'main_address' => 'Jl. Merdeka 1',
        ])
        ->callAction(TestAction::make('saveAcademyProfile')->schemaComponent(true, 'form'))
        ->assertNotified();

    expect($tenant->fresh()->name)->toBe('Akademi Tersimpan')
        ->and($tenant->fresh()->email)->toBe('profil@example.test')
        ->and($tenant->fresh()->phone)->toBe('+6281234567890')
        ->and($tenant->fresh()->admin_contacts[0]['number'])->toBe('081234567891')
        ->and($tenant->fresh()->academy_code)->toBe('AKD-01')
        ->and($tenant->fresh()->main_address)->toBe('Jl. Merdeka 1');
});

it('rejects non digit characters in active academy contact numbers', function (): void {
    $tenant = Tenant::factory()->create(['phone' => null]);
    $this->actingAs(tenantAdmin($tenant));
    Filament::setCurrentPanel(Filament::getPanel('ssb'));
    Filament::setTenant($tenant);

    Livewire::test(TenantProfile::class)
        ->fillForm([
            'admin_contacts' => [
                ['name' => 'Admin', 'number' => '0812ABC345'],
            ],
        ])
        ->assertSeeHtml('inputmode="numeric"')
        ->assertSeeHtml("replace(/[^0-9]/g, '')")
        ->callAction(TestAction::make('saveAcademyProfile')->schemaComponent(true, 'form'))
        ->assertHasErrors(['data.admin_contacts.0.number' => 'regex']);

    expect($tenant->fresh()->admin_contacts)->toBeNull();
});

it('rejects non digit characters in the official academy phone', function (): void {
    $tenant = Tenant::factory()->create(['phone' => null]);
    $this->actingAs(tenantAdmin($tenant));
    Filament::setCurrentPanel(Filament::getPanel('ssb'));
    Filament::setTenant($tenant);

    Livewire::test(TenantProfile::class)
        ->fillForm(['phone' => '0812ABC345'])
        ->assertSeeHtml('inputmode="numeric"')
        ->assertSeeHtml("replace(/[^0-9]/g, '')")
        ->callAction(TestAction::make('saveAcademyProfile')->schemaComponent(true, 'form'))
        ->assertHasErrors(['data.phone' => 'regex']);

    expect($tenant->fresh()->phone)->toBeNull();
});

it('preserves an existing official academy phone when displayed without its plus sign', function (): void {
    $tenant = Tenant::factory()->create(['phone' => '+6281234567890']);
    $this->actingAs(tenantAdmin($tenant));
    Filament::setCurrentPanel(Filament::getPanel('ssb'));
    Filament::setTenant($tenant);

    Livewire::test(TenantProfile::class)
        ->fillForm(['phone' => '6281234567890'])
        ->callAction(TestAction::make('saveAcademyProfile')->schemaComponent(true, 'form'))
        ->assertNotified();

    expect($tenant->fresh()->phone)->toBe('+6281234567890');
});

it('saves attendance settings and location from the attendance tab action', function (): void {
    $tenant = Tenant::factory()->create(['phone' => null]);
    $this->actingAs(tenantAdmin($tenant));
    Filament::setCurrentPanel(Filament::getPanel('ssb'));
    Filament::setTenant($tenant);

    Livewire::test(TenantProfile::class)
        ->fillForm([
            'attendance_location_count' => 1,
            'location_name' => 'Lapangan Utama',
            'location_address' => 'Jl. Lapangan 1',
            'maps_latitude' => '-6.2000000',
            'maps_longitude' => '106.8000000',
            'work_start_time' => '08:00',
            'late_tolerance_minutes' => 15,
            'student_late_tolerance_minutes' => 10,
            'attendance_radius_meters' => 150,
            'attendance_require_selfie' => false,
        ])
        ->callAction(TestAction::make('saveAttendanceSettings')->schemaComponent(true, 'form'))
        ->assertNotified();

    expect($tenant->locations()->where('slot', 1)->value('name'))->toBe('Lapangan Utama')
        ->and($tenant->attendanceSettings()->value('work_start_time'))->toStartWith('08:00')
        ->and($tenant->attendanceSettings()->value('late_tolerance_minutes'))->toBe(15)
        ->and($tenant->attendanceSettings()->value('student_late_tolerance_minutes'))->toBe(10)
        ->and($tenant->attendanceSettings()->value('radius_meters'))->toBe(150);
});

it('saves timezone from the general settings tab action', function (): void {
    $tenant = Tenant::factory()->create(['phone' => null]);
    $this->actingAs(tenantAdmin($tenant));
    Filament::setCurrentPanel(Filament::getPanel('ssb'));
    Filament::setTenant($tenant);

    Livewire::test(TenantProfile::class)
        ->fillForm(['timezone' => 'Asia/Makassar'])
        ->callAction(TestAction::make('saveGeneralSettings')->schemaComponent(true, 'form'))
        ->assertNotified();

    expect($tenant->settings()->value('timezone'))->toBe('Asia/Makassar');
});

it('persists the Giro from TenantProfile without replacing official phone or admin contacts', function (): void {
    Http::preventStrayRequests();
    $tenant = Tenant::factory()->create(['phone' => null]);
    DB::table('tenants')->where('id', $tenant->getKey())->update([
        'admin_contacts' => json_encode([['name' => 'Finance', 'number' => '080000000001']]),
    ]);
    $tenant->refresh();
    $actor = tenantAdmin($tenant);
    $this->actingAs($actor);
    setDeploymentMode(DeploymentMode::SaaSMultiTenant);
    $page = app(TenantProfile::class);
    $page->tenant = $tenant;

    $handleRecordUpdate = new ReflectionMethod(TenantProfile::class, 'handleRecordUpdate');
    $handleRecordUpdate->invoke($page, $tenant, [
        'giro_account_number' => '00123456789012',
        'giro_account_name' => 'Tenant Test',
        'attendance_location_count' => 1,
        'location_name' => 'Lokasi Uji',
        'location_address' => 'Alamat Uji',
        'maps_latitude' => '-6.2000000',
        'maps_longitude' => '106.8000000',
        'timezone' => 'Asia/Jakarta',
        'work_start_time' => '07:00',
        'late_tolerance_minutes' => 30,
        'attendance_radius_meters' => 100,
        'attendance_require_selfie' => true,
    ]);

    expect($tenant->fresh()->phone)->toBeNull()
        ->and($tenant->fresh()->admin_contacts)->toBe([['name' => 'Finance', 'number' => '080000000001']])
        ->and($tenant->fresh()->btnGiroDestination?->account_number_encrypted)->toBe('00123456789012');
});

it('stores Tenant Giro immediately encrypted and versioned without a bank request or verification state', function (): void {
    Http::preventStrayRequests();
    $tenant = Tenant::factory()->create(['phone' => null]);
    $actor = tenantAdmin($tenant);
    setDeploymentMode(DeploymentMode::SaaSMultiTenant);

    $destination = app(TenantBtnGiroDestinationWriter::class)->save($tenant, '00123456789012', 'Binna Banua', $actor);
    $raw = DB::table('tenant_btn_giro_destinations')->where('tenant_id', $tenant->getKey())->first();

    expect($destination?->account_number_encrypted)->toBe('00123456789012')
        ->and($destination?->maskedAccountNumber())->toBe('••••9012')
        ->and($destination?->version)->toBe(1)
        ->and($destination?->versions()->count())->toBe(1)
        ->and($raw?->account_number_encrypted)->not->toBe('00123456789012')
        ->and((array) $raw)->not->toHaveKey('verification_status');

    app(TenantBtnGiroDestinationWriter::class)->save($tenant, null, null, $actor);
    expect($tenant->fresh()->btnGiroDestination->version)->toBe(1);

    app(TenantBtnGiroDestinationWriter::class)->save($tenant, '00123456789013', 'Binna Banua', $actor);
    $destination = $tenant->fresh()->btnGiroDestination;
    $versions = $destination->versions;
    expect($destination->version)->toBe(2)
        ->and($versions->first()->account_number_encrypted)->toBe('00123456789012')
        ->and($versions->last()->account_number_encrypted)->toBe('00123456789013');
});

it('saves Giro through the authorized Tenant profile and keeps Tenant phone separate', function (): void {
    Http::preventStrayRequests();
    $tenant = Tenant::factory()->create(['phone' => null, 'admin_contacts' => []]);
    $actor = tenantAdmin($tenant);
    setDeploymentMode(DeploymentMode::SaaSMultiTenant);
    $this->actingAs($actor);

    $page = app(TenantProfile::class);
    $page->tenant = $tenant;
    $data = [
        'giro_account_number' => '00123456789012',
        'giro_account_name' => 'Tenant Test',
        'attendance_location_count' => 1,
        'location_name' => 'Lokasi Uji',
        'location_address' => 'Alamat Uji',
        'maps_latitude' => '-6.2000000',
        'maps_longitude' => '106.8000000',
        'timezone' => 'Asia/Jakarta',
        'work_start_time' => '07:00',
        'late_tolerance_minutes' => 30,
        'attendance_radius_meters' => 100,
        'attendance_require_selfie' => true,
    ];
    $handleRecordUpdate = new ReflectionMethod(TenantProfile::class, 'handleRecordUpdate');
    $handleRecordUpdate->invoke($page, $tenant, $data);

    expect($tenant->fresh()->phone)->toBeNull()
        ->and($tenant->fresh()->admin_contacts)->toBe([])
        ->and($tenant->fresh()->btnGiroDestination?->account_number_encrypted)->toBe('00123456789012');
});

it('prevents one Tenant admin from saving another Tenant Giro', function (): void {
    $tenantA = Tenant::factory()->create(['phone' => null]);
    $tenantB = Tenant::factory()->create(['phone' => null]);
    $tenantBAdmin = tenantAdmin($tenantB);
    setDeploymentMode(DeploymentMode::SaaSMultiTenant);

    expect(fn () => app(TenantBtnGiroDestinationWriter::class)->save($tenantA, '001234', 'Tenant B', $tenantBAdmin))
        ->toThrow(HttpException::class);
});

it('rejects saving Giro outside SaaS mode and rejects invalid lengths', function (): void {
    $tenant = Tenant::factory()->create(['phone' => null]);
    $actor = tenantAdmin($tenant);
    setDeploymentMode(DeploymentMode::DedicatedTenant);

    expect(fn () => app(TenantBtnGiroDestinationWriter::class)->save($tenant, '1234', 'Owner', $actor))
        ->toThrow(ValidationException::class);

    setDeploymentMode(DeploymentMode::SaaSMultiTenant);
    expect(fn () => app(TenantBtnGiroDestinationWriter::class)->save($tenant, str_repeat('1', 17), 'Owner', $actor))
        ->toThrow(ValidationException::class);
});
