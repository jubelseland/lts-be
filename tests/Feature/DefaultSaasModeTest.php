<?php

use App\Enums\DeploymentMode;
use App\Models\PlatformSetting;
use App\Services\DeploymentModePolicy;

function runDefaultSaasModeMigration(): void
{
    (require database_path('migrations/2026_12_11_130000_default_deployment_mode_to_saas.php'))->up();
}

it('starts an installation without a chosen mode in SaaS mode', function (): void {
    runDefaultSaasModeMigration();

    expect(app(DeploymentModePolicy::class)->currentMode())->toBe(DeploymentMode::SaaSMultiTenant)
        ->and(PlatformSetting::query()->findOrFail(1)->version)->toBe(1);
});

it('leaves a mode that was chosen on purpose', function (): void {
    PlatformSetting::query()->whereKey(1)->update(['deployment_mode' => DeploymentMode::DedicatedTenant->value, 'version' => 4]);

    runDefaultSaasModeMigration();

    expect(app(DeploymentModePolicy::class)->currentMode())->toBe(DeploymentMode::DedicatedTenant)
        ->and(PlatformSetting::query()->findOrFail(1)->version)->toBe(4);
});
