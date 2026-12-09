<?php

namespace App\Services;

use App\DTOs\CompetitionPaymentQuote;
use App\Enums\CompetitionPaymentStatus;
use App\Enums\PaymentFeePurpose;
use App\Models\CompetitionInvoice;
use App\Models\CompetitionPayment;
use Illuminate\Validation\ValidationException;

class CompetitionPaymentFeeQuoter
{
    public function __construct(
        private readonly PaymentFeePolicyResolver $policies,
        private readonly PaymentFeeCalculator $calculator,
    ) {}

    public function quote(int $principalAmount): CompetitionPaymentQuote
    {
        $policy = $this->policies->resolve(PaymentFeePurpose::Competition);

        return new CompetitionPaymentQuote($policy, $this->calculator->calculateForPolicy($principalAmount, $policy));
    }

    public function quoteOutstanding(CompetitionInvoice $invoice): ?CompetitionPaymentQuote
    {
        $paid = (int) $invoice->payments()
            ->where('status', CompetitionPaymentStatus::Verified)
            ->whereNull('voided_at')
            ->sum('amount');
        $outstanding = (int) $invoice->amount - $paid;

        return $outstanding > 0 ? $this->quote($outstanding) : null;
    }

    /**
     * Quote for display only: an unusable policy must not block the payment form.
     */
    public function tryQuote(int $principalAmount): ?CompetitionPaymentQuote
    {
        if ($principalAmount < 1) {
            return null;
        }

        try {
            return $this->quote($principalAmount);
        } catch (ValidationException) {
            return null;
        }
    }

    public function totalToTransfer(CompetitionPayment $payment): int
    {
        return (int) $payment->amount + (int) $payment->payer_fee_amount;
    }
}
