<?php

namespace App\Services;

use App\DTOs\PaymentFeeBreakdown;
use App\Enums\PaymentFeePurpose;
use App\Enums\PlatformFeeMode;
use App\Enums\SubscriptionInvoiceStatus;
use App\Enums\SubscriptionInvoiceType;
use App\Models\PlatformSetting;
use App\Models\SubscriptionInvoice;
use App\Models\SubscriptionPlan;
use App\Models\TenantSubscription;
use App\Support\RupiahFormatter;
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

            [$plan, $months, $price] = $this->nextPeriod($locked);

            return $this->create($locked, SubscriptionInvoiceType::Renewal, $plan, $months, $price);
        });
    }

    /**
     * Bill a new plan at its full price. The unpaid renewal makes way for it; a payment that is being
     * verified has to be reviewed first.
     */
    public function issueUpgrade(TenantSubscription $subscription, SubscriptionPlan $plan, int $months): SubscriptionInvoice
    {
        return DB::transaction(function () use ($subscription, $plan, $months): SubscriptionInvoice {
            $unsettled = $this->unsettled($subscription, lock: true);

            if ($unsettled?->status === SubscriptionInvoiceStatus::PendingVerification) {
                throw ValidationException::withMessages(['plan_id' => 'Masih ada bukti pembayaran yang menunggu verifikasi. Tunggu sampai selesai diperiksa.']);
            }

            if ($unsettled !== null) {
                $this->cancel($unsettled);
            }

            $locked = TenantSubscription::query()->whereKey($subscription->getKey())->lockForUpdate()->firstOrFail();

            return $this->create($locked, SubscriptionInvoiceType::Upgrade, $plan, $months, $plan->price($months));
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

        if ($this->nextPeriod($subscription)[2] < 1) {
            return null;
        }

        return $this->issueRenewal($subscription);
    }

    /** Whether the SSB has something it can pay: an unpaid bill, or a next period with a price. */
    public function canBill(TenantSubscription $subscription): bool
    {
        return $this->unsettled($subscription) !== null || $this->nextPeriod($subscription)[2] > 0;
    }

    /** What a bill of this price costs with the QRIS fee Platform has configured now. */
    public function quote(int $price): PaymentFeeBreakdown
    {
        $policy = $this->policies->resolve(PaymentFeePurpose::Subscription);

        return $this->calculator->calculate(
            principalAmount: $price,
            platformFeeMode: PlatformFeeMode::Fixed,
            platformFeeConfiguredValue: 0,
            mdrBasisPoints: $policy->estimated_mdr_basis_points,
            payerShareBasisPoints: $policy->payer_share_basis_points,
        );
    }

    /** The line under a price when the SSB carries part of the QRIS fee, null when it pays the price alone. */
    public function feeNote(int $price): ?string
    {
        if ($price < 1) {
            return null;
        }

        $quote = $this->quote($price);

        return $quote->payerFeeAmount > 0
            ? '+ biaya QRIS ' . RupiahFormatter::format($quote->payerFeeAmount) . ', total transfer ' . RupiahFormatter::format($quote->grossAmount)
            : null;
    }

    /**
     * Bring unpaid bills in line with the configured QRIS fee. A bill whose total changes is replaced, so
     * a proof of the old amount is refused. Bills being verified or already paid keep their figures.
     */
    public function repriceOpen(): void
    {
        $ids = SubscriptionInvoice::query()->where('status', SubscriptionInvoiceStatus::Open)->pluck('id');

        foreach ($ids as $id) {
            DB::transaction(function () use ($id): void {
                $invoice = SubscriptionInvoice::query()->whereKey($id)->lockForUpdate()->firstOrFail();

                if ($invoice->status !== SubscriptionInvoiceStatus::Open) {
                    return;
                }

                $quote = $this->quote($invoice->price_amount);
                $figures = $this->feeFigures($quote);

                if ($quote->grossAmount === $invoice->total_amount) {
                    $invoice->update($figures);

                    return;
                }

                $replacement = $invoice->replicate()->fill([...$figures, 'number' => $this->number()]);
                $this->cancel($invoice);
                $replacement->save();
            });
        }
    }

    /** @return array<string, int> */
    private function feeFigures(PaymentFeeBreakdown $quote): array
    {
        return [
            'mdr_basis_points' => $quote->mdrBasisPoints,
            'payer_share_basis_points' => $quote->payerShareBasisPoints,
            'payer_fee_amount' => $quote->payerFeeAmount,
            'total_amount' => $quote->grossAmount,
        ];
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
        int $months,
        int $price,
    ): SubscriptionInvoice {
        if ($price < 1) {
            throw ValidationException::withMessages(['plan_id' => 'Paket ini belum berharga, tagihan tidak bisa diterbitkan.']);
        }

        $quote = $this->quote($price);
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
            'month_count' => $months,
            'price_amount' => $price,
            ...$this->feeFigures($quote),
            'due_on' => $dueOn,
        ]);
    }

    private function reminderDays(): int
    {
        return (int) PlatformSetting::query()->whereKey(1)->value('subscription_reminder_days');
    }

    /**
     * Plan, month count and price of the period after the current one, honouring a scheduled change.
     *
     * @return array{SubscriptionPlan, int, int}
     */
    private function nextPeriod(TenantSubscription $subscription): array
    {
        $plan = $subscription->nextPlan ?? $subscription->paidPlan();
        $months = $subscription->next_month_count ?? $subscription->paidMonthCount();

        return [$plan, $months, $plan->price($months)];
    }

    private function number(): string
    {
        do {
            $number = 'INV-SUB-' . $this->subscriptions->today()->format('Ym') . '-' . Str::upper(Str::random(6));
        } while (SubscriptionInvoice::query()->where('number', $number)->exists());

        return $number;
    }
}
