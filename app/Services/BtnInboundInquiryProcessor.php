<?php

namespace App\Services;

use App\DTOs\VerifiedBtnInboundMerchant;
use App\Enums\BtnVirtualAccountStatus;
use App\Models\BtnVaInquiry;
use App\Models\BtnVirtualAccount;
use App\Models\FinanceBill;
use App\Models\FinancePaymentAttempt;
use Illuminate\Support\Collection;
use stdClass;

final class BtnInboundInquiryProcessor
{
    /**
     * @param  array<string, mixed>  $inquiry
     * @return array<string, mixed>|null
     */
    public function process(VerifiedBtnInboundMerchant $merchant, array $inquiry): ?array
    {
        $partnerServiceId = $this->normalizePartnerServiceId((string) $inquiry['partnerServiceId']);
        if ($partnerServiceId !== $this->normalizePartnerServiceId($merchant->partnerServiceId)) {
            return null;
        }

        $accounts = BtnVirtualAccount::query()
            ->with(['financeBill.payments', 'payerIdentity'])
            ->where('partner_service_id', $partnerServiceId)
            ->where('virtual_account_no', trim((string) $inquiry['virtualAccountNo']))
            ->where('customer_no', trim((string) $inquiry['customerNo']))
            ->where('merchant_owner_type', $merchant->merchantOwnerType)
            ->where('merchant_owner_key', $merchant->merchantOwnerKey)
            ->get();

        /** @var Collection<int, BtnVirtualAccount> $payable */
        $payable = $accounts->filter(function (BtnVirtualAccount $account): bool {
            $bill = $account->financeBill;
            $attempt = FinancePaymentAttempt::query()
                ->where('tenant_id', $account->tenant_id)
                ->where('finance_bill_id', $account->finance_bill_id)
                ->whereKey($account->finance_payment_attempt_id)
                ->where('provider', 'btn_snap')
                ->where('status', 'pending')
                ->first();
            $billAmount = $bill instanceof FinanceBill ? BtnPaymentAmount::cents((string) $bill->amount_due) : null;
            $accountAmount = BtnPaymentAmount::cents((string) $account->total_amount);
            $attemptAmount = $attempt instanceof FinancePaymentAttempt ? BtnPaymentAmount::cents((string) $attempt->amount) : null;

            return $account->status === BtnVirtualAccountStatus::Active
                && $bill instanceof FinanceBill
                && $attempt instanceof FinancePaymentAttempt
                && (string) $bill->tenant_id === (string) $account->tenant_id
                && (string) $bill->student_id === (string) $account->payerIdentity?->payer_id
                && $account->payerIdentity?->payer_type === 'student'
                && $account->currency === 'IDR'
                && $billAmount !== null
                && $billAmount === $accountAmount
                && $billAmount === $attemptAmount
                && ! $attempt->payment()->exists()
                && in_array($bill->status, ['issued', 'overdue'], true)
                && $bill->payments->isEmpty();
        });

        if ($payable->count() !== 1) {
            return null;
        }

        $account = $payable->first();
        $bill = $account?->financeBill;
        if (! $account instanceof BtnVirtualAccount || ! $bill instanceof FinanceBill) {
            return null;
        }

        $inquiryRequestId = (string) $inquiry['inquiryRequestId'];
        $customerNo = trim((string) $inquiry['customerNo']);
        $virtualAccountNo = trim((string) $inquiry['virtualAccountNo']);
        $requestFingerprint = hash('sha256', json_encode([
            'account_id' => (string) $account->getKey(),
            'merchant_owner_type' => $merchant->merchantOwnerType,
            'merchant_owner_key' => $merchant->merchantOwnerKey,
            'partner_service_id' => $partnerServiceId,
            'customer_no' => $customerNo,
            'virtual_account_no' => $virtualAccountNo,
            'trx_id' => $account->trx_id,
            'inquiry_request_id' => $inquiryRequestId,
        ], JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR));

        $recordedInquiry = BtnVaInquiry::query()->firstOrCreate([
            'merchant_owner_type' => $merchant->merchantOwnerType,
            'merchant_owner_key' => $merchant->merchantOwnerKey,
            'partner_service_id' => $partnerServiceId,
            'inquiry_request_id' => $inquiryRequestId,
        ], [
            'deployment_mode' => $account->deployment_mode,
            'deployment_mode_version' => $account->deployment_mode_version,
            'tenant_id' => $account->tenant_id,
            'btn_va_lifecycle_account_id' => $account->getKey(),
            'finance_bill_id' => $bill->getKey(),
            'finance_payment_attempt_id' => $account->finance_payment_attempt_id,
            'customer_no' => $customerNo,
            'virtual_account_no' => $virtualAccountNo,
            'trx_id' => $account->trx_id,
            'request_fingerprint' => $requestFingerprint,
        ]);

        if ($recordedInquiry->request_fingerprint !== $requestFingerprint
            || (string) $recordedInquiry->btn_va_lifecycle_account_id !== (string) $account->getKey()
            || (string) $recordedInquiry->tenant_id !== (string) $account->tenant_id
            || (string) $recordedInquiry->finance_bill_id !== (string) $bill->getKey()
            || (string) $recordedInquiry->finance_payment_attempt_id !== (string) $account->finance_payment_attempt_id) {
            return null;
        }

        $amount = number_format((float) $bill->amount_due, 2, '.', '');
        $name = mb_substr((string) $account->virtual_account_name, 0, 40);

        return [
            'responseCode' => '2002400',
            'responseMessage' => 'Successful',
            'virtualAccountData' => [
                'inquiryStatus' => '00',
                'inquiryReason' => ['english' => 'Success', 'indonesia' => 'Sukses'],
                'partnerServiceId' => $account->partner_service_id,
                'customerNo' => $account->customer_no,
                'virtualAccountNo' => $account->wire_virtual_account_no,
                'virtualAccountName' => $name,
                'inquiryRequestId' => $recordedInquiry->inquiry_request_id,
                'totalAmount' => ['value' => $amount, 'currency' => $account->currency],
                'billDetails' => [[
                    'billCode' => '01',
                    'billNo' => $bill->invoice_number,
                    'billName' => mb_substr($bill->title_id ?? 'Tagihan', 0, 21),
                    'billDescription' => ['english' => $bill->invoice_number, 'indonesia' => $bill->invoice_number],
                    'billSubAmount' => '00000',
                    'billAmount' => ['value' => $amount, 'currency' => $account->currency],
                ]],
                'virtualAccountTrxType' => '1',
                'additionalInfo' => new stdClass,
            ],
        ];
    }

    private function normalizePartnerServiceId(string $partnerServiceId): string
    {
        $partnerServiceId = trim($partnerServiceId);

        return strlen($partnerServiceId) <= 8 ? str_pad($partnerServiceId, 8, ' ', STR_PAD_LEFT) : $partnerServiceId;
    }
}
