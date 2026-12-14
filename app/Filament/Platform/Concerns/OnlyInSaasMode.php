<?php

namespace App\Filament\Platform\Concerns;

use App\Services\DeploymentModePolicy;

/**
 * Hides a subscription resource from the platform panel on dedicated deployments.
 */
trait OnlyInSaasMode
{
    public static function canViewAny(): bool
    {
        return parent::canViewAny() && app(DeploymentModePolicy::class)->subscriptionBillingEnabled();
    }
}
