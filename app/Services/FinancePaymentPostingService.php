<?php

namespace App\Services;

use App\Jobs\IssueFinanceBillReceipt;
use App\Models\FinanceBill;
use App\Models\FinanceBillReceipt;
use App\Models\FinancePayment;
use App\Models\FinancePaymentAttempt;
use Carbon\CarbonInterface;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use LogicException;

final class FinancePaymentPostingService
{
    public function post(
        FinanceBill $bill,
        FinancePaymentAttempt $attempt,
        string $amount,
        string $feeAmount,
        Carbon $paidAt,
        ?Carbon $settledAt,
    ): FinancePayment {
        if (DB::transactionLevel() < 1) {
            throw new LogicException('Finance payment posting must run inside the caller transaction.');
        }

        if ((string) $bill->tenant_id !== (string) $attempt->tenant_id
            || (string) $bill->getKey() !== (string) $attempt->finance_bill_id
            || BtnPaymentAmount::cents($amount) === null
            || BtnPaymentAmount::cents($amount) <= 0
            || BtnPaymentAmount::cents($feeAmount) === null
            || $attempt->payment()->exists()) {
            throw new LogicException('Finance payment attempt is not available for posting.');
        }

        $attemptCreatedAt = $attempt->getAttribute('created_at');
        if ($attemptCreatedAt instanceof CarbonInterface && $paidAt->lessThan($attemptCreatedAt)) {
            $paidAt = now();
        }

        $payment = FinancePayment::query()->create([
            'tenant_id' => $bill->tenant_id,
            'finance_bill_id' => $bill->getKey(),
            'payment_attempt_id' => $attempt->getKey(),
            'amount_paid' => $amount,
            'fee_amount' => $feeAmount,
            'paid_at' => $paidAt,
            'settled_at' => $settledAt,
            'deployment_mode' => $attempt->deployment_mode,
            'deployment_mode_version' => $attempt->deployment_mode_version,
            'merchant_owner_type' => $attempt->merchant_owner_type,
            'merchant_owner_tenant_id' => $attempt->merchant_owner_tenant_id,
            'merchant_owner_key' => $attempt->merchant_owner_key,
            'recipient_route' => $attempt->recipient_route,
            'destination_version' => $attempt->destination_version,
        ]);

        $attempt->update(['status' => 'paid']);

        $dueCents = BtnPaymentAmount::cents((string) $bill->amount_due);
        $paidCents = 0;
        foreach (FinancePayment::query()->where('finance_bill_id', $bill->getKey())->pluck('amount_paid') as $existingAmount) {
            $existingCents = BtnPaymentAmount::cents((string) $existingAmount);
            if ($existingCents === null || $paidCents > PHP_INT_MAX - $existingCents) {
                throw new LogicException('Finance payment total cannot be represented as exact cents.');
            }
            $paidCents += $existingCents;
        }
        if ($dueCents === null) {
            throw new LogicException('Finance bill amount cannot be represented as exact cents.');
        }

        $bill->update([
            'status' => $paidCents >= $dueCents ? 'paid' : 'partially_paid',
        ]);

        if ($bill->status === 'paid') {
            FinanceBillReceipt::issueFor($bill);
            IssueFinanceBillReceipt::dispatch((string) $bill->getKey())->afterCommit();
        }

        return $payment;
    }
}
