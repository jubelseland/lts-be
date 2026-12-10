<?php

namespace App\Services;

use App\DTOs\BtnPaymentMatchResult;
use App\DTOs\VerifiedBtnPaymentNotification;
use App\Models\BtnVirtualAccount;

class BtnPaymentTransactionMatcher
{
    public function match(VerifiedBtnPaymentNotification $notification): BtnPaymentMatchResult
    {
        $virtualAccountNo = $notification->normalizedVirtualAccountNo();
        if ($virtualAccountNo === '' || $notification->paymentRequestId === '') {
            return new BtnPaymentMatchResult(null, 'required_identifier_missing');
        }

        $accounts = BtnVirtualAccount::query()
            ->where('partner_service_id', $notification->normalizedPartnerServiceId())
            ->where('virtual_account_no', $virtualAccountNo)
            ->lockForUpdate()
            ->get();

        if ($accounts->isEmpty()) {
            return new BtnPaymentMatchResult(null, 'virtual_account_not_found');
        }

        $merchantAccounts = $accounts->filter(
            fn (BtnVirtualAccount $account): bool => $account->merchant_owner_type === $notification->merchantOwnerType
            && $account->merchant_owner_key === $notification->merchantOwnerKey
        );
        if ($merchantAccounts->isEmpty()) {
            return new BtnPaymentMatchResult(null, 'merchant_snapshot_mismatch');
        }

        $customerAccounts = $merchantAccounts->filter(
            fn (BtnVirtualAccount $account): bool => $account->customer_no === $notification->normalizedCustomerNo()
        );
        if ($customerAccounts->isEmpty()) {
            return new BtnPaymentMatchResult(null, 'customer_no_mismatch');
        }

        if ($notification->trxId === null || $notification->trxId === '') {
            return new BtnPaymentMatchResult(null, 'create_va_trx_id_missing');
        }

        $transactionAccounts = $customerAccounts->filter(
            fn (BtnVirtualAccount $account): bool => $account->trx_id === $notification->trxId
        );
        if ($transactionAccounts->isEmpty()) {
            return new BtnPaymentMatchResult(null, 'trx_id_mismatch');
        }

        if ($transactionAccounts->count() !== 1) {
            return new BtnPaymentMatchResult(null, 'ambiguous_transaction_match');
        }

        return new BtnPaymentMatchResult($transactionAccounts->first(), 'matched');
    }
}
