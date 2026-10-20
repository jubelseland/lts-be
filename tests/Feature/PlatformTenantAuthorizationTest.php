<?php

use App\Models\PlatformUser;
use App\Models\Tenant;

test('active platform users can open the tenant management page', function (): void {
    $platformUser = PlatformUser::factory()->create();
    $tenant = Tenant::factory()->create();

    $this->actingAs($platformUser, 'platform')
        ->get('/platform/tenants')
        ->assertOk()
        ->assertSee($tenant->name);
});
