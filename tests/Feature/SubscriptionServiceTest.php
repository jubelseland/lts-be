<?php

use App\Enums\BillingCycle;
use App\Filament\Platform\Resources\SubscriptionPlans\Pages\ManageSubscriptionPlans;
use App\Models\PlatformUser;
use App\Models\SubscriptionHistory;
use App\Models\SubscriptionPlan;
use App\Models\Tenant;
use App\Models\TenantSubscription;
use App\Services\SubscriptionService;
use Carbon\CarbonImmutable;
use Filament\Actions\Testing\TestAction;
use Filament\Facades\Filament;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;

function subscriptionService(): SubscriptionService
{
    return app(SubscriptionService::class);
}

beforeEach(function (): void {
    CarbonImmutable::setTestNow('2026-12-10 18:00:00');
});

afterEach(function (): void {
    CarbonImmutable::setTestNow();
});

it('reads today as the calendar date in Jakarta', function (): void {
    expect(subscriptionService()->today()->toDateString())->toBe('2026-12-11');
});

it('starts a trial counted from today in Jakarta', function (): void {
    $plan = SubscriptionPlan::factory()->create(['trial_days' => 14]);
    $tenant = Tenant::factory()->create();

    $subscription = subscriptionService()->start($tenant, $plan, BillingCycle::Monthly, 3);

    expect($subscription->refresh())
        ->month_count->toBe(3)
        ->period_value->toBe(0)
        ->and($subscription->period_starts_on->toDateString())->toBe('2026-12-11')
        ->and($subscription->active_until->toDateString())->toBe('2026-12-24')
        ->and($subscription->trial_ends_on->toDateString())->toBe('2026-12-24')
        ->and($tenant->subscription->is($subscription))->toBeTrue()
        ->and(SubscriptionHistory::query()->where('tenant_subscription_id', $subscription->id)->value('action'))->toBe('started');
});

it('gives no active period when the plan has no trial', function (): void {
    $plan = SubscriptionPlan::factory()->create(['trial_days' => 0]);

    $subscription = subscriptionService()->start(Tenant::factory()->create(), $plan, BillingCycle::Yearly);

    expect($subscription)
        ->active_until->toBeNull()
        ->trial_ends_on->toBeNull()
        ->month_count->toBe(12);
});

it('never starts a second subscription for the same SSB', function (): void {
    $plan = SubscriptionPlan::factory()->create(['trial_days' => 14]);
    $tenant = Tenant::factory()->create();
    subscriptionService()->start($tenant, $plan, BillingCycle::Monthly);

    expect(fn () => subscriptionService()->start($tenant->refresh(), $plan, BillingCycle::Monthly))
        ->toThrow(ValidationException::class)
        ->and(TenantSubscription::query()->count())->toBe(1);
});

it('lets the platform give an existing SSB a plan and extend it, recording who did it', function (): void {
    $actor = PlatformUser::factory()->create();
    $plan = SubscriptionPlan::factory()->create();

    $subscription = subscriptionService()->assign(Tenant::factory()->create(), $plan, BillingCycle::Monthly, 1, CarbonImmutable::parse('2026-12-31'), $actor);
    subscriptionService()->extend($subscription, CarbonImmutable::parse('2027-01-15'), $actor);

    expect($subscription->refresh()->active_until->toDateString())->toBe('2027-01-15');

    $histories = SubscriptionHistory::query()->where('tenant_subscription_id', $subscription->id)->get();

    expect($histories->pluck('action')->sort()->values()->all())->toBe(['assigned', 'extended'])
        ->and($histories->pluck('actor_id')->unique()->all())->toBe([(string) $actor->getKey()])
        ->and($histories->firstWhere('action', 'extended')->before['active_until'])->toBe('2026-12-31');
});

it('keeps a trial a trial when it is extended', function (): void {
    $actor = PlatformUser::factory()->create();
    $plan = SubscriptionPlan::factory()->create(['trial_days' => 14]);
    $subscription = subscriptionService()->start(Tenant::factory()->create(), $plan, BillingCycle::Monthly);

    subscriptionService()->extend($subscription, CarbonImmutable::parse('2026-12-31'), $actor);

    expect($subscription->refresh()->trial_ends_on->toDateString())->toBe('2026-12-31');
});

it('refuses an end date in the past or one that shortens the period', function (string $date): void {
    $actor = PlatformUser::factory()->create();
    $plan = SubscriptionPlan::factory()->create();
    $subscription = subscriptionService()->assign(Tenant::factory()->create(), $plan, BillingCycle::Monthly, 1, CarbonImmutable::parse('2026-12-31'), $actor);

    subscriptionService()->extend($subscription, CarbonImmutable::parse($date), $actor);
})->with(['2026-12-01', '2026-12-31'])->throws(ValidationException::class);

it('does not let the platform delete a plan an SSB is using', function (): void {
    enableSubscriptionBilling();
    $subscription = TenantSubscription::factory()->create();
    $unused = SubscriptionPlan::factory()->create();
    Filament::setCurrentPanel(Filament::getPanel('platform'));

    Livewire::actingAs(PlatformUser::factory()->create(), 'platform')
        ->test(ManageSubscriptionPlans::class)
        ->assertActionHidden(TestAction::make('delete')->table($subscription->plan))
        ->assertActionVisible(TestAction::make('delete')->table($unused));
});
