<?php

namespace App\Services;

use App\Enums\PaymentFeePurpose;
use App\Models\PaymentFeePolicy;

class PaymentFeePolicyResolver
{
    /**
     * Resolve the policy that applies to a payment: the SSB override when one exists
     * (student bills only), otherwise the global policy, otherwise built-in defaults.
     */
    public function resolve(PaymentFeePurpose $purpose, ?string $tenantId = null): PaymentFeePolicy
    {
        if ($tenantId !== null && $purpose->supportsTenantOverride()) {
            $override = PaymentFeePolicy::query()
                ->where('purpose', $purpose->value)
                ->where('tenant_id', $tenantId)
                ->first();

            if ($override instanceof PaymentFeePolicy) {
                return $override;
            }
        }

        return PaymentFeePolicy::query()
            ->where('purpose', $purpose->value)
            ->whereNull('tenant_id')
            ->first() ?? new PaymentFeePolicy(['purpose' => $purpose]);
    }
}
