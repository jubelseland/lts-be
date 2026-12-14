<?php

use App\Enums\DeploymentMode;
use App\Enums\SubscriptionFeature;
use App\Enums\SubscriptionState;
use App\Filament\Platform\Pages\SubscriptionSettings;
use App\Models\Notification;
use App\Models\PlatformSetting;
use App\Models\PlatformUser;
use App\Models\SubscriptionInvoice;
use App\Models\SubscriptionPaymentProof;
use App\Models\SubscriptionPlan;
use App\Models\Tenant;
use App\Models\TenantSubscription;
use App\Services\NotificationDestinationResolver;
use App\Services\SubscriptionAccess;
use App\Services\SubscriptionInvoiceService;
use Carbon\CarbonImmutable;
use Filament\Facades\Filament;
use Livewire\Livewire;

function subscriptionEndingOn(?string $activeUntil, array $attributes = []): TenantSubscription
{
    return TenantSubscription::factory()->create([
        'period_starts_on' => $activeUntil === null ? null : '2026-11-21',
        'active_until' => $activeUntil,
        ...$attributes,
    ]);
}

function subscriptionSettingsPage(): mixed
{
    Filament::setCurrentPanel(Filament::getPanel('platform'));

    return Livewire::actingAs(PlatformUser::factory()->create(), 'platform')->test(SubscriptionSettings::class);
}

it('locks the day after the last active day, honouring grace and a proof sent in time', function (string $today, int $grace, ?string $proofSentAt, bool $locked): void {
    enableSubscriptionBilling();
    PlatformSetting::query()->whereKey(1)->update(['subscription_grace_days' => $grace]);
    CarbonImmutable::setTestNow($today . ' 03:00:00');
    $subscription = TenantSubscription::factory()->create(['active_until' => '2026-12-20']);

    if ($proofSentAt !== null) {
        SubscriptionPaymentProof::factory()->forRenewal($subscription, price: 100_000)->create(['created_at' => $proofSentAt]);
    }

    expect(app(SubscriptionAccess::class)->isLocked($subscription->tenant))->toBe($locked);
})->with([
    'hari terakhir' => ['2026-12-20', 0, null, false],
    'lewat sehari' => ['2026-12-21', 0, null, true],
    'masih tenggang' => ['2026-12-23', 3, null, false],
    'bukti sebelum habis' => ['2026-12-25', 0, '2026-12-19 03:00:00', false],
    'bukti setelah habis' => ['2026-12-25', 0, '2026-12-22 03:00:00', true],
]);

it('never locks an unmanaged SSB or a dedicated deployment', function (): void {
    $unmanaged = Tenant::factory()->create();
    $expired = TenantSubscription::factory()->create(['active_until' => '2020-01-01']);
    $access = app(SubscriptionAccess::class);

    expect($access->isLocked($expired->tenant))->toBeFalse()
        ->and($access->state($expired->tenant))->toBe(SubscriptionState::Unmanaged);

    enableSubscriptionBilling();

    expect($access->isLocked($unmanaged))->toBeFalse()
        ->and($access->allows($unmanaged, SubscriptionFeature::Marketplace))->toBeTrue()
        ->and($access->daysLeft($unmanaged))->toBeNull()
        ->and($access->isLocked($expired->tenant))->toBeTrue();
});

it('names the state of a subscription', function (?string $activeUntil, ?string $trialEndsOn, SubscriptionState $state, ?int $daysLeft): void {
    enableSubscriptionBilling();
    PlatformSetting::query()->whereKey(1)->update(['subscription_grace_days' => 2]);
    CarbonImmutable::setTestNow('2026-12-11 03:00:00');
    $subscription = subscriptionEndingOn($activeUntil, ['trial_ends_on' => $trialEndsOn]);
    $access = app(SubscriptionAccess::class);

    expect($access->state($subscription->tenant))->toBe($state)
        ->and($access->daysLeft($subscription->tenant))->toBe($daysLeft);
})->with([
    'trial' => ['2026-12-30', '2026-12-30', SubscriptionState::Trial, 19],
    'active' => ['2026-12-30', null, SubscriptionState::Active, 19],
    'expiring' => ['2026-12-18', null, SubscriptionState::Expiring, 7],
    'trial about to end' => ['2026-12-12', '2026-12-12', SubscriptionState::Expiring, 1],
    'grace' => ['2026-12-09', null, SubscriptionState::Grace, 0],
    'locked' => ['2026-12-08', null, SubscriptionState::Locked, 0],
    'never active' => [null, null, SubscriptionState::Locked, null],
]);

it('allows only the modules of the plan', function (): void {
    enableSubscriptionBilling();
    $plan = SubscriptionPlan::factory()->create(['features' => [SubscriptionFeature::Students->value]]);
    $subscription = TenantSubscription::factory()->for($plan, 'plan')->create();
    $access = app(SubscriptionAccess::class);

    expect($access->allows($subscription->tenant, SubscriptionFeature::Students))->toBeTrue()
        ->and($access->allows($subscription->tenant, SubscriptionFeature::Marketplace))->toBeFalse();
});

it('bills and reminds the SSB admins once', function (): void {
    enableSubscriptionBilling();
    CarbonImmutable::setTestNow('2026-12-11 03:00:00');
    $subscription = subscriptionEndingOn('2026-12-17');
    $admin = subscriptionAdmin($subscription->tenant_id);
    subscriptionAdmin($subscription->tenant_id, 'pelatih');

    $this->artisan('subscriptions:process')->assertSuccessful();
    $this->artisan('subscriptions:process')->assertSuccessful();

    $invoice = SubscriptionInvoice::query()->sole();
    $notification = Notification::query()->where('type', 'subscription_reminder')->sole();
    expect($notification->user_id)->toBe($admin->id)
        ->and($notification->source_id)->toBe($invoice->id)
        ->and(app(NotificationDestinationResolver::class)->forFilament($notification))->toBe(route('filament.ssb.pages.paket'));
});

it('does nothing in dedicated mode', function (): void {
    $subscription = subscriptionEndingOn(null);
    subscriptionAdmin($subscription->tenant_id);

    $this->artisan('subscriptions:process')->assertSuccessful();

    expect(SubscriptionInvoice::query()->count())->toBe(0)
        ->and(Notification::query()->count())->toBe(0);
});

it('warns inside the panel when the subscription is about to end', function (string $role, string $activeUntil, ?string $expected): void {
    enableSubscriptionBilling();
    CarbonImmutable::setTestNow('2026-12-11 03:00:00');
    $subscription = subscriptionEndingOn($activeUntil);

    $response = $this->actingAs(subscriptionAdmin($subscription->tenant_id, $role))
        ->get(route($role === 'admin' ? 'filament.ssb.pages.dashboard' : 'filament.ssb.pages.paket'))
        ->assertOk();

    $expected === null
        ? $response->assertDontSee('data-subscription-banner', false)
        : $response->assertSee('data-subscription-banner', false)->assertSee($expected);
})->with([
    'admin, ending soon' => ['admin', '2026-12-14', 'Langganan berakhir dalam 3 hari'],
    'admin, last day' => ['admin', '2026-12-11', 'Langganan berakhir hari ini'],
    'staff, ending soon' => ['pelatih', '2026-12-14', 'Hubungi admin SSB'],
    'admin, plenty of time' => ['admin', '2027-01-30', null],
]);

it('names the trial in a banner that can be closed', function (): void {
    enableSubscriptionBilling();
    CarbonImmutable::setTestNow('2026-12-11 03:00:00');
    $subscription = subscriptionEndingOn('2026-12-14');
    $subscription->update(['trial_ends_on' => '2026-12-14']);

    $this->actingAs(subscriptionAdmin($subscription->tenant_id))
        ->get(route('filament.ssb.pages.dashboard'))
        ->assertOk()
        ->assertSee('Masa trial berakhir dalam 3 hari')
        ->assertSee('Tutup pemberitahuan');
});

it('leaves the banner off the admin own plan page', function (): void {
    enableSubscriptionBilling();
    CarbonImmutable::setTestNow('2026-12-11 03:00:00');
    $subscription = subscriptionEndingOn('2026-12-14');

    $this->actingAs(subscriptionAdmin($subscription->tenant_id))
        ->get(route('filament.ssb.pages.paket'))
        ->assertOk()
        ->assertDontSee('data-subscription-banner', false);
});

it('lets Platform set the reminder and grace days', function (): void {
    enableSubscriptionBilling();

    subscriptionSettingsPage()
        ->assertFormSet(['subscription_reminder_days' => 7, 'subscription_grace_days' => 0])
        ->fillForm(['subscription_reminder_days' => 3, 'subscription_grace_days' => 2])
        ->call('save')
        ->assertHasNoFormErrors()
        ->assertNotified();

    $settings = PlatformSetting::query()->findOrFail(1);
    expect($settings->subscription_reminder_days)->toBe(3)
        ->and($settings->subscription_grace_days)->toBe(2);
});

it('keeps the reminder days between 1 and 60', function (int $days): void {
    enableSubscriptionBilling();

    subscriptionSettingsPage()
        ->fillForm(['subscription_reminder_days' => $days])
        ->call('save')
        ->assertHasFormErrors(['subscription_reminder_days']);

    expect(PlatformSetting::query()->findOrFail(1)->subscription_reminder_days)->toBe(7);
})->with([0, 61]);

it('hides the settings page in dedicated mode', function (): void {
    $this->actingAs(PlatformUser::factory()->create(), 'platform');

    expect(SubscriptionSettings::canAccess())->toBeFalse();

    enableSubscriptionBilling();

    expect(SubscriptionSettings::canAccess())->toBeTrue();

    PlatformSetting::query()->whereKey(1)->update(['deployment_mode' => DeploymentMode::DedicatedTenant->value]);

    expect(SubscriptionSettings::canAccess())->toBeFalse();
});

it('never locks an SSB that cannot be billed', function (?string $activeUntil): void {
    enableSubscriptionBilling();
    CarbonImmutable::setTestNow('2026-12-11 03:00:00');
    $free = SubscriptionPlan::factory()->create(['cycles' => []]);
    $subscription = subscriptionEndingOn($activeUntil, ['plan_id' => $free->id]);
    $access = app(SubscriptionAccess::class);

    expect($access->isLocked($subscription->tenant))->toBeFalse()
        ->and($access->state($subscription->tenant))->toBe(SubscriptionState::Active);
})->with(['free time over' => '2026-11-30', 'never active' => null]);

it('still locks while there is a bill the SSB can pay', function (): void {
    enableSubscriptionBilling();
    CarbonImmutable::setTestNow('2026-12-11 03:00:00');
    $subscription = subscriptionEndingOn('2026-11-30');
    app(SubscriptionInvoiceService::class)->issueRenewal($subscription);
    $subscription->plan->update(['cycles' => cycles([1 => 0])]);

    expect(app(SubscriptionAccess::class)->isLocked($subscription->tenant->refresh()))->toBeTrue();
});
