<?php

use App\Models\PlatformUser;
use App\Models\Tenant;
use App\Models\User;
use App\Policies\TenantPolicy;

test('active platform users can view and update tenants', function (): void {
    $policy = new TenantPolicy;
    $platformUser = new PlatformUser(['is_active' => true]);

    expect($policy->view($platformUser, new Tenant))->toBeTrue()
        ->and($policy->update($platformUser, new Tenant))->toBeTrue();
});

test('inactive platform users cannot view or update tenants', function (): void {
    $policy = new TenantPolicy;
    $platformUser = new PlatformUser(['is_active' => false]);

    expect($policy->view($platformUser, new Tenant))->toBeFalse()
        ->and($policy->update($platformUser, new Tenant))->toBeFalse();
});

test('tenant users still need to belong to the tenant and be active', function (): void {
    $policy = new TenantPolicy;
    $tenant = new Tenant;
    $user = new User(['tenant_id' => 'tenant-1', 'is_active' => false]);

    expect($policy->update($user, $tenant))->toBeFalse();
});
