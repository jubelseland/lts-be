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
use Illuminate\Database\Eloquent\Builder;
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

            return $this->create($locked, SubscriptionInvoiceType::Renewal, $plan, $cycle, $months, $price);
        });
    }

    /**
     * Bill a new plan at its full price. The unpaid renewal makes way for it; a payment that is being
     * verified has to be reviewed first.
     */
    public function issueUpgrade(TenantSubscription $subscription, SubscriptionPlan $plan, BillingCycle $cycle, int $monthCount): SubscriptionInvoice
    {
        return DB::transaction(function () use ($subscription, $plan, $cycle, $monthCount): SubscriptionInvoice {
            $unsettled = $this->unsettled($subscription, lock: true);

            if ($unsettled?->status === SubscriptionInvoiceStatus::PendingVerification) {
                throw ValidationException::withMessages(['plan_id' => 'Masih ada bukti pembayaran yang menunggu verifikasi. Tunggu sampai selesai diperiksa.']);
            }

            if ($unsettled !== null) {
                $this->cancel($unsettled);
            }

            $locked = TenantSubscription::query()->whereKey($subscription->getKey())->lockForUpdate()->firstOrFail();
            $months = $cycle->months($monthCount);

            return $this->create($locked, SubscriptionInvoiceType::Upgrade, $plan, $cycle, $months, $plan->price($cycle, $months));
        });
    }

    /** Withdraw an unpaid upgrade, which brings the renewal back when it is due. */
    public function cancelUpgrade(SubscriptionInvoice $invoice): void
    {
        DB::transaction(function () use ($invoice): void {
            $locked = SubscriptionInvoice::query()->whereKey($invoice->getKey())->lockForUpdate()->firstOrFail();

            if ($locked->type !== SubscriptionInvoiceType::Upgrade || $locked->status !== SubscriptionInvoiceStatus::Open) {
                throw ValidationException::withMessages(['invoice' => 'Hanya tagihan upgrade yang belum dibayar yang bisa dibatalkan.']);
            }

            $this->cancel($locked);
            $this->issueRenewalIfDue($locked->subscription);
        });
    }

    /** Replace the unpaid invoice with one for what is now scheduled. A payment being verified stays. */
    public function reissueOpen(TenantSubscription $subscription): ?SubscriptionInvoice
    {
        return DB::transaction(function () use ($subscription): ?SubscriptionInvoice {
            $unsettled = $this->unsettled($subscription, lock: true);

            if ($unsettled?->status === SubscriptionInvoiceStatus::PendingVerification) {
                return $unsettled;
            }

            if ($unsettled !== null) {
                $this->cancel($unsettled);
            }

            return $this->issueRenewalIfDue($subscription);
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

    /** Whether the SSB has something it can pay: an unpaid bill, or a next period with a price. */
    public function canBill(TenantSubscription $subscription): bool
    {
        return $this->unsettled($subscription) !== null || $this->nextPeriod($subscription)[3] > 0;
    }

    private function unsettled(TenantSubscription $subscription, bool $lock = false): ?SubscriptionInvoice
    {
        return SubscriptionInvoice::query()
            ->unsettled()
            ->where('tenant_id', $subscription->tenant_id)
            ->when($lock, fn (Builder $query): Builder => $query->lockForUpdate())
            ->first();
    }

    private function cancel(SubscriptionInvoice $invoice): void
    {
        $invoice->update(['status' => SubscriptionInvoiceStatus::Cancelled, 'cancelled_at' => now()]);
    }

    private function create(
        TenantSubscription $subscription,
        SubscriptionInvoiceType $type,
        SubscriptionPlan $plan,
        BillingCycle $cycle,
        int $months,
        int $price,
    ): SubscriptionInvoice {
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
        $today = $this->subscriptions->today();
        $activeUntil = $subscription->active_until;
        // A renewal is due when the period ends; an upgrade can be paid at once, never with a past date.
        $dueOn = $type === SubscriptionInvoiceType::Upgrade && $activeUntil?->toDateString() < $today->toDateString()
            ? $today
            : $activeUntil ?? $today;

        return SubscriptionInvoice::query()->create([
            'number' => $this->number(),
            'tenant_id' => $subscription->tenant_id,
            'subscription_id' => $subscription->getKey(),
            'plan_id' => $plan->getKey(),
            'type' => $type,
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
            'due_on' => $dueOn,
        ]);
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
