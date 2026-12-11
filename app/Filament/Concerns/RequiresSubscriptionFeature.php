<?php

namespace App\Filament\Concerns;

use App\Models\User;
use App\Services\SubscriptionAccess;
use App\Support\SubscriptionFeatureMap;

/**
 * Closes an SSB screen when the plan of the SSB does not hold its module. This is separate from role
 * permissions, because the SSB admin passes every permission check.
 */
trait RequiresSubscriptionFeature
{
    protected static function includedInPlan(): bool
    {
        $feature = SubscriptionFeatureMap::CLASSES[static::class] ?? null;
        $user = auth()->user();

        return $feature === null
            || ! $user instanceof User
            || $user->tenant === null
            || app(SubscriptionAccess::class)->allows($user->tenant, $feature);
    }
}
