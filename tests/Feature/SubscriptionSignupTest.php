<?php

use App\Actions\TenantApplications\ReviewTenantApplication;
use App\Filament\Lts\Resources\TenantApplications\Pages\ListTenantApplications;
use App\Filament\Platform\Resources\TenantSubscriptions\Pages\ListTenantSubscriptions;
use App\Filament\Platform\Resources\TenantSubscriptions\TenantSubscriptionResource;
use App\Models\PaymentFeePolicy;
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
    app(ReviewTenantApplication::class)->review($application, tenantApplicationSuperAdmin(), TenantApplication::STATUS_APPROVED, provisionData: ['admin_password' => 'KataSandiAwal1']);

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
    $application = makeTenantApplication(['subscription_plan_id' => $plan->id, 'month_count' => 3]);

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
    $application = makeTenantApplication($withPlan ? ['subscription_plan_id' => $plan->id, 'month_count' => 12] : []);

    expect(approveSubscriptionApplication($application))->toBeNull();
})->with([
    'SaaS without a chosen plan' => [true, false],
    'dedicated with a chosen plan' => [false, true],
]);

it('shows the public plans first and the form only after one is chosen', function (): void {
    enableSubscriptionBilling();
    seedTenantApplicationRegionData();
    $plan = SubscriptionPlan::factory()->create(['name' => 'Paket Prestasi', 'trial_days' => 14, 'cycles' => cycles([1 => 150_000, 3 => 400_000, 12 => 1_500_000])]);
    SubscriptionPlan::factory()->create(['name' => 'Paket Rahasia', 'is_public' => false]);
    SubscriptionPlan::factory()->create(['name' => 'Paket Lama', 'is_active' => false]);

    $this->get(route('tenant-applications.create'))
        ->assertOk()
        ->assertSee('Pilih paket')
        ->assertSee('Paket Prestasi')
        ->assertSee('Rp150.000')
        ->assertSee('Rp1.500.000')
        ->assertSee('Rp400.000')
        ->assertSee('Hemat Rp50.000')
        ->assertSee('Hemat Rp300.000')
        ->assertSee('3 bulan')
        ->assertSee('Trial 14 hari')
        ->assertSee('name="paket" value="' . $plan->id . '"', false)
        ->assertDontSee('name="academy_name"', false)
        ->assertDontSee('Paket Rahasia')
        ->assertDontSee('Paket Lama');

    $this->get(route('tenant-applications.create', ['paket' => $plan->id]))
        ->assertOk()
        ->assertSee('Paket Prestasi')
        ->assertSee('Ganti paket')
        ->assertSee('name="academy_name"', false)
        ->assertSee('name="subscription_plan_id" value="' . $plan->id . '"', false)
        ->assertSee('name="month_count" value="1"', false)
        ->assertSee('name="month_count" value="3"', false)
        ->assertSee('name="month_count" value="12"', false)
        ->assertDontSee('name="billing_cycle"', false)
        ->assertDontSee('type="number"', false);

    $this->post(route('tenant-applications.store'), validTenantApplicationPayload([
        'subscription_plan_id' => $plan->id,
        'month_count' => '3',
    ]))->assertRedirect(route('tenant-applications.submitted'));

    $application = TenantApplication::query()->sole();
    expect($application->subscription_plan_id)->toBe($plan->id)
        ->and($application->month_count)->toBe(3);
});

it('carries the cycle chosen on the plan cards into the form', function (): void {
    enableSubscriptionBilling();
    $plan = SubscriptionPlan::factory()->create();

    $content = $this->get(route('tenant-applications.create', ['paket' => $plan->id, 'siklus' => 12]))->assertOk()->getContent();

    expect($content)->toMatch('/name="month_count" value="12"[^>]*\schecked/')
        ->not->toMatch('/name="month_count" value="1"[^>]*\schecked/');
});

it('shows the plans again when the chosen one is not offered', function (mixed $chosen, mixed $cycle): void {
    enableSubscriptionBilling();
    SubscriptionPlan::factory()->create(['name' => 'Paket Prestasi']);
    $hidden = SubscriptionPlan::factory()->create(['is_public' => false]);

    $this->get(route('tenant-applications.create', ['paket' => $chosen ?? $hidden->id, 'siklus' => $cycle]))
        ->assertOk()
        ->assertSee('Paket Prestasi')
        ->assertDontSee('name="academy_name"', false);
})->with([
    'a hidden plan' => [null, 1],
    'an unknown plan' => ['nope', 'weekly'],
    'a tampered query' => [['nope'], ['12']],
]);

it('returns to the form with the errors after a failed submission', function (): void {
    enableSubscriptionBilling();
    seedTenantApplicationRegionData();
    $plan = SubscriptionPlan::factory()->create();

    $this->from(route('tenant-applications.create'))
        ->followingRedirects()
        ->post(route('tenant-applications.store'), validTenantApplicationPayload([
            'subscription_plan_id' => $plan->id,
            'month_count' => 7,
        ]))
        ->assertSee('Periksa kembali')
        ->assertSee('name="academy_name"', false);
});

it('marks only the plan Platform recommends and says what it adds', function (): void {
    enableSubscriptionBilling();
    SubscriptionPlan::factory()->create(['name' => 'Paket Dasar', 'features' => ['students'], 'sort_order' => 1]);
    $bigger = SubscriptionPlan::factory()->create(['name' => 'Paket Juara', 'features' => ['students', 'marketplace'], 'sort_order' => 2]);

    $this->get(route('tenant-applications.create'))
        ->assertSee('Semua fitur Paket Dasar, ditambah')
        ->assertDontSee('Rekomendasi');

    $bigger->update(['is_featured' => true]);

    $this->get(route('tenant-applications.create'))->assertSee('Rekomendasi');
});

it('keeps the details of each module folded until it is opened', function (): void {
    enableSubscriptionBilling();
    SubscriptionPlan::factory()->create(['features' => ['students']]);

    $this->get(route('tenant-applications.create'))
        ->assertSee('<details class="group">', false)
        ->assertSee('Biodata siswa, wali, dan dokumen')
        ->assertSee('Buka semua');
});

it('requires a plan and a cycle on signup in SaaS mode', function (): void {
    enableSubscriptionBilling();
    seedTenantApplicationRegionData();
    SubscriptionPlan::factory()->create();

    $this->post(route('tenant-applications.store'), validTenantApplicationPayload())
        ->assertSessionHasErrors(['subscription_plan_id', 'month_count']);

    $this->assertDatabaseCount('tenant_applications', 0);
});

it('rejects a plan that is not offered', function (array $state): void {
    enableSubscriptionBilling();
    seedTenantApplicationRegionData();
    SubscriptionPlan::factory()->create();
    $hidden = SubscriptionPlan::factory()->create($state);

    $this->post(route('tenant-applications.store'), validTenantApplicationPayload([
        'subscription_plan_id' => $hidden->id,
        'month_count' => 12,
    ]))->assertSessionHasErrors(['subscription_plan_id']);
})->with([
    'not public' => [['is_public' => false]],
    'inactive' => [['is_active' => false]],
]);

it('rejects a cycle the chosen plan does not offer', function (mixed $monthCount): void {
    enableSubscriptionBilling();
    seedTenantApplicationRegionData();
    $plan = SubscriptionPlan::factory()->create();
    SubscriptionPlan::factory()->create(['cycles' => cycles([2 => 180_000])]);

    $this->post(route('tenant-applications.store'), validTenantApplicationPayload([
        'subscription_plan_id' => $plan->id,
        'month_count' => $monthCount,
    ]))->assertSessionHasErrors(['month_count']);
})->with(['empty' => null, 'zero' => 0, 'a cycle of another plan' => 2, 'not a number' => 'tahunan']);

it('hides the plan section and still accepts the form when no plan can be chosen', function (bool $billing, bool $isPublic): void {
    if ($billing) {
        enableSubscriptionBilling();
    }
    seedTenantApplicationRegionData();
    $plan = SubscriptionPlan::factory()->create(['is_public' => $isPublic]);

    $this->get(route('tenant-applications.create'))
        ->assertOk()
        ->assertSee('name="academy_name"', false)
        ->assertDontSee('Pilih paket')
        ->assertDontSee('name="subscription_plan_id"', false);

    $this->post(route('tenant-applications.store'), validTenantApplicationPayload([
        'subscription_plan_id' => $plan->id,
        'month_count' => 12,
    ]))->assertRedirect(route('tenant-applications.submitted'));

    expect(TenantApplication::query()->sole()->subscription_plan_id)->toBeNull();
})->with([
    'dedicated mode' => [false, true],
    'no public plan' => [true, false],
]);

it('shows the chosen plan to the LTS reviewer', function (): void {
    enableSubscriptionBilling();
    $plan = SubscriptionPlan::factory()->create(['name' => 'Paket Prestasi']);
    $application = makeTenantApplication(['subscription_plan_id' => $plan->id, 'month_count' => 4]);
    Filament::setCurrentPanel(Filament::getPanel('lts'));

    Livewire::actingAs(tenantApplicationSuperAdmin(), 'lts')
        ->test(ListTenantApplications::class)
        ->mountTableAction('view', $application)
        ->assertMountedActionModalSee(['Paket Prestasi', '4 bulan']);
});

it('keeps a plan that a pending application chose', function (): void {
    $plan = SubscriptionPlan::factory()->create();
    $application = makeTenantApplication(['subscription_plan_id' => $plan->id, 'month_count' => 12]);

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
            'month_count' => 12,
            'active_until' => $until,
        ])
        ->assertHasNoFormErrors()
        ->assertNotified();

    $subscription = $tenant->refresh()->subscription;
    expect($subscription->plan_id)->toBe($plan->id)
        ->and($subscription->month_count)->toBe(12)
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

it('keeps the plan cards to the price and what a longer cycle saves', function (): void {
    enableSubscriptionBilling();
    PaymentFeePolicy::query()->where('purpose', 'subscription')->update(['payer_share_basis_points' => 10_000]);
    SubscriptionPlan::factory()->create(['cycles' => cycles([1 => 300_000, 3 => 900_000, 12 => 3_000_000])]);

    $this->get(route('tenant-applications.create'))
        ->assertOk()
        ->assertSee('Hemat Rp600.000')
        ->assertDontSee('biaya QRIS')
        ->assertDontSee('Ditagih setiap bulan')
        ->assertDontSee('Sekali bayar');
});
