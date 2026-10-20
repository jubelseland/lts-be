<?php

namespace App\Services;

use App\Enums\BtnVaOperationStatus;
use App\Enums\BtnVirtualAccountStatus;
use App\Models\BtnVaOperation;
use App\Models\BtnVirtualAccount;
use App\Models\FinanceBill;
use App\Models\FinancePaymentAttempt;
use Illuminate\Support\Collection;

final class StudentBillPaymentStatus
{
    /**
     * @param  Collection<int, FinanceBill>  $bills
     * @return array<string, array<string, mixed>>
     */
    public function summaries(Collection $bills): array
    {
        if ($bills->isEmpty()) {
            return [];
        }

        $billIds = $bills->pluck('id')->all();
        $tenantIds = $bills->pluck('tenant_id')->unique()->all();

        $accountsByBill = BtnVirtualAccount::query()
            ->whereIn('tenant_id', $tenantIds)
            ->whereIn('finance_bill_id', $billIds)
            ->with('operations')
            ->get()
            ->groupBy('finance_bill_id');

        $operationsByBill = BtnVaOperation::query()
            ->whereIn('tenant_id', $tenantIds)
            ->whereIn('finance_bill_id', $billIds)
            ->whereIn('operation', ['create', 'update', 'delete'])
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->get()
            ->groupBy('finance_bill_id');

        $attemptsByBill = FinancePaymentAttempt::query()
            ->whereIn('tenant_id', $tenantIds)
            ->whereIn('finance_bill_id', $billIds)
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->get()
            ->groupBy('finance_bill_id');

        $summaries = [];
        foreach ($bills as $bill) {
            $billId = (string) $bill->getKey();
            $accounts = $accountsByBill->get($billId, collect());
            $operations = $operationsByBill->get($billId, collect());
            $latestOperation = $operations->first();
            $latestAttempt = $attemptsByBill->get($billId, collect())->first();
            $confirmedAccount = $bill->status === 'paid' || $bill->status === 'cancelled'
                ? null
                : $accounts->first(fn (BtnVirtualAccount $account): bool => $this->isConfirmed($account));

            $totalPaid = $bill->getAttribute('payments_sum_amount_paid');
            if ($totalPaid === null) {
                $totalPaid = $bill->payments()->sum('amount_paid');
            }

            $outstanding = max((float) $bill->amount_due - (float) $totalPaid, 0);
            $paymentStatus = $this->paymentStatus($bill, $outstanding, $confirmedAccount, $latestOperation);

            $summaries[$billId] = [
                'payment_status' => $paymentStatus,
                'payment_attempt_status' => $latestAttempt?->status,
                'latest_operation' => $latestOperation?->operation,
                'latest_operation_status' => $latestOperation?->status?->value,
                'provider_response_code' => $latestOperation?->status === BtnVaOperationStatus::Rejected
                    ? $latestOperation->response_code
                    : null,
                'provider_response_message' => $latestOperation?->status === BtnVaOperationStatus::Rejected
                    ? $latestOperation->response_message
                    : null,
                'virtual_account' => $confirmedAccount === null ? null : [
                    'bank' => 'BTN',
                    'number' => $confirmedAccount->virtual_account_no,
                    'name' => $confirmedAccount->virtual_account_name,
                    'status' => 'active',
                    'expires_at' => filled($confirmedAccount->expired_date) ? $confirmedAccount->expired_date : null,
                ],
            ];
        }

        return $summaries;
    }

    /** @return array<string, mixed> */
    public function statusFor(FinanceBill $bill): array
    {
        $bill->loadSum('payments', 'amount_paid');
        $summary = $this->summaries(collect([$bill]))[(string) $bill->getKey()];
        $totalPaid = (float) $bill->getAttribute('payments_sum_amount_paid');

        return [
            'invoice_id' => (string) $bill->getKey(),
            'invoice_number' => $bill->invoice_number,
            'invoice_status' => $bill->status,
            'amount' => number_format((float) $bill->amount_due, 2, '.', ''),
            'currency' => 'IDR',
            'total_paid' => number_format($totalPaid, 2, '.', ''),
            'outstanding_amount' => number_format(max((float) $bill->amount_due - $totalPaid, 0), 2, '.', ''),
            ...$summary,
        ];
    }

    private function isConfirmed(BtnVirtualAccount $account): bool
    {
        if ($account->status !== BtnVirtualAccountStatus::Active) {
            return false;
        }

        if ($account->operations->contains(fn (BtnVaOperation $operation): bool => $operation->operation === 'update'
            && in_array($operation->status, [BtnVaOperationStatus::Prepared, BtnVaOperationStatus::Sending, BtnVaOperationStatus::Unknown], true))) {
            return false;
        }

        return $account->operations->contains(fn (BtnVaOperation $operation): bool => in_array($operation->operation, ['create', 'update'], true)
            && (string) $operation->finance_bill_id === (string) $account->finance_bill_id
            && $operation->trx_id === $account->trx_id
            && in_array($operation->status, [BtnVaOperationStatus::Succeeded, BtnVaOperationStatus::Reconciled], true));
    }

    private function paymentStatus(
        FinanceBill $bill,
        float $outstanding,
        ?BtnVirtualAccount $confirmedAccount,
        ?BtnVaOperation $latestOperation,
    ): string {
        if ($bill->status === 'paid' || $outstanding <= 0) {
            return 'paid';
        }

        if ($confirmedAccount !== null) {
            return 'active';
        }

        if ($latestOperation instanceof BtnVaOperation
            && in_array($latestOperation->status, [BtnVaOperationStatus::Succeeded, BtnVaOperationStatus::Reconciled], true)
            && $latestOperation->virtualAccount !== null
            && (string) $latestOperation->virtualAccount->finance_bill_id !== (string) $bill->getKey()) {
            return 'not_started';
        }

        return match ($latestOperation?->status) {
            BtnVaOperationStatus::Prepared, BtnVaOperationStatus::Sending => 'processing',
            BtnVaOperationStatus::Unknown => 'unknown',
            BtnVaOperationStatus::Rejected => 'rejected',
            BtnVaOperationStatus::Succeeded, BtnVaOperationStatus::Reconciled => 'review_required',
            default => 'not_started',
        };
    }
}
