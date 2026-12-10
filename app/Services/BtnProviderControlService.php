<?php

namespace App\Services;

use App\Exceptions\BtnProviderActivationBlocked;
use App\Models\BtnProviderStateChange;
use App\Models\PlatformSetting;
use App\Models\PlatformUser;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

final class BtnProviderControlService
{
    public function __construct(private readonly BtnPaymentReadiness $readiness) {}

    public function setEnabled(PlatformUser $actor, bool $enabled): PlatformSetting
    {
        abort_unless($actor->canManageDeployment(), 403);

        if (! Schema::hasColumn('platform_settings', 'btn_provider_enabled') || ! Schema::hasTable('btn_provider_state_changes')) {
            throw new BtnProviderActivationBlocked(['Migrasi kontrol Provider BTN belum diterapkan.']);
        }

        return DB::transaction(function () use ($actor, $enabled): PlatformSetting {
            $setting = PlatformSetting::query()->whereKey(1)->lockForUpdate()->firstOrFail();

            if ((bool) $setting->btn_provider_enabled === $enabled) {
                return $setting;
            }

            $mode = $setting->mode();
            $readiness = $this->readiness->evaluate($mode, ignoreProviderState: true, ignoreTenantGiro: true);

            if ($enabled && ! $readiness->ready) {
                throw new BtnProviderActivationBlocked($readiness->blockers);
            }

            $setting->forceFill(['btn_provider_enabled' => $enabled])->save();
            BtnProviderStateChange::query()->create([
                'actor_platform_user_id' => $actor->getKey(),
                'previous_state' => ! $enabled,
                'new_state' => $enabled,
                'deployment_mode' => $mode,
                'readiness_snapshot' => [
                    'ready_without_provider_state' => $readiness->ready,
                    'credentials_available' => $readiness->credentialsAvailable,
                    'signing_keys_available' => $readiness->signingKeysAvailable,
                    'development_host' => $readiness->developmentHost,
                    'partner_prefix_eligible' => $readiness->partnerPrefixEligible,
                    'credential_ownership_confirmed' => $readiness->credentialOwnershipConfirmed,
                    'tenant_giro_requirement_ignored' => true,
                    'tenants_missing_giro' => $readiness->tenantsMissingGiro,
                    'blockers' => $readiness->blockers,
                ],
                'created_at' => now(),
            ]);

            return $setting->refresh();
        });
    }
}
