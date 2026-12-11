<?php

namespace App\Services;

use App\Enums\BillingCycle;
use App\Enums\PaymentFeePurpose;
use App\Enums\PlatformFeeMode;
use App\Enums\SubscriptionInvoiceStatus;
use App\Enums\SubscriptionInvoiceType;
use App\Models\PlatformSetting;
use App\Models\SubscriptionInvoice;
use App\Models\SubscriptionPlan;
use App\Models\TenantSubscription;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

final class SubscriptionInvoiceService
{
    public function __construct(
        private readonly SubscriptionService $subscriptions,
        private readonly PaymentFeePolicyResolver $policies,
        private readonly PaymentFeeCalculator $calculator,
    ) {}

    /**
     * Bill the next period. Returns the unsettled invoice of the SSB when there already is one, so it
     * is safe to call repeatedly.
     */
    public function issueRenewal(TenantSubscription $subscription): SubscriptionInvoice
    {
        return DB::transaction(function () use ($subscription): SubscriptionInvoice {
            $locked = TenantSubscription::query()->whereKey($subscription->getKey())->lockForUpdate()->firstOrFail();
            $unsettled = $this->unsettled($locked);

            if ($unsettled !== null) {
                return $unsettled;
            }

            [$plan, $cycle, $months, $price] = $this->nextPeriod($locked);

            if ($price < 1) {
                throw ValidationException::withMessages(['plan_id' => 'Paket ini belum berharga, tagihan tidak bisa diterbitkan.']);
            }

            $policy = $this->policies->resolve(PaymentFeePurpose::Subscription);
            $fee = $this->calculator->calculate(
                principalAmount: $price,
                platformFeeMode: PlatformFeeMode::Fixed,
                platformFeeConfiguredValue: 0,
                mdrBasisPoints: $policy->estimated_mdr_basis_points,
                payerShareBasisPoints: $policy->payer_share_basis_points,
            );

            return SubscriptionInvoice::query()->create([
                'number' => $this->number(),
                'tenant_id' => $locked->tenant_id,
                'subscription_id' => $locked->getKey(),
                'plan_id' => $plan->getKey(),
                'type' => SubscriptionInvoiceType::Renewal,
                'status' => SubscriptionInvoiceStatus::Open,
                'plan_name' => $plan->name,
                'plan_features' => $plan->features,
                'billing_cycle' => $cycle,
                'month_count' => $months,
                'price_amount' => $price,
                'mdr_basis_points' => $fee->mdrBasisPoints,
                'payer_share_basis_points' => $fee->payerShareBasisPoints,
                'payer_fee_amount' => $fee->payerFeeAmount,
                'total_amount' => $fee->grossAmount,
                'due_on' => $locked->active_until ?? $this->subscriptions->today(),
            ]);
        });
    }

    /**
     * Issue the renewal once the active period is inside the reminder window, or at once when there is
     * no active period. A plan without a price is not billed.
     */
    public function issueRenewalIfDue(TenantSubscription $subscription): ?SubscriptionInvoice
    {
        $unsettled = $this->unsettled($subscription);

        if ($unsettled !== null) {
            return $unsettled;
        }

        if ($subscription->active_until !== null) {
            $windowStart = $subscription->active_until->subDays($this->reminderDays());

            if ($this->subscriptions->today()->toDateString() < $windowStart->toDateString()) {
                return null;
            }
        }

        if ($this->nextPeriod($subscription)[3] < 1) {
            return null;
        }

        return $this->issueRenewal($subscription);
    }

    private function unsettled(TenantSubscription $subscription): ?SubscriptionInvoice
    {
        return SubscriptionInvoice::query()->unsettled()->where('tenant_id', $subscription->tenant_id)->first();
    }

    private function reminderDays(): int
    {
        return (int) PlatformSetting::query()->whereKey(1)->value('subscription_reminder_days');
    }

    /**
     * Plan, cycle, month count and price of the period after the current one, honouring a scheduled change.
     *
     * @return array{SubscriptionPlan, BillingCycle, int, int}
     */
    private function nextPeriod(TenantSubscription $subscription): array
    {
        $plan = $subscription->nextPlan ?? $subscription->plan;
        $cycle = $subscription->next_billing_cycle ?? $subscription->billing_cycle;
        $months = $cycle->months(
            $subscription->next_month_count ?? ($cycle === $subscription->billing_cycle ? $subscription->month_count : 1),
        );

        return [$plan, $cycle, $months, $plan->price($cycle, $months)];
    }

    private function number(): string
    {
        do {
            $number = 'INV-SUB-' . $this->subscriptions->today()->format('Ym') . '-' . Str::upper(Str::random(6));
        } while (SubscriptionInvoice::query()->where('number', $number)->exists());

        return $number;
    }
}
