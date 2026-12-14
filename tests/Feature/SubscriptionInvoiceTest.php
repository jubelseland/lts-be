<?php

use App\Enums\PaymentFeePurpose;
use App\Enums\SubscriptionInvoiceStatus;
use App\Enums\SubscriptionInvoiceType;
use App\Filament\Platform\Pages\PaymentFeeConfiguration;
use App\Models\PaymentFeePolicy;
use App\Models\PlatformSetting;
use App\Models\PlatformUser;
use App\Models\SubscriptionInvoice;
use App\Models\SubscriptionPlan;
use App\Models\Tenant;
use App\Models\TenantSubscription;
use App\Services\PaymentFeePolicyService;
use App\Services\SubscriptionInvoiceService;
use App\Services\SubscriptionService;
use Carbon\CarbonImmutable;
use Filament\Facades\Filament;
use Illuminate\Database\QueryException;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;

function subscriptionOn(array $plan = [], array $attributes = []): TenantSubscription
{
    return TenantSubscription::factory()
        ->for(SubscriptionPlan::factory()->create($plan), 'plan')
        ->create($attributes);
}

function subscriptionFeeShare(int $basisPoints): void
{
    PaymentFeePolicy::query()->where('purpose', 'subscription')->update(['payer_share_basis_points' => $basisPoints]);
}

it('adds the payer share of MDR on top of the plan price', function (int $share, int $total): void {
    subscriptionFeeShare($share);
    $subscription = subscriptionOn(['cycles' => cycles([1 => 300_000])]);

    $invoice = app(SubscriptionInvoiceService::class)->issueRenewal($subscription);

    expect($invoice->price_amount)->toBe(300_000)
        ->and($invoice->total_amount)->toBe($total)
        ->and($invoice->payer_fee_amount)->toBe($total - 300_000)
        ->and($invoice->mdr_basis_points)->toBe(70)
        ->and($invoice->payer_share_basis_points)->toBe($share);
})->with([[0, 300_000], [10_000, 302_115]]);

it('reprices unpaid bills when Platform saves the subscription fee', function (): void {
    $unpaid = app(SubscriptionInvoiceService::class)->issueRenewal(subscriptionOn(['cycles' => cycles([1 => 300_000])]));
    $verifying = app(SubscriptionInvoiceService::class)->issueRenewal(subscriptionOn(['cycles' => cycles([1 => 300_000])]));
    $verifying->update(['status' => SubscriptionInvoiceStatus::PendingVerification]);
    $actor = PlatformUser::factory()->create();

    app(PaymentFeePolicyService::class)->updateGlobal(PaymentFeePurpose::Subscription, ['payer_share_basis_points' => 10_000], $actor);
    app(PaymentFeePolicyService::class)->updateGlobal(PaymentFeePurpose::Subscription, ['payer_share_basis_points' => 10_000], $actor);

    $replacement = SubscriptionInvoice::query()->where('tenant_id', $unpaid->tenant_id)->unsettled()->sole();
    expect($unpaid->refresh()->status)->toBe(SubscriptionInvoiceStatus::Cancelled)
        ->and($replacement->total_amount)->toBe(302_115)
        ->and($replacement->payer_fee_amount)->toBe(2_115)
        ->and($replacement->status)->toBe(SubscriptionInvoiceStatus::Open)
        ->and($replacement->due_on->toDateString())->toBe($unpaid->due_on->toDateString())
        ->and($replacement->number)->not->toBe($unpaid->number)
        ->and($verifying->refresh()->total_amount)->toBe(300_000)
        ->and(SubscriptionInvoice::query()->count())->toBe(3);
});

it('copies the plan, cycle and number onto the invoice and keeps them when the plan changes', function (): void {
    CarbonImmutable::setTestNow('2026-12-11 03:00:00');
    $subscription = subscriptionOn(['name' => 'Paket Salin', 'cycles' => cycles([3 => 300_000])], ['month_count' => 3]);

    $invoice = app(SubscriptionInvoiceService::class)->issueRenewal($subscription);
    $subscription->plan->update(['name' => 'Baru', 'cycles' => cycles([3 => 999_000]), 'features' => []]);

    $invoice->refresh();
    expect($invoice->number)->toMatch('/^INV-SUB-202612-[A-Z0-9]{6}$/')
        ->and($invoice->tenant_id)->toBe($subscription->tenant_id)
        ->and($invoice->type)->toBe(SubscriptionInvoiceType::Renewal)
        ->and($invoice->status)->toBe(SubscriptionInvoiceStatus::Open)
        ->and($invoice->plan_name)->toBe('Paket Salin')
        ->and($invoice->plan_features)->not->toBeEmpty()
        ->and($invoice->month_count)->toBe(3)
        ->and($invoice->price_amount)->toBe(300_000);
});

it('issues the invoice only inside the reminder window and only once', function (): void {
    CarbonImmutable::setTestNow('2026-12-11 03:00:00');
    $subscription = TenantSubscription::factory()->create(['active_until' => '2026-12-19']);
    $service = app(SubscriptionInvoiceService::class);

    expect($service->issueRenewalIfDue($subscription))->toBeNull();

    CarbonImmutable::setTestNow('2026-12-12 03:00:00');
    $first = $service->issueRenewalIfDue($subscription);

    expect($first)->not->toBeNull()
        ->and($service->issueRenewalIfDue($subscription)->is($first))->toBeTrue()
        ->and($first->due_on->toDateString())->toBe('2026-12-19');
});

it('uses the reminder days set by Platform', function (): void {
    CarbonImmutable::setTestNow('2026-12-11 03:00:00');
    PlatformSetting::query()->whereKey(1)->update(['subscription_reminder_days' => 14]);
    $subscription = TenantSubscription::factory()->create(['active_until' => '2026-12-25']);

    expect(app(SubscriptionInvoiceService::class)->issueRenewalIfDue($subscription))->not->toBeNull();
});

it('issues immediately, due today, when there is no active period', function (): void {
    CarbonImmutable::setTestNow('2026-12-11 20:00:00');
    $subscription = TenantSubscription::factory()->create(['active_until' => null, 'period_starts_on' => null]);

    $invoice = app(SubscriptionInvoiceService::class)->issueRenewalIfDue($subscription);

    expect($invoice->due_on->toDateString())->toBe('2026-12-12');
});

it('bills the scheduled next plan on renewal', function (): void {
    $next = SubscriptionPlan::factory()->create(['name' => 'Paket Turun', 'cycles' => cycles([12 => 900_000])]);
    $subscription = subscriptionOn(['name' => 'Paket Naik'], [
        'next_plan_id' => $next->id,
        'next_month_count' => 12,
    ]);

    $invoice = app(SubscriptionInvoiceService::class)->issueRenewal($subscription);

    expect($invoice->plan_id)->toBe($next->id)
        ->and($invoice->plan_name)->toBe('Paket Turun')
        ->and($invoice->month_count)->toBe(12)
        ->and($invoice->price_amount)->toBe(900_000);
});

it('does not bill a plan that has no price yet', function (): void {
    $subscription = subscriptionOn(['cycles' => cycles([1 => 0])], ['active_until' => null]);
    $service = app(SubscriptionInvoiceService::class);

    expect($service->issueRenewalIfDue($subscription))->toBeNull()
        ->and(fn () => $service->issueRenewal($subscription))->toThrow(ValidationException::class);
});

it('allows only one unsettled invoice per SSB in the database', function (): void {
    $invoice = SubscriptionInvoice::factory()->create();

    expect(fn () => SubscriptionInvoice::factory()->create([
        'subscription_id' => $invoice->subscription_id,
        'tenant_id' => $invoice->tenant_id,
        'status' => SubscriptionInvoiceStatus::PendingVerification,
    ]))->toThrow(QueryException::class);
});

it('keeps a plan that appears on an invoice', function (): void {
    $plan = SubscriptionPlan::factory()->create();
    SubscriptionInvoice::factory()->create(['plan_id' => $plan->id]);

    expect($plan->isInUse())->toBeTrue();
});

it('invoices a new SSB at once only when its plan has no trial', function (int $trialDays, int $invoices): void {
    $plan = SubscriptionPlan::factory()->create(['trial_days' => $trialDays]);

    app(SubscriptionService::class)->start(Tenant::factory()->create(), $plan, 1);

    expect(SubscriptionInvoice::query()->count())->toBe($invoices);
})->with(['no trial' => [0, 1], 'long trial' => [30, 0], 'trial inside the reminder window' => [5, 1]]);

it('invoices an SSB given a plan without an end date', function (): void {
    $plan = SubscriptionPlan::factory()->create();

    app(SubscriptionService::class)->assign(Tenant::factory()->create(), $plan, 1, null, PlatformUser::factory()->create());

    expect(SubscriptionInvoice::query()->count())->toBe(1);
});

it('refuses to give an unpriced plan without an end date', function (): void {
    $plan = SubscriptionPlan::factory()->create(['cycles' => cycles([1 => 0])]);
    $service = app(SubscriptionService::class);

    expect(fn () => $service->assign(Tenant::factory()->create(), $plan, 1, null, PlatformUser::factory()->create()))
        ->toThrow(ValidationException::class);
    expect(TenantSubscription::query()->count())->toBe(0);
});

it('moves the due date of the open invoice when the active period is extended', function (): void {
    $subscription = TenantSubscription::factory()->create();
    $invoice = app(SubscriptionInvoiceService::class)->issueRenewal($subscription);
    $until = $subscription->active_until->addDays(10);

    app(SubscriptionService::class)->extend($subscription, $until, PlatformUser::factory()->create());

    expect($invoice->refresh()->due_on->toDateString())->toBe($until->toDateString());
});

it('lets Platform set the subscription MDR and who bears it', function (): void {
    enableSubscriptionBilling();
    Filament::setCurrentPanel(Filament::getPanel('platform'));

    Livewire::actingAs(PlatformUser::factory()->create(), 'platform')
        ->test(PaymentFeeConfiguration::class)
        ->assertSee('Langganan SSB (SSB → Platform)')
        ->assertFormSet(['subscription.payer_mode' => 'receiver'])
        ->fillForm(['subscription.mdr_percent' => 0.5, 'subscription.payer_mode' => 'split'])
        ->call('save')
        ->assertHasNoFormErrors();

    $policy = PaymentFeePolicy::query()->where('purpose', PaymentFeePurpose::Subscription->value)->sole();
    expect($policy->estimated_mdr_basis_points)->toBe(50)
        ->and($policy->payer_share_basis_points)->toBe(5_000)
        ->and($policy->platform_fee_fixed_amount)->toBe(0);
});

it('hides the subscription fee settings in dedicated mode', function (): void {
    Filament::setCurrentPanel(Filament::getPanel('platform'));

    Livewire::actingAs(PlatformUser::factory()->create(), 'platform')
        ->test(PaymentFeeConfiguration::class)
        ->assertDontSee('Langganan SSB (SSB → Platform)')
        ->call('save')
        ->assertHasNoFormErrors();

    expect(PaymentFeePolicy::query()->where('purpose', 'subscription')->sole()->version)->toBe(1);
});
