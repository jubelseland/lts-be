<?php

use App\Enums\PlanChangeTiming;
use App\Enums\SubscriptionFeature;
use App\Enums\SubscriptionInvoiceStatus;
use App\Enums\SubscriptionInvoiceType;
use App\Filament\App\Pages\Subscription;
use App\Filament\Platform\Resources\TenantSubscriptions\Pages\ListTenantSubscriptions;
use App\Models\PlatformSetting;
use App\Models\PlatformUser;
use App\Models\SubscriptionInvoice;
use App\Models\SubscriptionPaymentProof;
use App\Models\SubscriptionPlan;
use App\Models\Tenant;
use App\Models\TenantSubscription;
use App\Services\SubscriptionAccess;
use App\Services\SubscriptionInvoiceService;
use App\Services\SubscriptionPaymentService;
use App\Services\SubscriptionService;
use Carbon\CarbonImmutable;
use Filament\Actions\Testing\TestAction;
use Filament\Facades\Filament;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;

beforeEach(function (): void {
    CarbonImmutable::setTestNow('2026-12-16 03:00:00');
    enableSubscriptionBilling();
    $this->basic = SubscriptionPlan::factory()->create(['name' => 'Paket Dasar', 'cycles' => cycles([1 => 100_000, 12 => 1_000_000])]);
    $this->full = SubscriptionPlan::factory()->create(['name' => 'Paket Lengkap', 'cycles' => cycles([1 => 300_000, 12 => 3_000_000])]);
});

/** A subscription on the given plan, paid for 1 to 30 December. */
function paidSubscription(SubscriptionPlan $plan, array $attributes = []): TenantSubscription
{
    return TenantSubscription::factory()->for($plan, 'plan')->create([
        'period_starts_on' => '2026-12-01',
        'active_until' => '2026-12-30',
        'period_value' => $plan->price(1),
        ...$attributes,
    ]);
}

function changeTo(
    TenantSubscription $subscription,
    SubscriptionPlan $plan,
    ?object $actor = null,
    int $months = 1,
    PlanChangeTiming $timing = PlanChangeTiming::Immediately,
): ?SubscriptionInvoice {
    return app(SubscriptionService::class)->changePlan($subscription, $plan, $months, $actor ?? PlatformUser::factory()->create(), $timing);
}

function submitProofFor(SubscriptionInvoice $invoice): SubscriptionPaymentProof
{
    $invoice->update(['status' => SubscriptionInvoiceStatus::PendingVerification]);

    return SubscriptionPaymentProof::factory()->create(['invoice_id' => $invoice->id]);
}

function approveInvoice(SubscriptionInvoice $invoice): void
{
    app(SubscriptionPaymentService::class)->approve(submitProofFor($invoice), PlatformUser::factory()->create());
}

it('forfeits the unused days when an upgrade is approved', function (): void {
    $subscription = paidSubscription($this->basic);

    $invoice = changeTo($subscription, $this->full);

    expect($invoice->type)->toBe(SubscriptionInvoiceType::Upgrade)
        ->and($invoice->total_amount)->toBe(300_000)
        ->and($subscription->refresh()->plan_id)->toBe($this->basic->id);

    approveInvoice($invoice);

    expect($subscription->refresh()->plan_id)->toBe($this->full->id)
        ->and($invoice->refresh()->bonus_days)->toBe(0)
        ->and($subscription->period_starts_on->toDateString())->toBe('2026-12-16')
        ->and($subscription->active_until->toDateString())->toBe('2027-01-15')
        ->and($subscription->period_value)->toBe(300_000);
});

it('replaces the open renewal invoice with the upgrade', function (): void {
    $subscription = paidSubscription($this->basic, ['active_until' => '2026-12-20']);
    $renewal = app(SubscriptionInvoiceService::class)->issueRenewal($subscription);

    $upgrade = changeTo($subscription, $this->full);

    expect($renewal->refresh()->status)->toBe(SubscriptionInvoiceStatus::Cancelled)
        ->and($renewal->cancelled_at)->not->toBeNull()
        ->and($upgrade->status)->toBe(SubscriptionInvoiceStatus::Open);
});

it('refuses an upgrade while a proof waits for verification', function (): void {
    $subscription = paidSubscription($this->basic);
    submitProofFor(app(SubscriptionInvoiceService::class)->issueRenewal($subscription));

    expect(fn () => changeTo($subscription, $this->full))->toThrow(ValidationException::class);
    expect(SubscriptionInvoice::query()->count())->toBe(1);
});

it('brings the renewal invoice back when an upgrade is cancelled', function (): void {
    $subscription = paidSubscription($this->basic, ['active_until' => '2026-12-20']);
    $upgrade = changeTo($subscription, $this->full);

    app(SubscriptionInvoiceService::class)->cancelUpgrade($upgrade);

    $open = SubscriptionInvoice::query()->unsettled()->sole();
    expect($upgrade->refresh()->status)->toBe(SubscriptionInvoiceStatus::Cancelled)
        ->and($open->type)->toBe(SubscriptionInvoiceType::Renewal)
        ->and($open->plan_id)->toBe($this->basic->id);
});

it('keeps an upgrade scheduled while an earlier upgrade waits for verification', function (): void {
    $premium = SubscriptionPlan::factory()->create(['cycles' => cycles([1 => 500_000])]);
    $subscription = paidSubscription($this->basic);
    $proof = submitProofFor(changeTo($subscription, $this->full));

    changeTo($subscription->refresh(), $premium, timing: PlanChangeTiming::Scheduled);
    app(SubscriptionPaymentService::class)->approve($proof, PlatformUser::factory()->create());

    expect($subscription->refresh()->plan_id)->toBe($this->full->id)
        ->and($subscription->next_plan_id)->toBe($premium->id)
        ->and($subscription->next_month_count)->toBe(1);
});

it('does not cancel an upgrade that is already being verified', function (): void {
    $upgrade = changeTo(paidSubscription($this->basic), $this->full);
    submitProofFor($upgrade);

    expect(fn () => app(SubscriptionInvoiceService::class)->cancelUpgrade($upgrade))->toThrow(ValidationException::class);
});

it('forfeits the remaining trial days on upgrade', function (): void {
    $subscription = paidSubscription($this->basic, ['trial_ends_on' => '2026-12-30', 'period_value' => 0]);

    $invoice = changeTo($subscription, $this->full);
    approveInvoice($invoice);

    expect($invoice->refresh()->bonus_days)->toBe(0)
        ->and($subscription->refresh()->trial_ends_on)->toBeNull()
        ->and($subscription->active_until->toDateString())->toBe('2027-01-15');
});

it('schedules an upgrade for the next bill when asked', function (): void {
    $subscription = paidSubscription($this->basic, ['active_until' => '2026-12-20']);
    app(SubscriptionInvoiceService::class)->issueRenewal($subscription);

    expect(changeTo($subscription, $this->full, timing: PlanChangeTiming::Scheduled))->toBeNull();

    $open = SubscriptionInvoice::query()->unsettled()->sole();
    expect($subscription->refresh()->plan_id)->toBe($this->basic->id)
        ->and($subscription->next_plan_id)->toBe($this->full->id)
        ->and($open->type)->toBe(SubscriptionInvoiceType::Renewal)
        ->and($open->plan_id)->toBe($this->full->id)
        ->and($open->price_amount)->toBe(300_000)
        ->and($subscription->histories()->where('action', 'change_scheduled')->exists())->toBeTrue();
});

it('starts a scheduled upgrade when its renewal is paid', function (): void {
    $subscription = paidSubscription($this->basic, ['active_until' => '2026-12-20']);
    app(SubscriptionInvoiceService::class)->issueRenewal($subscription);
    changeTo($subscription, $this->full, timing: PlanChangeTiming::Scheduled);

    approveInvoice(SubscriptionInvoice::query()->unsettled()->sole());

    expect($subscription->refresh()->plan_id)->toBe($this->basic->id);

    CarbonImmutable::setTestNow('2026-12-21 03:00:00');
    $subscription = app(SubscriptionService::class)->applyDueChanges($subscription->refresh());

    expect($subscription->plan_id)->toBe($this->full->id)
        ->and($subscription->active_until->toDateString())->toBe('2027-01-20')
        ->and($subscription->next_plan_id)->toBeNull();
});

it('drops a scheduled upgrade when upgrading right away', function (): void {
    $subscription = paidSubscription($this->basic);
    changeTo($subscription, $this->full, timing: PlanChangeTiming::Scheduled);

    $invoice = changeTo($subscription, $this->full);

    expect($invoice->type)->toBe(SubscriptionInvoiceType::Upgrade)
        ->and($subscription->refresh()->next_plan_id)->toBeNull();
});

it('schedules an upgrade while a proof waits for verification', function (): void {
    $subscription = paidSubscription($this->basic);
    submitProofFor(app(SubscriptionInvoiceService::class)->issueRenewal($subscription));

    expect(changeTo($subscription, $this->full, timing: PlanChangeTiming::Scheduled))->toBeNull()
        ->and($subscription->refresh()->next_plan_id)->toBe($this->full->id);
});

it('ignores an immediate choice for a downgrade', function (): void {
    $subscription = paidSubscription($this->full);

    expect(changeTo($subscription, $this->basic))->toBeNull()
        ->and($subscription->refresh()->next_plan_id)->toBe($this->basic->id)
        ->and(SubscriptionInvoice::query()->where('type', SubscriptionInvoiceType::Upgrade)->exists())->toBeFalse();
});

it('schedules a downgrade for the next invoice and reprices the open one', function (): void {
    $subscription = paidSubscription($this->full, ['active_until' => '2026-12-20']);
    $renewal = app(SubscriptionInvoiceService::class)->issueRenewal($subscription);

    expect(changeTo($subscription, $this->basic))->toBeNull();

    $subscription->refresh();
    $open = SubscriptionInvoice::query()->unsettled()->sole();
    expect($subscription->plan_id)->toBe($this->full->id)
        ->and($subscription->next_plan_id)->toBe($this->basic->id)
        ->and($renewal->refresh()->status)->toBe(SubscriptionInvoiceStatus::Cancelled)
        ->and($open->plan_id)->toBe($this->basic->id)
        ->and($open->total_amount)->toBe(100_000);

    approveInvoice($open);

    expect($subscription->refresh()->plan_id)->toBe($this->full->id)
        ->and($subscription->paidPlan()->id)->toBe($this->basic->id)
        ->and($subscription->next_plan_id)->toBeNull();

    CarbonImmutable::setTestNow('2026-12-21 03:00:00');
    $this->artisan('subscriptions:process')->assertSuccessful();

    expect($subscription->refresh()->plan_id)->toBe($this->basic->id)
        ->and($subscription->paid_changes)->toBeNull();
});

it('keeps a downgrade scheduled after the payment already under verification is approved', function (): void {
    $subscription = paidSubscription($this->full, ['active_until' => '2026-12-20']);
    $renewal = app(SubscriptionInvoiceService::class)->issueRenewal($subscription);
    $proof = submitProofFor($renewal);

    changeTo($subscription, $this->basic);
    app(SubscriptionPaymentService::class)->approve($proof, PlatformUser::factory()->create());

    expect($subscription->refresh()->plan_id)->toBe($this->full->id)
        ->and($subscription->next_plan_id)->toBe($this->basic->id);
});

it('drops a scheduled change when the current plan is chosen again', function (): void {
    $subscription = paidSubscription($this->full, ['active_until' => '2026-12-20']);
    changeTo($subscription, $this->basic);

    expect(changeTo($subscription, $this->full))->toBeNull()
        ->and($subscription->refresh()->next_plan_id)->toBeNull()
        ->and($subscription->next_month_count)->toBeNull();
});

it('treats a cheaper plan on a longer cycle as a scheduled change', function (): void {
    $subscription = paidSubscription($this->full);

    expect(changeTo($subscription, $this->basic, months: 12))->toBeNull()
        ->and($subscription->refresh()->next_month_count)->toBe(12);
});

it('moves an SSB to another cycle of its own plan from the next bill', function (): void {
    $subscription = paidSubscription($this->basic);

    expect(changeTo($subscription, $this->basic, months: 12))->toBeNull()
        ->and($subscription->refresh()->next_plan_id)->toBe($this->basic->id)
        ->and($subscription->next_month_count)->toBe(12)
        ->and($subscription->month_count)->toBe(1);
});

it('refuses a cycle the plan does not offer', function (): void {
    $subscription = paidSubscription($this->basic);

    expect(fn () => changeTo($subscription, $this->full, months: 2))->toThrow(ValidationException::class);
});

it('does not go back to a cycle that is no longer offered', function (): void {
    $subscription = paidSubscription($this->basic);
    changeTo($subscription, $this->basic, months: 12);
    $this->basic->update(['cycles' => cycles([12 => 1_000_000])]);

    expect(fn () => changeTo($subscription->refresh(), $this->basic->refresh()))->toThrow(ValidationException::class);
});

it('writes who changed the plan', function (): void {
    $actor = PlatformUser::factory()->create();
    $subscription = paidSubscription($this->full);

    changeTo($subscription, $this->basic, $actor);

    $history = $subscription->histories()->latest('created_at')->firstOrFail();
    expect($history->action)->toBe('change_scheduled')
        ->and($history->actor_id)->toBe((string) $actor->getKey())
        ->and($history->after['next_plan_id'])->toBe($this->basic->id);
});

it('lets only the SSB admin change the plan, and only to a plan on offer', function (): void {
    $subscription = paidSubscription($this->basic);
    $admin = subscriptionAdmin($subscription->tenant_id);

    expect(fn () => changeTo($subscription, $this->full, subscriptionAdmin($subscription->tenant_id, 'pelatih')))->toThrow(AuthorizationException::class)
        ->and(fn () => changeTo($subscription, $this->full, subscriptionAdmin(TenantSubscription::factory()->create()->tenant_id)))->toThrow(AuthorizationException::class);

    $this->full->update(['is_public' => false]);

    expect(fn () => changeTo($subscription, $this->full, $admin))->toThrow(ValidationException::class)
        ->and(changeTo($subscription, $this->full))->toBeInstanceOf(SubscriptionInvoice::class);
});

it('lets the SSB admin cancel an unpaid upgrade from the Paket page', function (): void {
    subscriptionQris();
    $subscription = paidSubscription($this->basic);
    changeTo($subscription, $this->full);
    Filament::setCurrentPanel(Filament::getPanel('ssb'));

    $page = Livewire::actingAs(subscriptionAdmin($subscription->tenant_id))->test(Subscription::class)
        ->assertSee('Paket Lengkap')
        ->assertSee('Rp300.000')
        ->assertActionVisible('cancelUpgrade');

    $page->callAction('cancelUpgrade')->assertActionHidden('cancelUpgrade');

    expect(SubscriptionInvoice::query()->unsettled()->count())->toBe(0);
});

it('counts the days an immediate upgrade forfeits', function (): void {
    expect(app(SubscriptionService::class)->remainingDays(paidSubscription($this->basic)))->toBe(15)
        ->and(app(SubscriptionService::class)->remainingDays(paidSubscription($this->basic, ['active_until' => '2026-12-10'])))->toBe(0);
});

it('tells the SSB admin about a scheduled downgrade', function (): void {
    $subscription = paidSubscription($this->full);
    Filament::setCurrentPanel(Filament::getPanel('ssb'));

    Livewire::actingAs(subscriptionAdmin($subscription->tenant_id))->test(Subscription::class)
        ->assertSee('Turun paket')
        ->callAction(TestAction::make('changePlan')->arguments(['plan' => $this->basic->id, 'month_count' => 1]))
        ->assertNotified('Perubahan paket dijadwalkan')
        ->assertSee('Mulai tagihan berikutnya: Paket Dasar')
        ->assertActionVisible('cancelScheduledChange')
        ->callAction('cancelScheduledChange')
        ->assertNotified('Perubahan paket dibatalkan')
        ->assertDontSee('Mulai tagihan berikutnya')
        ->assertActionHidden('cancelScheduledChange');

    expect($subscription->refresh()->next_plan_id)->toBeNull();
});

it('shows what a downgrade costs next and which features it takes away', function (): void {
    $subscription = paidSubscription($this->full);
    $this->basic->update(['features' => ['students']]);
    $this->full->update(['features' => ['students', 'marketplace']]);
    Filament::setCurrentPanel(Filament::getPanel('ssb'));

    Livewire::actingAs(subscriptionAdmin($subscription->tenant_id))->test(Subscription::class)
        ->mountAction(TestAction::make('changePlan')->arguments(['plan' => $this->basic->id, 'month_count' => 1]))
        ->assertMountedActionModalSee('Dibayar sekarang')
        ->assertMountedActionModalSee('1 fitur tidak ada di paket')
        ->assertMountedActionModalSee('Toko merchandise');
});

it('keeps the old plan until its time is up when the next one is paid early', function (): void {
    $subscription = paidSubscription($this->full);
    $this->basic->update(['features' => ['students']]);
    $this->full->update(['features' => ['students', 'marketplace']]);
    $endsOn = $subscription->active_until;
    changeTo($subscription, $this->basic);
    approveInvoice(app(SubscriptionInvoiceService::class)->issueRenewal($subscription->refresh()));
    $access = app(SubscriptionAccess::class);

    expect($subscription->refresh()->plan_id)->toBe($this->full->id)
        ->and($subscription->next_plan_id)->toBeNull()
        ->and($subscription->paidPlan()->id)->toBe($this->basic->id)
        ->and($subscription->active_until->gt($endsOn))->toBeTrue()
        ->and($access->allows($subscription->tenant, SubscriptionFeature::Marketplace))->toBeTrue();

    CarbonImmutable::setTestNow($endsOn->addDay()->setTime(3, 0));
    request()->attributes->remove('subscription_features:' . $subscription->tenant_id);

    expect($access->allows($subscription->tenant->fresh(), SubscriptionFeature::Marketplace))->toBeFalse()
        ->and($subscription->refresh()->plan_id)->toBe($this->basic->id)
        ->and($subscription->paid_changes)->toBeNull();
});

it('bills the period after an early payment on the plan that was paid for', function (): void {
    $subscription = paidSubscription($this->full);
    changeTo($subscription, $this->basic);
    approveInvoice(app(SubscriptionInvoiceService::class)->issueRenewal($subscription->refresh()));

    expect(app(SubscriptionInvoiceService::class)->issueRenewal($subscription->refresh())->plan_id)->toBe($this->basic->id);
});

it('lets Platform change the plan of an SSB', function (): void {
    $subscription = paidSubscription($this->basic);
    Filament::setCurrentPanel(Filament::getPanel('platform'));

    Livewire::actingAs(PlatformUser::factory()->create(), 'platform')->test(ListTenantSubscriptions::class)
        ->callAction(TestAction::make('changePlan')->table($subscription->tenant), [
            'plan_id' => $this->full->id,
            'month_count' => 1,
        ])
        ->assertHasNoActionErrors();

    expect(SubscriptionInvoice::query()->sole()->type)->toBe(SubscriptionInvoiceType::Upgrade);
});

it('lets Platform schedule an upgrade for an SSB', function (): void {
    $subscription = paidSubscription($this->basic);
    Filament::setCurrentPanel(Filament::getPanel('platform'));

    Livewire::actingAs(PlatformUser::factory()->create(), 'platform')->test(ListTenantSubscriptions::class)
        ->callAction(TestAction::make('changePlan')->table($subscription->tenant), [
            'plan_id' => $this->full->id,
            'month_count' => 1,
            'timing' => 'scheduled',
        ])
        ->assertHasNoActionErrors();

    expect(SubscriptionInvoice::query()->where('type', SubscriptionInvoiceType::Upgrade)->exists())->toBeFalse()
        ->and($subscription->refresh()->next_plan_id)->toBe($this->full->id);
});

it("ignores Platform's immediate choice for a downgrade", function (): void {
    $subscription = paidSubscription($this->full);
    Filament::setCurrentPanel(Filament::getPanel('platform'));

    Livewire::actingAs(PlatformUser::factory()->create(), 'platform')->test(ListTenantSubscriptions::class)
        ->callAction(TestAction::make('changePlan')->table($subscription->tenant), [
            'plan_id' => $this->basic->id,
            'month_count' => 1,
            'timing' => 'immediately',
        ])
        ->assertHasNoActionErrors();

    expect(SubscriptionInvoice::query()->where('type', SubscriptionInvoiceType::Upgrade)->exists())->toBeFalse()
        ->and($subscription->refresh()->next_plan_id)->toBe($this->basic->id);
});

/** A 14-day trial of 1 to 14 December whose renewal is paid early, on 7 December. */
function paidDuringTrial(SubscriptionPlan $plan): TenantSubscription
{
    CarbonImmutable::setTestNow('2026-12-07 03:00:00');
    $subscription = paidSubscription($plan, ['active_until' => '2026-12-14', 'trial_ends_on' => '2026-12-14', 'period_value' => 0]);
    approveInvoice(app(SubscriptionInvoiceService::class)->issueRenewal($subscription));

    return $subscription->refresh();
}

it('forfeits a month paid during the trial on upgrade', function (): void {
    $subscription = paidDuringTrial($this->basic);
    CarbonImmutable::setTestNow('2026-12-15 03:00:00');

    $invoice = changeTo($subscription, $this->full);
    approveInvoice($invoice);

    expect($invoice->refresh()->bonus_days)->toBe(0)
        ->and($subscription->refresh()->active_until->toDateString())->toBe('2027-01-14');
});

it('forfeits the free days before a paid period on upgrade', function (): void {
    $subscription = paidDuringTrial($this->basic);
    CarbonImmutable::setTestNow('2026-12-08 03:00:00');

    expect(app(SubscriptionService::class)->remainingDays($subscription))->toBe(38);

    $invoice = changeTo($subscription, $this->full);
    approveInvoice($invoice);

    expect($invoice->refresh()->bonus_days)->toBe(0)
        ->and($subscription->refresh()->active_until->toDateString())->toBe('2027-01-07');
});

it('keeps the free days outside the paid time when two renewals are paid early', function (): void {
    PlatformSetting::query()->whereKey(1)->update(['subscription_reminder_days' => 60]);
    $subscription = paidDuringTrial($this->basic);

    approveInvoice(app(SubscriptionInvoiceService::class)->issueRenewal($subscription));

    expect($subscription->refresh()->period_starts_on->toDateString())->toBe('2026-12-15')
        ->and($subscription->active_until->toDateString())->toBe('2027-02-14')
        ->and($subscription->period_value)->toBe(200_000);
});

it('tells Platform why an extension is refused', function (): void {
    $subscription = paidSubscription($this->basic);
    Filament::setCurrentPanel(Filament::getPanel('platform'));

    Livewire::actingAs(PlatformUser::factory()->create(), 'platform')->test(ListTenantSubscriptions::class)
        ->callAction(TestAction::make('extend')->table($subscription->tenant), ['active_until' => '2026-12-30'])
        ->assertNotified('Masa aktif tidak dapat diperpanjang.');
});

it('tells Platform why a plan cannot be given', function (): void {
    $unpriced = SubscriptionPlan::factory()->create(['cycles' => []]);
    $tenant = Tenant::factory()->create();
    Filament::setCurrentPanel(Filament::getPanel('platform'));

    Livewire::actingAs(PlatformUser::factory()->create(), 'platform')->test(ListTenantSubscriptions::class)
        ->callAction(TestAction::make('assign')->table($tenant), [
            'plan_id' => $unpriced->id,
            'month_count' => 1,
        ])
        ->assertNotified('Paket tidak dapat diberikan.');

    expect($tenant->subscription()->exists())->toBeFalse();
});
