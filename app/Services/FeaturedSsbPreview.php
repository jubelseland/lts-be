<?php

namespace App\Services;

use App\Models\FeaturedSsb;
use App\Models\Tenant;
use App\Support\TenantInitials;
use App\Support\TenantLogoStorage;

/**
 * Builds the "how it will look on the landing page" list shown while choosing SSBs to feature.
 */
class FeaturedSsbPreview
{
    /**
     * The featured SSBs in order, each with the landing slot it takes.
     *
     * @param  array<int, mixed>|null  $orderedTenantIds  The SSBs to show in order; null means the saved landing order.
     * @return array{items: list<array{tenant_id: string, position: ?int, name: string, city: ?string, logo: ?string, initials: string, is_active: bool, on_landing: bool}>, limit: int, hidden_count: int}
     */
    public function build(?array $orderedTenantIds = null): array
    {
        $ids = $orderedTenantIds === null
            ? FeaturedSsb::landingTenantIds()
            : array_values(array_unique(array_filter($orderedTenantIds, 'is_string')));

        $tenants = Tenant::withLandingOnly()->whereIn('id', $ids)->get()->keyBy(fn (Tenant $tenant): string => (string) $tenant->getKey());
        $limit = FeaturedSsb::LANDING_LIMIT;
        $items = [];
        $position = 0;

        foreach ($ids as $tenantId) {
            $tenant = $tenants->get($tenantId);

            if (! $tenant instanceof Tenant) {
                continue;
            }

            $isActive = $tenant->status === 'active';
            $slot = $isActive ? ++$position : null;

            $items[] = [
                'tenant_id' => $tenantId,
                'position' => $slot,
                'name' => $tenant->name,
                'city' => filled($tenant->main_city) ? (string) $tenant->main_city : null,
                'logo' => TenantLogoStorage::url($tenant->logo_path) ?: null,
                'initials' => TenantInitials::from($tenant->name),
                'is_active' => $isActive,
                'on_landing' => $slot !== null && $slot <= $limit,
            ];
        }

        return [
            'items' => $items,
            'limit' => $limit,
            'hidden_count' => max(0, $position - $limit),
        ];
    }
}
