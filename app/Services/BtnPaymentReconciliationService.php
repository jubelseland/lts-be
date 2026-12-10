<?php

namespace App\Services;

use App\Enums\BtnPaymentEventProcessingStatus;
use App\Enums\BtnVaOperationStatus;
use App\Models\BtnPaymentEvent;
use App\Models\BtnVaOperation;
use App\Models\FinanceBill;
use App\Models\FinancePayment;
use Illuminate\Support\Facades\DB;

class BtnPaymentReconciliationService
{
    /** @return array<string, int> */
    public function scan(): array
    {
        $events = BtnPaymentEvent::query()->get();
        $operations = BtnVaOperation::query()->get();

        $eventCases = [
            'unprocessed_payment_events' => 0,
            'unmatched_payment_events' => 0,
            'duplicate_payment_events' => 0,
            'duplicate_notification_deliveries' => 0,
            'amount_mismatch_events' => 0,
            'merchant_mismatch_events' => 0,
            'invoice_mismatch_events' => 0,
            'processed_events_missing_finance_payment' => 0,
        ];

        foreach ($events as $event) {
            $metadata = is_array($event->safe_callback_metadata) ? $event->safe_callback_metadata : [];
            $eventCases['duplicate_notification_deliveries'] += max(0, (int) ($metadata['duplicate_notification_count'] ?? 0));
            if ($event->processing_status === BtnPaymentEventProcessingStatus::Received->value) {
                $eventCases['unprocessed_payment_events']++;
            }
            if ($event->processing_status === BtnPaymentEventProcessingStatus::ConflictingDuplicate->value) {
                $eventCases['duplicate_payment_events']++;
            }
            if ($event->processing_status === BtnPaymentEventProcessingStatus::ReconciliationRequired->value) {
                $eventCases['unmatched_payment_events']++;
            }
            if ($event->error_code === 'amount_or_currency_mismatch') {
                $eventCases['amount_mismatch_events']++;
            }
            if ($event->error_code === 'merchant_snapshot_mismatch') {
                $eventCases['merchant_mismatch_events']++;
            }
            if (in_array($event->error_code, [
                'invoice_student_or_tenant_mismatch',
                'student_payer_identity_mismatch',
                'payment_attempt_not_payable',
                'invoice_has_conflicting_payment_state',
            ], true)) {
                $eventCases['invoice_mismatch_events']++;
            }
            if ($event->processing_status === BtnPaymentEventProcessingStatus::Processed->value
                && ($event->finance_payment_id === null || ! $event->financePayment()->exists())) {
                $eventCases['processed_events_missing_finance_payment']++;
            }
        }

        $operationCases = [
            'unknown_create_operations' => 0,
            'unknown_update_operations' => 0,
            'unknown_status_operations' => 0,
            'bank_status_finance_observation_mismatches' => 0,
            'unmapped_bank_status_flags' => 0,
        ];

        foreach ($operations as $operation) {
            if ($operation->status === BtnVaOperationStatus::Unknown) {
                $key = match ($operation->operation) {
                    'create' => 'unknown_create_operations',
                    'update' => 'unknown_update_operations',
                    'status' => 'unknown_status_operations',
                    default => null,
                };
                if ($key !== null) {
                    $operationCases[$key]++;
                }
            }

            if ($operation->operation === 'status'
                && $operation->status === BtnVaOperationStatus::Succeeded
                && is_array($operation->response_payload_encrypted)) {
                $data = $operation->response_payload_encrypted['virtualAccountData'] ?? null;
                if (is_array($data) && is_string($data['paymentFlagStatus'] ?? null)) {
                    $bill = FinanceBill::query()
                        ->where('tenant_id', $operation->tenant_id)
                        ->whereKey($operation->finance_bill_id)
                        ->first();
                    if ($bill instanceof FinanceBill) {
                        $billAmountCents = BtnPaymentAmount::cents((string) $bill->amount_due);
                        $paidAmountCents = BtnPaymentAmount::cents((string) $bill->payments()->sum('amount_paid'));
                        $isFinancePaid = $bill->status === 'paid'
                            || ($billAmountCents !== null && $paidAmountCents !== null && $paidAmountCents >= $billAmountCents);
                        if ($data['paymentFlagStatus'] === '01' && $isFinancePaid) {
                            $operationCases['bank_status_finance_observation_mismatches']++;
                        } elseif ($data['paymentFlagStatus'] !== '01') {
                            $operationCases['unmapped_bank_status_flags']++;
                        }
                    }
                }
            }
        }

        return [
            ...$operationCases,
            ...$eventCases,
            'same_visible_va_multiple_invoice_contexts' => DB::query()
                ->fromSub(
                    DB::table('btn_va_lifecycle_accounts')
                        ->whereNotNull('finance_bill_id')
                        ->select('virtual_account_no')
                        ->groupBy('virtual_account_no')
                        ->havingRaw('COUNT(DISTINCT finance_bill_id) > 1'),
                    'duplicate_va_invoice_contexts',
                )
                ->count(),
            'btn_payments_without_settlement_confirmation' => FinancePayment::query()
                ->whereNull('settled_at')
                ->whereHas('paymentAttempt', fn ($query) => $query->where('provider', 'btn_snap'))
                ->count(),
        ];
    }
}
