<?php

namespace App\Services;

use App\DTOs\VerifiedBtnPaymentNotification;
use App\Enums\BtnCredentialOwnerType;
use App\Enums\BtnPaymentEventProcessingStatus;
use App\Enums\BtnVaOperationStatus;
use App\Enums\BtnVirtualAccountStatus;
use App\Models\BtnPayerIdentity;
use App\Models\BtnPaymentEvent;
use App\Models\BtnVaInquiry;
use App\Models\BtnVaOperation;
use App\Models\BtnVirtualAccount;
use App\Models\FinanceBill;
use App\Models\FinancePaymentAttempt;
use App\Models\Student;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use InvalidArgumentException;
use Throwable;

class BtnPaymentEventProcessor
{
    public function __construct(
        private readonly BtnPaymentTransactionMatcher $matcher,
        private readonly BtnFinanceSettlementAdapter $settlementAdapter,
    ) {}

    public function process(VerifiedBtnPaymentNotification $notification): BtnPaymentEvent
    {
        $event = $this->persistVerifiedNotification($notification);
        if ($event->processing_status === BtnPaymentEventProcessingStatus::ConflictingDuplicate->value) {
            return $event;
        }

        return DB::transaction(function () use ($event, $notification): BtnPaymentEvent {
            $lockedEvent = BtnPaymentEvent::query()->whereKey($event->getKey())->lockForUpdate()->firstOrFail();
            if ($lockedEvent->processing_status !== BtnPaymentEventProcessingStatus::Received->value) {
                return $lockedEvent;
            }

            $match = $this->matcher->match($notification);
            if (! $match->isMatched()) {
                return $this->requireReconciliation($lockedEvent, $match->reasonCode);
            }

            $account = BtnVirtualAccount::query()->whereKey($match->account?->getKey())->lockForUpdate()->firstOrFail();
            $lockedEvent->forceFill([
                'tenant_id' => $account->tenant_id,
                'deployment_mode' => $account->deployment_mode,
                'deployment_mode_version' => $account->deployment_mode_version,
                'btn_va_lifecycle_account_id' => $account->getKey(),
                'finance_bill_id' => $account->finance_bill_id,
                'finance_payment_attempt_id' => $account->finance_payment_attempt_id,
            ])->save();
            $this->associateRecordedInquiry($lockedEvent, $account, $notification);

            if ($account->status !== BtnVirtualAccountStatus::Active) {
                return $this->requireReconciliation($lockedEvent, 'virtual_account_not_confirmed_active');
            }

            $confirmingOperation = BtnVaOperation::query()
                ->where('tenant_id', $account->tenant_id)
                ->where('btn_va_lifecycle_account_id', $account->getKey())
                ->where('finance_bill_id', $account->finance_bill_id)
                ->where('finance_payment_attempt_id', $account->finance_payment_attempt_id)
                ->whereIn('operation', ['create', 'update'])
                ->where('trx_id', $account->trx_id)
                ->lockForUpdate()
                ->first();

            if (! $confirmingOperation instanceof BtnVaOperation
                || ! in_array($confirmingOperation->status, [BtnVaOperationStatus::Succeeded, BtnVaOperationStatus::Reconciled], true)
                || ! $this->operationSnapshotMatches($account, $confirmingOperation)) {
                return $this->requireReconciliation($lockedEvent, 'create_operation_unconfirmed_or_snapshot_mismatch');
            }

            if ($account->finance_bill_id === null || $account->finance_payment_attempt_id === null) {
                return $this->requireReconciliation($lockedEvent, 'invoice_or_payment_attempt_missing');
            }

            $bill = FinanceBill::query()
                ->where('tenant_id', $account->tenant_id)
                ->whereKey($account->finance_bill_id)
                ->lockForUpdate()
                ->first();
            if (! $bill instanceof FinanceBill
                || (string) $bill->student_id !== (string) $account->payerIdentity?->payer_id
                || ! Student::query()->whereKey($bill->student_id)->where('tenant_id', $bill->tenant_id)->exists()) {
                return $this->requireReconciliation($lockedEvent, 'invoice_student_or_tenant_mismatch');
            }

            $payerIdentity = BtnPayerIdentity::query()->whereKey($account->btn_payer_identity_id)->lockForUpdate()->first();
            if (! $payerIdentity instanceof BtnPayerIdentity) {
                return $this->requireReconciliation($lockedEvent, 'payer_identity_missing');
            }
            if ($payerIdentity->payer_type !== 'student' || (string) $payerIdentity->payer_id !== (string) $bill->student_id) {
                return $this->requireReconciliation($lockedEvent, 'student_payer_identity_mismatch');
            }
            if ($payerIdentity->customer_no !== $account->customer_no) {
                return $this->requireReconciliation($lockedEvent, 'payer_customer_no_mismatch');
            }

            $attempt = FinancePaymentAttempt::query()
                ->where('tenant_id', $account->tenant_id)
                ->where('finance_bill_id', $bill->getKey())
                ->whereKey($account->finance_payment_attempt_id)
                ->lockForUpdate()
                ->first();
            if (! $attempt instanceof FinancePaymentAttempt
                || $attempt->provider !== 'btn_snap'
                || ! in_array($attempt->status, ['pending', 'failed'], true)
                || (string) $confirmingOperation->finance_payment_attempt_id !== (string) $attempt->getKey()
                || $attempt->payment()->exists()) {
                return $this->requireReconciliation($lockedEvent, 'payment_attempt_not_payable');
            }

            if ($bill->payments()->exists()
                || ! in_array($bill->status, ['issued', 'overdue'], true)
                || FinancePaymentAttempt::query()
                    ->where('tenant_id', $bill->tenant_id)
                    ->where('finance_bill_id', $bill->getKey())
                    ->where('status', 'pending')
                    ->whereKeyNot($attempt->getKey())
                    ->exists()) {
                return $this->requireReconciliation($lockedEvent, 'invoice_has_conflicting_payment_state');
            }

            $amountCents = BtnPaymentAmount::cents($notification->paidAmount);
            $invoiceCents = BtnPaymentAmount::cents((string) $bill->amount_due);
            $attemptCents = BtnPaymentAmount::cents((string) $attempt->amount);
            $accountCents = BtnPaymentAmount::cents((string) $account->total_amount);
            $totalCents = $notification->totalAmount === null ? $accountCents : BtnPaymentAmount::cents($notification->totalAmount);

            if ($notification->paidCurrency !== 'IDR'
                || ($notification->totalAmount !== null && $notification->totalCurrency !== 'IDR')
                || $amountCents === null
                || $invoiceCents === null
                || $attemptCents === null
                || $accountCents === null
                || $totalCents === null
                || $amountCents !== $invoiceCents
                || $amountCents !== $attemptCents
                || $amountCents !== $accountCents
                || $amountCents !== $totalCents) {
                return $this->requireReconciliation($lockedEvent, 'amount_or_currency_mismatch');
            }

            if ($notification->trxDateTime !== null && $lockedEvent->event_occurred_at === null) {
                return $this->requireReconciliation($lockedEvent, 'event_timestamp_invalid');
            }

            $lockedEvent->forceFill([
                'processing_status' => BtnPaymentEventProcessingStatus::Received->value,
                'reconciliation_status' => null,
                'error_code' => null,
            ])->save();

            if ($attempt->status === 'failed') {
                $attempt->update(['status' => 'pending']);
                Log::warning('BTN callback is reconciling a failed attempt backed by a confirmed active VA.', [
                    'event_id' => $lockedEvent->getKey(),
                    'va_id' => $account->getKey(),
                    'bill_id' => $bill->getKey(),
                    'payment_attempt_id' => $attempt->getKey(),
                    'trx_id' => $account->trx_id,
                    'paid_amount' => $notification->paidAmount,
                ]);
            }

            $payment = $this->settlementAdapter->settle($lockedEvent, $bill, $attempt, $amountCents);
            app(SsbWorkflowNotificationService::class)->studentBillPaidByBank((string) $payment->getKey());
            $account->forceFill(['status' => BtnVirtualAccountStatus::Inactive])->save();
            $lockedEvent->forceFill([
                'finance_payment_id' => $payment->getKey(),
                'processing_status' => BtnPaymentEventProcessingStatus::Processed->value,
                'reconciliation_status' => null,
                'processed_at' => now(),
                'error_code' => null,
            ])->save();

            Log::info('BTN callback payment settled; local VA marked inactive.', [
                'event_id' => $lockedEvent->getKey(),
                'va_id' => $account->getKey(),
                'bill_id' => $bill->getKey(),
                'payment_attempt_id' => $attempt->getKey(),
            ]);

            return $lockedEvent;
        }, 3);
    }

    private function persistVerifiedNotification(VerifiedBtnPaymentNotification $notification): BtnPaymentEvent
    {
        $merchantType = BtnCredentialOwnerType::tryFrom($notification->merchantOwnerType);
        if ($merchantType === null || $merchantType === BtnCredentialOwnerType::Unconfigured
            || $notification->merchantOwnerKey === ''
            || $notification->paymentRequestId === ''
            || $notification->normalizedPartnerServiceId() === ''
            || $notification->normalizedVirtualAccountNo() === '') {
            throw new InvalidArgumentException('Verified BTN notification lacks a stable merchant or event identifier.');
        }

        $paidCents = BtnPaymentAmount::cents($notification->paidAmount);
        $totalCents = BtnPaymentAmount::cents($notification->totalAmount);
        $eventOccurredAt = null;
        if ($notification->trxDateTime !== null) {
            try {
                $eventOccurredAt = Carbon::parse($notification->trxDateTime);
            } catch (Throwable) {
                $eventOccurredAt = null;
            }
        }

        $safeMetadata = array_filter([
            'channelCode' => $notification->channelCode,
            'sourceBankCode' => $notification->sourceBankCode,
            'flagAdvise' => $notification->flagAdvise,
        ], fn (?string $value): bool => $value !== null);
        $now = now();
        $eventKey = $notification->eventKey();
        $fingerprint = $notification->notificationFingerprint();

        DB::transaction(function () use ($notification, $paidCents, $totalCents, $eventOccurredAt, $safeMetadata, $now, $eventKey, $fingerprint): void {
            $inserted = DB::table('btn_payment_events')->insertOrIgnore([
                'id' => (string) Str::uuid(),
                'provider' => 'btn',
                'merchant_owner_type' => $notification->merchantOwnerType,
                'merchant_owner_key' => $notification->merchantOwnerKey,
                'partner_service_id' => $notification->normalizedPartnerServiceId(),
                'customer_no' => $notification->normalizedCustomerNo(),
                'virtual_account_no' => $notification->normalizedVirtualAccountNo(),
                'trx_id' => $notification->trxId,
                'payment_request_id' => $notification->paymentRequestId,
                'reference_no' => $notification->referenceNo,
                'journal_num' => $notification->journalNum,
                'paid_amount' => $paidCents === null ? null : BtnPaymentAmount::format($paidCents),
                'paid_amount_value' => $notification->paidAmount,
                'paid_currency' => $notification->paidCurrency,
                'total_amount' => $totalCents === null ? null : BtnPaymentAmount::format($totalCents),
                'total_amount_value' => $notification->totalAmount,
                'total_currency' => $notification->totalCurrency,
                'event_occurred_at' => $eventOccurredAt,
                'event_time_value' => $notification->trxDateTime,
                'event_key' => $eventKey,
                'notification_fingerprint' => $fingerprint,
                'verification_status' => 'verified',
                'processing_status' => BtnPaymentEventProcessingStatus::Received->value,
                'correlation_id' => (string) Str::uuid(),
                'safe_callback_metadata' => json_encode($safeMetadata, JSON_THROW_ON_ERROR),
                'created_at' => $now,
                'updated_at' => $now,
            ]);

            $event = BtnPaymentEvent::query()->where('event_key', $eventKey)->lockForUpdate()->firstOrFail();
            if ($event->notification_fingerprint !== $fingerprint) {
                $alreadyConflicting = $event->processing_status === BtnPaymentEventProcessingStatus::ConflictingDuplicate->value;
                $metadata = $event->safe_callback_metadata ?? [];
                $event->forceFill([
                    'processing_status' => BtnPaymentEventProcessingStatus::ConflictingDuplicate->value,
                    'reconciliation_status' => 'conflicting_duplicate',
                    'error_code' => 'payment_request_id_payload_conflict',
                    'safe_callback_metadata' => [...$metadata, 'conflicting_notification_fingerprint' => $fingerprint],
                ])->save();

                if (! $alreadyConflicting) {
                    app(PlatformWorkflowNotificationService::class)->btnPaymentNeedsReconciliation((string) $event->getKey());
                }
            } elseif ($inserted === 0) {
                $metadata = $event->safe_callback_metadata ?? [];
                $metadata['duplicate_notification_count'] = ((int) ($metadata['duplicate_notification_count'] ?? 0)) + 1;
                $event->forceFill(['safe_callback_metadata' => $metadata])->save();
            }
        });

        return BtnPaymentEvent::query()->where('event_key', $eventKey)->firstOrFail();
    }

    private function requireReconciliation(BtnPaymentEvent $event, string $reason): BtnPaymentEvent
    {
        $alreadyHeld = $event->processing_status === BtnPaymentEventProcessingStatus::ReconciliationRequired->value;

        $event->forceFill([
            'processing_status' => BtnPaymentEventProcessingStatus::ReconciliationRequired->value,
            'reconciliation_status' => $reason,
            'error_code' => $reason,
        ])->save();

        if (! $alreadyHeld) {
            app(PlatformWorkflowNotificationService::class)->btnPaymentNeedsReconciliation((string) $event->getKey());
        }

        return $event;
    }

    private function associateRecordedInquiry(
        BtnPaymentEvent $event,
        BtnVirtualAccount $account,
        VerifiedBtnPaymentNotification $notification,
    ): void {
        $inquiry = BtnVaInquiry::query()
            ->where('tenant_id', $account->tenant_id)
            ->where('btn_va_lifecycle_account_id', $account->getKey())
            ->where('finance_bill_id', $account->finance_bill_id)
            ->where('finance_payment_attempt_id', $account->finance_payment_attempt_id)
            ->where('merchant_owner_type', $notification->merchantOwnerType)
            ->where('merchant_owner_key', $notification->merchantOwnerKey)
            ->where('partner_service_id', $notification->normalizedPartnerServiceId())
            ->where('customer_no', $notification->normalizedCustomerNo())
            ->where('virtual_account_no', $notification->normalizedVirtualAccountNo())
            ->where('trx_id', $account->trx_id)
            ->where('inquiry_request_id', $notification->paymentRequestId)
            ->lockForUpdate()
            ->first();

        if (! $inquiry instanceof BtnVaInquiry
            || ($inquiry->payment_request_id !== null && $inquiry->payment_request_id !== $notification->paymentRequestId)
            || ($inquiry->btn_payment_event_id !== null && (string) $inquiry->btn_payment_event_id !== (string) $event->getKey())) {
            return;
        }

        $inquiry->forceFill([
            'payment_request_id' => $notification->paymentRequestId,
            'btn_payment_event_id' => $event->getKey(),
        ])->save();
    }

    private function operationSnapshotMatches(BtnVirtualAccount $account, BtnVaOperation $operation): bool
    {
        return (string) $operation->tenant_id === (string) $account->tenant_id
            && (string) $operation->finance_bill_id === (string) $account->finance_bill_id
            && (string) $operation->finance_payment_attempt_id === (string) $account->finance_payment_attempt_id
            && $operation->deployment_mode === $account->deployment_mode
            && $operation->deployment_mode_version === $account->deployment_mode_version
            && $operation->merchant_owner_type === $account->merchant_owner_type
            && $operation->merchant_owner_tenant_id === $account->merchant_owner_tenant_id
            && $operation->merchant_owner_key === $account->merchant_owner_key
            && $operation->recipient_route === $account->recipient_route
            && $operation->destination_version === $account->destination_version;
    }
}
