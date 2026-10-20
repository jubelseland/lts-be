<?php

namespace App\Enums;

enum DeploymentMode: string
{
    case DedicatedTenant = 'dedicated_tenant';
    case SaaSMultiTenant = 'saas_multi_tenant';

    public function label(): string
    {
        return match ($this) {
            self::DedicatedTenant => 'Binna Banua (Dedicated)',
            self::SaaSMultiTenant => 'LTS (SaaS Multi-Tenant)',
        };
    }

    public function subscriptionBillingEnabled(): bool
    {
        return $this === self::SaaSMultiTenant;
    }
}
