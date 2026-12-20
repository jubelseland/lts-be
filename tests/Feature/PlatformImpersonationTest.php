<?php

use App\Models\LtsTenantActionAudit;
use App\Models\PlatformUser;
use App\Models\Tenant;
use App\Models\User;
use App\Services\LtsTenantImpersonationService;

beforeEach(function (): void {
    $this->tenant = subscriptionAdmin(Tenant::factory()->create()->getKey())->tenant;
    $this->admin = User::query()->where('tenant_id', $this->tenant->getKey())->firstOrFail();
    $this->operator = PlatformUser::factory()->create();
});

test('the platform sidebar offers the SSB switcher', function (): void {
    $this->actingAs($this->operator, 'platform')
        ->get('/platform/tenants')
        ->assertOk()
        ->assertSee('Dashboard SSB')
        ->assertSee(route('platform.tenant.switch', $this->tenant, false), false);
});

test('a platform user can search SSBs for the switcher', function (): void {
    $this->actingAs($this->operator, 'platform')
        ->getJson(route('platform.tenant.switch-search', ['search' => $this->tenant->name]))
        ->assertOk()
        ->assertJsonPath('tenants.0.id', $this->tenant->getKey());
});

test('a platform user enters an SSB dashboard, is audited, and returns to the platform', function (): void {
    $this->actingAs($this->operator, 'platform')
        ->post(route('platform.tenant.switch', $this->tenant))
        ->assertRedirect(route('filament.ssb.pages.dashboard'));

    expect(auth('web')->id())->toBe($this->admin->getKey())
        ->and(session(LtsTenantImpersonationService::SESSION_KEY . '.operator_guard'))->toBe('platform');

    $this->get(route('filament.ssb.pages.dashboard'))
        ->assertOk()
        ->assertSee('Akses Admin Platform')
        ->assertSee('Kembali ke Platform');

    $audit = LtsTenantActionAudit::query()->where('event', 'tenant.session.started')->sole();

    expect($audit->actor_platform_user_id)->toBe($this->operator->getKey())
        ->and($audit->actor_lts_user_id)->toBeNull();

    $this->post(route('lts.impersonation.exit'))->assertRedirect('/platform');

    expect(auth('web')->check())->toBeFalse()
        ->and(auth('platform')->check())->toBeTrue()
        ->and(session()->has(LtsTenantImpersonationService::SESSION_KEY))->toBeFalse();
});

test('deactivating the platform user ends the impersonation', function (): void {
    $this->actingAs($this->operator, 'platform')->post(route('platform.tenant.switch', $this->tenant));

    $this->operator->forceFill(['is_active' => false])->save();

    $this->get(route('filament.ssb.pages.dashboard'))->assertRedirect('/app/login');

    expect(auth('web')->check())->toBeFalse();
});

test('an inactive platform user cannot enter an SSB dashboard', function (): void {
    $this->actingAs(PlatformUser::factory()->create(['is_active' => false]), 'platform')
        ->post(route('platform.tenant.switch', $this->tenant))
        ->assertForbidden();

    expect(auth('web')->check())->toBeFalse();
});

test('guests cannot use the platform switcher', function (): void {
    $this->post(route('platform.tenant.switch', $this->tenant))->assertRedirect();

    expect(auth('web')->check())->toBeFalse();
});
