<?php

use App\Actions\TenantApplications\ReviewTenantApplication;
use App\Enums\BillingCycle;
use App\Filament\Lts\Resources\TenantApplications\Pages\ListTenantApplications;
use App\Filament\Platform\Resources\TenantSubscriptions\Pages\ListTenantSubscriptions;
use App\Filament\Platform\Resources\TenantSubscriptions\TenantSubscriptionResource;
use App\Models\PlatformUser;
use App\Models\SubscriptionPlan;
use App\Models\Tenant;
use App\Models\TenantApplication;
use App\Models\TenantSubscription;
use App\Services\SubscriptionService;
use Filament\Actions\Testing\TestAction;
use Filament\Facades\Filament;
use Illuminate\Support\Facades\Notification;
use Livewire\Livewire;

function approveSubscriptionApplication(TenantApplication $application): ?TenantSubscription
{
    Notification::fake();
    app(ReviewTenantApplication::class)->review($application, tenantApplicationSuperAdmin(), TenantApplication::STATUS_APPROVED);

    return $application->refresh()->tenant->subscription;
}

function listTenantSubscriptions(): mixed
{
    Filament::setCurrentPanel(Filament::getPanel('platform'));

    return Livewire::actingAs(PlatformUser::factory()->create(), 'platform')->test(ListTenantSubscriptions::class);
}

it('creates the trial subscription when LTS approves the application', function (): void {
    enableSubscriptionBilling();
    $plan = SubscriptionPlan::factory()->create(['trial_days' => 14, 'is_public' => true]);
    $application = makeTenantApplication(['subscription_plan_id' => $plan->id, 'billing_cycle' => 'monthly', 'month_count' => 3]);

    $subscription = approveSubscriptionApplication($application);

    $today = app(SubscriptionService::class)->today();
    expect($subscription->plan_id)->toBe($plan->id)
        ->and($subscription->month_count)->toBe(3)
        ->and($subscription->trial_ends_on->toDateString())->toBe($today->addDays(13)->toDateString())
        ->and($subscription->active_until->toDateString())->toBe($today->addDays(13)->toDateString());
});

it('approves an application without creating a subscription when it has no plan or billing is off', function (bool $billing, bool $withPlan): void {
    if ($billing) {
        enableSubscriptionBilling();
    }
    $plan = SubscriptionPlan::factory()->create();
    $application = makeTenantApplication($withPlan ? ['subscription_plan_id' => $plan->id, 'billing_cycle' => 'yearly'] : []);

    expect(approveSubscriptionApplication($application))->toBeNull();
})->with([
    'SaaS without a chosen plan' => [true, false],
    'dedicated with a chosen plan' => [false, true],
]);

it('shows the public plans on the signup page and stores the choice', function (): void {
    enableSubscriptionBilling();
    seedTenantApplicationRegionData();
    $plan = SubscriptionPlan::factory()->create(['name' => 'Paket Prestasi', 'trial_days' => 14]);
    SubscriptionPlan::factory()->create(['name' => 'Paket Rahasia', 'is_public' => false]);
    SubscriptionPlan::factory()->create(['name' => 'Paket Lama', 'is_active' => false]);

    $this->get(route('tenant-applications.create'))
        ->assertOk()
        ->assertSee('Pilih paket')
        ->assertSee('Paket Prestasi')
        ->assertSee('Trial 14 hari')
        ->assertSee('name="billing_cycle"', false)
        ->assertSee('name="month_count"', false)
        ->assertDontSee('Paket Rahasia')
        ->assertDontSee('Paket Lama');

    $this->post(route('tenant-applications.store'), validTenantApplicationPayload([
        'subscription_plan_id' => $plan->id,
        'billing_cycle' => 'monthly',
        'month_count' => '3',
    ]))->assertRedirect(route('tenant-applications.submitted'));

    $application = TenantApplication::query()->sole();
    expect($application->subscription_plan_id)->toBe($plan->id)
        ->and($application->billing_cycle)->toBe(BillingCycle::Monthly)
        ->and($application->month_count)->toBe(3);
});

it('does not need a month count for a yearly choice', function (): void {
    enableSubscriptionBilling();
    seedTenantApplicationRegionData();
    $plan = SubscriptionPlan::factory()->create();

    $this->post(route('tenant-applications.store'), validTenantApplicationPayload([
        'subscription_plan_id' => $plan->id,
        'billing_cycle' => 'yearly',
        'month_count' => '5',
    ]))->assertRedirect(route('tenant-applications.submitted'));

    expect(TenantApplication::query()->sole()->month_count)->toBeNull();
});

it('requires a plan and a cycle on signup in SaaS mode', function (): void {
    enableSubscriptionBilling();
    seedTenantApplicationRegionData();
    SubscriptionPlan::factory()->create();

    $this->post(route('tenant-applications.store'), validTenantApplicationPayload())
        ->assertSessionHasErrors(['subscription_plan_id', 'billing_cycle']);

    $this->assertDatabaseCount('tenant_applications', 0);
});

it('rejects a plan that is not offered', function (array $state): void {
    enableSubscriptionBilling();
    seedTenantApplicationRegionData();
    SubscriptionPlan::factory()->create();
    $hidden = SubscriptionPlan::factory()->create($state);

    $this->post(route('tenant-applications.store'), validTenantApplicationPayload([
        'subscription_plan_id' => $hidden->id,
        'billing_cycle' => 'yearly',
    ]))->assertSessionHasErrors(['subscription_plan_id']);
})->with([
    'not public' => [['is_public' => false]],
    'inactive' => [['is_active' => false]],
]);

it('rejects a monthly choice outside 1 to 11 months', function (mixed $monthCount): void {
    enableSubscriptionBilling();
    seedTenantApplicationRegionData();
    $plan = SubscriptionPlan::factory()->create();

    $this->post(route('tenant-applications.store'), validTenantApplicationPayload([
        'subscription_plan_id' => $plan->id,
        'billing_cycle' => 'monthly',
        'month_count' => $monthCount,
    ]))->assertSessionHasErrors(['month_count']);
})->with(['empty' => null, 'zero' => 0, 'twelve' => 12]);

it('hides the plan section and still accepts the form when no plan can be chosen', function (bool $billing, bool $isPublic): void {
    if ($billing) {
        enableSubscriptionBilling();
    }
    seedTenantApplicationRegionData();
    $plan = SubscriptionPlan::factory()->create(['is_public' => $isPublic]);

    $this->get(route('tenant-applications.create'))
        ->assertOk()
        ->assertDontSee('Pilih paket')
        ->assertDontSee('name="subscription_plan_id"', false);

    $this->post(route('tenant-applications.store'), validTenantApplicationPayload([
        'subscription_plan_id' => $plan->id,
        'billing_cycle' => 'monthly',
        'month_count' => 2,
    ]))->assertRedirect(route('tenant-applications.submitted'));

    expect(TenantApplication::query()->sole()->subscription_plan_id)->toBeNull();
})->with([
    'dedicated mode' => [false, true],
    'no public plan' => [true, false],
]);

it('shows the chosen plan to the LTS reviewer', function (): void {
    enableSubscriptionBilling();
    $plan = SubscriptionPlan::factory()->create(['name' => 'Paket Prestasi']);
    $application = makeTenantApplication(['subscription_plan_id' => $plan->id, 'billing_cycle' => 'monthly', 'month_count' => 4]);
    Filament::setCurrentPanel(Filament::getPanel('lts'));

    Livewire::actingAs(tenantApplicationSuperAdmin(), 'lts')
        ->test(ListTenantApplications::class)
        ->mountTableAction('view', $application)
        ->assertMountedActionModalSee(['Paket Prestasi', 'Bulanan']);
});

it('keeps a plan that a pending application chose', function (): void {
    $plan = SubscriptionPlan::factory()->create();
    $application = makeTenantApplication(['subscription_plan_id' => $plan->id, 'billing_cycle' => 'yearly']);

    expect($plan->isInUse())->toBeTrue();

    $application->update(['status' => TenantApplication::STATUS_REJECTED]);

    expect($plan->isInUse())->toBeFalse();
});

it('lists every SSB and says which have no plan', function (): void {
    enableSubscriptionBilling();
    $subscribed = Tenant::factory()->create();
    TenantSubscription::factory()->create(['tenant_id' => $subscribed->id]);
    $old = Tenant::factory()->create();

    listTenantSubscriptions()
        ->assertCanSeeTableRecords([$subscribed, $old])
        ->assertSee('Belum diberi paket')
        ->assertActionVisible(TestAction::make('assign')->table($old))
        ->assertActionHidden(TestAction::make('extend')->table($old))
        ->assertActionHidden(TestAction::make('assign')->table($subscribed))
        ->assertActionVisible(TestAction::make('extend')->table($subscribed));
});

it('lets Platform give a plan to an SSB that has none', function (): void {
    enableSubscriptionBilling();
    $tenant = Tenant::factory()->create();
    $plan = SubscriptionPlan::factory()->create(['is_public' => false]);
    $until = app(SubscriptionService::class)->today()->addDays(30)->toDateString();

    listTenantSubscriptions()
        ->callAction(TestAction::make('assign')->table($tenant), [
            'plan_id' => $plan->id,
            'billing_cycle' => 'monthly',
            'month_count' => 2,
            'active_until' => $until,
        ])
        ->assertHasNoFormErrors()
        ->assertNotified();

    $subscription = $tenant->refresh()->subscription;
    expect($subscription->plan_id)->toBe($plan->id)
        ->and($subscription->month_count)->toBe(2)
        ->and($subscription->active_until->toDateString())->toBe($until);
});

it('lets Platform extend a subscription', function (): void {
    enableSubscriptionBilling();
    $subscription = TenantSubscription::factory()->create();
    $until = $subscription->active_until->addDays(10)->toDateString();

    listTenantSubscriptions()
        ->callAction(TestAction::make('extend')->table($subscription->tenant), ['active_until' => $until])
        ->assertHasNoFormErrors()
        ->assertNotified();

    expect($subscription->refresh()->active_until->toDateString())->toBe($until);
});

it('keeps the SSB subscription list out of dedicated mode', function (): void {
    $this->actingAs(PlatformUser::factory()->create(), 'platform');

    expect(TenantSubscriptionResource::canViewAny())->toBeFalse();

    enableSubscriptionBilling();

    expect(TenantSubscriptionResource::canViewAny())->toBeTrue();
});
