<?php

namespace App\Services;

use App\DTOs\BtnCredentialMetadata;
use App\DTOs\ModeSwitchPreflightResult;
use App\Enums\DeploymentMode;
use App\Exceptions\ModeSwitchBlocked;
use App\Exceptions\ModeSwitchConflict;
use App\Models\BtnProviderStateChange;
use App\Models\DeploymentModeChange;
use App\Models\PlatformSetting;
use App\Models\PlatformUser;
use Illuminate\Support\Facades\DB;

final class DeploymentModeSwitcher
{
    public function __construct(private readonly ModeSwitchPreflight $preflight) {}

    public function preflight(DeploymentMode $target): ModeSwitchPreflightResult
    {
        return $this->preflight->evaluate($target);
    }

    public function switch(PlatformUser $actor, DeploymentMode $target, int $expectedVersion): PlatformSetting
    {
        abort_unless($actor->canManageDeployment(), 403);

        return DB::transaction(function () use ($actor, $target, $expectedVersion): PlatformSetting {
            $setting = PlatformSetting::query()->whereKey(1)->lockForUpdate()->firstOrFail();

            if ($setting->version !== $expectedVersion) {
                if ($setting->mode() === $target) {
                    return $setting;
                }

                throw new ModeSwitchConflict;
            }

            if ($setting->mode() === $target) {
                return $setting;
            }

            $result = $this->preflight->evaluate($target);

            if (! $result->allowed) {
                throw new ModeSwitchBlocked($result->blockers);
            }

            $metadata = BtnCredentialMetadata::forMode($target);
            $nextVersion = $setting->version + 1;
            $previousMode = $setting->mode();
            $providerWasEnabled = (bool) $setting->btn_provider_enabled;
            if ($providerWasEnabled) {
                $setting->forceFill(['btn_provider_enabled' => false])->save();
                BtnProviderStateChange::query()->create([
                    'actor_platform_user_id' => $actor->getKey(),
                    'previous_state' => true,
                    'new_state' => false,
                    'deployment_mode' => $target,
                    'readiness_snapshot' => ['reason' => 'deployment_mode_changed'],
                    'created_at' => now(),
                ]);
            }
            $setting->forceFill([
                'deployment_mode' => $target,
                'dedicated_tenant_id' => null,
                'version' => $nextVersion,
            ])->save();

            DeploymentModeChange::query()->create([
                'platform_setting_id' => 1,
                'actor_platform_user_id' => $actor->getKey(),
                'previous_mode' => $previousMode,
                'new_mode' => $target,
                'credential_owner_type' => $metadata->ownerType->value,
                'credential_owner_tenant_id' => $metadata->tenantId,
                'credential_owner_key' => $metadata->ownerKey,
                'resulting_version' => $nextVersion,
                'preflight_snapshot' => [
                    'allowed' => true,
                    'blockers' => [],
                    'provider_enabled' => $providerWasEnabled,
                    'credential_owner_type' => $metadata->ownerType->value,
                    'credential_owner_tenant_id' => $metadata->tenantId,
                    'credential_owner_key' => $metadata->ownerKey,
                ],
            ]);

            return $setting->refresh();
        });
    }
}
