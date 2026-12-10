<?php

namespace App\Services;

use App\Enums\DeploymentMode;
use App\Enums\PaymentRecipientRoute;
use App\Models\PlatformSetting;

final class DeploymentModePolicy
{
    public function currentMode(): ?DeploymentMode
    {
        return PlatformSetting::query()->find(1)?->mode();
    }

    public function subscriptionBillingEnabled(): bool
    {
        return $this->currentMode()?->subscriptionBillingEnabled() ?? false;
    }

    public function tenantReceivingAccountEnabled(): bool
    {
        return $this->currentMode() === DeploymentMode::SaaSMultiTenant;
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
