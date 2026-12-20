<?php

namespace App\Services;

use App\Enums\DeploymentMode;
use App\Enums\PaymentRecipientRoute;
use App\Models\PlatformSetting;

final class DeploymentModePolicy
{
    public function currentMode(): ?DeploymentMode
    {
        return PlatformSetting::current()?->mode();
    }

    public function subscriptionBillingEnabled(): bool
    {
        return $this->currentMode()?->subscriptionBillingEnabled() ?? false;
    }

    /**
     * An SSB fills in its BTN account only while Platform has the BTN provider switched on; nothing else uses it.
     */
    public function tenantReceivingAccountEnabled(): bool
    {
        $setting = PlatformSetting::current();

        return $setting?->mode() === DeploymentMode::SaaSMultiTenant && (bool) $setting->btn_provider_enabled;
    }

    public function studentPaymentRecipientRoute(DeploymentMode $mode): PaymentRecipientRoute
    {
        return match ($mode) {
            DeploymentMode::DedicatedTenant => PaymentRecipientRoute::BankDefault,
            DeploymentMode::SaaSMultiTenant => PaymentRecipientRoute::TenantGiro,
        };
    }

    public function bankDefaultCurrentAccountNo(): string
    {
        return '';
    }
}
