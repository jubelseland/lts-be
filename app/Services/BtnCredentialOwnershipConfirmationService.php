<?php

namespace App\Services;

use App\Enums\DeploymentMode;
use App\Exceptions\BtnSnapException;
use App\Models\BtnCredentialOwnershipConfirmation;
use App\Models\PlatformUser;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

final class BtnCredentialOwnershipConfirmationService
{
    public function __construct(
        private readonly BtnCredentialFingerprint $fingerprint,
        private readonly DeploymentModePolicy $deploymentModePolicy,
    ) {}

    public function confirm(PlatformUser $actor): BtnCredentialOwnershipConfirmation
    {
        abort_unless($actor->canManageDeployment(), 403);

        $mode = $this->deploymentModePolicy->currentMode();
        if (! $mode instanceof DeploymentMode) {
            throw new BtnSnapException('Deployment mode must be selected before merchant confirmation.');
        }

        if (! Schema::hasTable('btn_credential_ownership_confirmations')) {
            throw new BtnSnapException('Audit konfirmasi merchant BTN belum tersedia. Jalankan migrasi aplikasi yang baru.');
        }

        $readiness = app(BtnPaymentReadiness::class)->evaluate($mode);
        if (! $readiness->credentialsAvailable || ! $readiness->signingKeysAvailable) {
            throw new BtnSnapException('BTN credential configuration and signing keys must be available before confirmation.');
        }
        $fingerprint = $this->fingerprint->current();

        return DB::transaction(fn (): BtnCredentialOwnershipConfirmation => BtnCredentialOwnershipConfirmation::query()->firstOrCreate(
            [
                'deployment_mode' => $mode->value,
                'credential_fingerprint' => $fingerprint,
            ],
            [
                'confirmed_by_platform_user_id' => $actor->getKey(),
                'confirmed_at' => now(),
            ],
        ));
    }

    public function isConfirmed(DeploymentMode $mode, ?string $fingerprint = null): bool
    {
        $fingerprint ??= $this->fingerprint->current();

        return BtnCredentialOwnershipConfirmation::query()
            ->where('deployment_mode', $mode->value)
            ->where('credential_fingerprint', $fingerprint)
            ->exists();
    }
}
