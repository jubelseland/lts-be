<?php

use App\Enums\SubscriptionFeature;
use App\Models\SubscriptionPlan;
use App\Models\Tenant;
use App\Models\TenantSubscription;
use App\Models\User;
use Carbon\CarbonImmutable;

beforeEach(function (): void {
    $this->seed();
    $this->tenant = Tenant::query()->where('slug', 'development')->firstOrFail();
    $this->student = User::factory()->asStudent()->create(['tenant_id' => $this->tenant->id]);
});

/** @return array<string, mixed> */
function pwaSubscription(mixed $test, User $user, string $path = 'pwa/me'): array
{
    app('auth')->forgetGuards();

    return $test->withToken($user->createToken('contract-test')->plainTextToken)
        ->getJson('/api/v1/' . $path)
        ->assertOk()
        ->json('data.subscription');
}

function allFeatureCodes(): array
{
    return array_column(SubscriptionFeature::cases(), 'value');
}

it('tells the PWA that an unmanaged SSB has every feature and is not locked', function (): void {
    enableSubscriptionBilling();

    expect(pwaSubscription($this, $this->student))->toBe([
        'managed' => false,
        'state' => 'unmanaged',
        'locked' => false,
        'days_left' => null,
        'active_until' => null,
        'features' => allFeatureCodes(),
    ]);
});

it('treats a dedicated deployment as unmanaged', function (): void {
    TenantSubscription::factory()->create(['tenant_id' => $this->tenant->id, 'active_until' => '2020-01-31']);

    expect(pwaSubscription($this, $this->student))
        ->toMatchArray(['managed' => false, 'state' => 'unmanaged', 'locked' => false, 'features' => allFeatureCodes()]);
});

it('reports how long the subscription still runs, without any amount', function (): void {
    enableSubscriptionBilling();
    CarbonImmutable::setTestNow('2026-12-11 03:00:00');
    TenantSubscription::factory()->create([
        'tenant_id' => $this->tenant->id,
        'period_starts_on' => '2026-11-17',
        'active_until' => '2026-12-16',
    ]);

    expect(pwaSubscription($this, $this->student, 'auth/me'))->toMatchArray([
        'managed' => true,
        'state' => 'expiring',
        'locked' => false,
        'days_left' => 5,
        'active_until' => '2026-12-16',
    ])->toHaveKeys(['managed', 'state', 'locked', 'days_left', 'active_until', 'features'])->toHaveCount(6);
});

it('reports a locked SSB at login and on the session endpoint', function (): void {
    enableSubscriptionBilling();
    TenantSubscription::factory()->create([
        'tenant_id' => $this->tenant->id,
        'period_starts_on' => '2020-01-01',
        'active_until' => '2020-01-31',
    ]);

    $this->postJson('/api/v1/auth/login', ['login' => $this->student->email, 'password' => 'password'])
        ->assertOk()
        ->assertJsonPath('data.subscription.locked', true)
        ->assertJsonPath('data.subscription.state', 'locked')
        ->assertJsonPath('data.subscription.days_left', 0);

    expect(pwaSubscription($this, $this->student))->toMatchArray(['locked' => true, 'state' => 'locked']);
});

it('lists only the modules of the plan', function (): void {
    enableSubscriptionBilling();
    $basic = SubscriptionPlan::query()->where('name', 'Basic')->firstOrFail();
    TenantSubscription::factory()->for($basic, 'plan')->create(['tenant_id' => $this->tenant->id]);

    $features = pwaSubscription($this, $this->student)['features'];

    expect($features)->toEqualCanonicalizing($basic->features)
        ->and($features)->toBe(array_values(array_intersect(allFeatureCodes(), $basic->features)))
        ->and(count($features))->toBeLessThan(count(allFeatureCodes()));
});
