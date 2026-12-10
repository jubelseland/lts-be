<?php

namespace App\Services;

use App\Enums\BtnPaymentEventProcessingStatus;
use App\Models\BtnPaymentEvent;
use App\Models\FinanceBill;
use App\Models\FinancePayment;
use App\Models\FinancePaymentAttempt;
use Illuminate\Support\Carbon;
use LogicException;

class BtnFinanceSettlementAdapter
{
    public function __construct(private readonly FinancePaymentPostingService $paymentPosting) {}

    public function settle(
        BtnPaymentEvent $event,
        FinanceBill $bill,
        FinancePaymentAttempt $attempt,
        int $amountCents,
    ): FinancePayment {
        if ($event->processing_status !== BtnPaymentEventProcessingStatus::Received->value
            || (string) $event->finance_bill_id !== (string) $bill->getKey()
            || (string) $event->finance_payment_attempt_id !== (string) $attempt->getKey()
            || BtnPaymentAmount::cents((string) $bill->amount_due) !== $amountCents
            || BtnPaymentAmount::cents((string) $attempt->amount) !== $amountCents
            || $attempt->status !== 'pending'
            || $attempt->provider !== 'btn_snap'
            || $attempt->payment()->exists()
            || $bill->payments()->exists()) {
            throw new LogicException('BTN payment does not match an unsettled Finance invoice and attempt.');
        }

        $paidAt = Carbon::parse($event->event_occurred_at ?? $event->created_at);

        return $this->paymentPosting->post(
            $bill,
            $attempt,
            BtnPaymentAmount::format($amountCents),
            '0.00',
            $paidAt,
            null,
        );
    }
}
