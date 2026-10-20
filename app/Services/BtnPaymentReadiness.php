<?php

namespace App\Services;

use App\DTOs\BtnCredentialMetadata;
use App\DTOs\BtnPaymentReadinessResult;
use App\Enums\DeploymentMode;
use App\Enums\PaymentRecipientRoute;
use App\Models\PlatformSetting;
use App\Models\Tenant;
use Illuminate\Support\Facades\Schema;

final class BtnPaymentReadiness
{
    public function __construct(private readonly DeploymentModePolicy $deploymentModePolicy) {}

    public function evaluate(
        ?DeploymentMode $mode,
        bool $ignoreProviderState = false,
        bool $ignoreTenantGiro = false,
    ): BtnPaymentReadinessResult {
        $metadata = $mode === null ? null : BtnCredentialMetadata::forMode($mode);
        $providerStateSchemaAvailable = Schema::hasColumn('platform_settings', 'btn_provider_enabled')
            && Schema::hasTable('btn_provider_state_changes');
        $providerEnabled = $providerStateSchemaAvailable
            && (bool) PlatformSetting::query()->whereKey(1)->value('btn_provider_enabled');
        $keyPaths = app(BtnSigningKeyPath::class);
        $merchantIdentityDerivedFromMode = $metadata !== null && $metadata->tenantId === null;
        $credentialsAvailable = collect([
            'institution_code', 'oauth_id', 'api_key', 'api_secret', 'origin', 'channel_id',
        ])->every(fn (string $key): bool => filled(config("btn.{$key}")));
        $signingKeysAvailable = $keyPaths->isUsablePrivateRsaKey(config('btn.private_key_path'))
            && $keyPaths->isUsablePublicKey(config('btn.public_key_path'))
            && function_exists('openssl_sign')
            && function_exists('openssl_verify');
        $developmentHost = parse_url((string) config('btn.base_url'), PHP_URL_SCHEME) === 'https'
            && strtolower((string) parse_url((string) config('btn.base_url'), PHP_URL_HOST)) === 'devapi.btn.co.id';
        $partnerPrefixEligible = is_string(config('btn.partner_service_id'))
            && preg_match('/^[0-9]{5}$/', config('btn.partner_service_id')) === 1;
        $dedicatedRoutePolicyValid = $mode !== DeploymentMode::DedicatedTenant
            || ($this->deploymentModePolicy->studentPaymentRecipientRoute($mode) === PaymentRecipientRoute::BankDefault
                && $this->deploymentModePolicy->bankDefaultCurrentAccountNo() === '');
        $tenantIsolationAvailable = collect([
            ['finance_bills', 'tenant_id'],
            ['btn_va_lifecycle_accounts', 'tenant_id'],
            ['btn_va_lifecycle_operations', 'tenant_id'],
        ])->every(fn (array $column): bool => Schema::hasTable($column[0]) && Schema::hasColumn($column[0], $column[1]));
        $tenantsMissingGiro = $mode === DeploymentMode::SaaSMultiTenant
            ? Tenant::query()->whereDoesntHave('btnGiroDestination')->count()
            : null;
        $confirmationSchemaAvailable = Schema::hasTable('btn_credential_ownership_confirmations');
        $credentialFingerprint = app(BtnCredentialFingerprint::class)->current();
        $credentialOwnershipConfirmed = $mode !== null
            && $confirmationSchemaAvailable
            && app(BtnCredentialOwnershipConfirmationService::class)->isConfirmed($mode, $credentialFingerprint);

        $blockers = [];

        if ($mode === null) {
            $blockers[] = 'Deployment mode belum dipilih.';
        }

        if (! $providerStateSchemaAvailable) {
            $blockers[] = 'Migrasi kontrol status Provider BTN belum diterapkan.';
        }

        if (! $providerEnabled && ! $ignoreProviderState) {
            $blockers[] = 'Provider BTN nonaktif.';
        }

        if (! $confirmationSchemaAvailable) {
            $blockers[] = 'Skema audit konfirmasi merchant BTN belum diterapkan.';
        } elseif (! $credentialOwnershipConfirmed) {
            $blockers[] = 'Kepemilikan credential BTN belum dikonfirmasi untuk mode dan fingerprint konfigurasi ini.';
        }

        if (! $credentialsAvailable) {
            $blockers[] = 'Konfigurasi credential BTN belum lengkap.';
        }

        if (! $signingKeysAvailable) {
            $blockers[] = 'Signing key RSA 2048 belum dapat dibaca/diparse atau ekstensi OpenSSL tidak tersedia.';
        }

        if (! $developmentHost) {
            $blockers[] = 'Host BTN bukan endpoint DEV yang diizinkan.';
        }

        if (! $partnerPrefixEligible) {
            $blockers[] = 'Partner service prefix belum memenuhi format lima digit.';
        }

        if (! $dedicatedRoutePolicyValid) {
            $blockers[] = 'Kebijakan route Student Dedicated tidak menggunakan Giro default merchant.';
        }

        if (! $tenantIsolationAvailable) {
            $blockers[] = 'Kolom tenant_id untuk isolasi invoice dan operasi VA tidak lengkap.';
        }

        if (! $ignoreTenantGiro && $tenantsMissingGiro !== null && $tenantsMissingGiro > 0) {
            $blockers[] = "{$tenantsMissingGiro} Tenant belum menyimpan Giro untuk rute pembayaran Siswa.";
        }

        return new BtnPaymentReadinessResult(
            $blockers === [],
            $providerEnabled,
            $merchantIdentityDerivedFromMode,
            $credentialOwnershipConfirmed,
            $credentialsAvailable,
            $signingKeysAvailable,
            $developmentHost,
            $partnerPrefixEligible,
            $dedicatedRoutePolicyValid,
            $tenantIsolationAvailable,
            $tenantsMissingGiro,
            $blockers,
        );
    }
}
