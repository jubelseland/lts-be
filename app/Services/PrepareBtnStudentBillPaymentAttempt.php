<?php

namespace App\Services;

use App\DTOs\BtnCredentialMetadata;
use App\Enums\BtnVirtualAccountStatus;
use App\Enums\DeploymentMode;
use App\Exceptions\BtnSnapException;
use App\Models\BtnVaOperation;
use App\Models\BtnVirtualAccount;
use App\Models\FinanceBill;
use App\Models\FinancePaymentAttempt;
use App\Models\PaymentMethod;
use App\Models\PlatformSetting;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

final class PrepareBtnStudentBillPaymentAttempt
{
    public function prepare(
        FinanceBill $bill,
        string $idempotencyKey,
        ?string $legacyIdempotencyKey = null,
    ): FinancePaymentAttempt {
        return DB::transaction(function () use ($bill, $idempotencyKey, $legacyIdempotencyKey): FinancePaymentAttempt {
            $lockedBill = FinanceBill::query()
                ->where('tenant_id', $bill->tenant_id)
                ->whereKey($bill->getKey())
                ->lockForUpdate()
                ->firstOrFail();
            $setting = PlatformSetting::query()->whereKey(1)->lockForUpdate()->first();
            $mode = $setting?->mode();

            if (! $mode instanceof DeploymentMode) {
                throw new BtnSnapException('Deployment mode is not configured.');
            }
            $merchant = BtnCredentialMetadata::forMode($mode);

            $priorOperation = BtnVaOperation::query()
                ->where('tenant_id', $lockedBill->tenant_id)
                ->where('idempotency_key', $idempotencyKey)
                ->first();

            if ($priorOperation !== null) {
                if (! in_array($priorOperation->operation, ['create', 'update', 'delete'], true)
                    || (string) $priorOperation->finance_bill_id !== (string) $lockedBill->getKey()
                    || $priorOperation->finance_payment_attempt_id === null) {
                    throw new BtnSnapException('Idempotency key is already bound to an incompatible BTN operation.');
                }

                $priorAttempt = FinancePaymentAttempt::query()
                    ->where('tenant_id', $lockedBill->tenant_id)
                    ->where('finance_bill_id', $lockedBill->getKey())
                    ->whereKey($priorOperation->finance_payment_attempt_id)
                    ->firstOrFail();

                if ($priorOperation->operation === 'update') {
                    return $priorAttempt;
                }

                if ($priorAttempt->status !== 'pending') {
                    throw new BtnSnapException('This idempotency key is already bound to a completed or failed Finance attempt.');
                }

                return $priorAttempt;
            }

            $attemptReferences = ['btn_snap:' . $idempotencyKey];
            if ($legacyIdempotencyKey !== null && $legacyIdempotencyKey !== $idempotencyKey) {
                $attemptReferences[] = 'btn_snap:' . $legacyIdempotencyKey;
            }
            $attemptForKey = FinancePaymentAttempt::query()
                ->where('tenant_id', $lockedBill->tenant_id)
                ->where('finance_bill_id', $lockedBill->getKey())
                ->whereIn('external_reference', $attemptReferences)
                ->lockForUpdate()
                ->first();

            if ($attemptForKey !== null) {
                if ($attemptForKey->status !== 'pending' || $attemptForKey->provider !== 'btn_snap') {
                    throw new BtnSnapException('This idempotency key is already bound to a completed or failed Finance attempt.');
                }

                return $attemptForKey;
            }

            $account = BtnVirtualAccount::query()
                ->where('tenant_id', $lockedBill->tenant_id)
                ->where('finance_bill_id', $lockedBill->getKey())
                ->whereIn('status', ['prepared', 'active'])
                ->lockForUpdate()
                ->first();

            if ($account !== null) {
                if ($account->finance_payment_attempt_id === null) {
                    throw new BtnSnapException('Existing BTN VA has no Finance payment attempt and requires reconciliation.');
                }

                $existingAttempt = FinancePaymentAttempt::query()
                    ->where('tenant_id', $lockedBill->tenant_id)
                    ->where('finance_bill_id', $lockedBill->getKey())
                    ->whereKey($account->finance_payment_attempt_id)
                    ->firstOrFail();

                if ($existingAttempt->provider !== 'btn_snap' || $existingAttempt->payment()->exists()) {
                    throw new BtnSnapException('Existing BTN VA payment attempt is not pending and requires reconciliation.');
                }

                if ($existingAttempt->status === 'failed') {
                    $hasConfirmedActiveOperation = $account->status === BtnVirtualAccountStatus::Active
                        && $account->operations()
                            ->whereIn('operation', ['create', 'update'])
                            ->where('finance_bill_id', $lockedBill->getKey())
                            ->where('finance_payment_attempt_id', $existingAttempt->getKey())
                            ->where('trx_id', $account->trx_id)
                            ->whereIn('status', ['succeeded', 'reconciled'])
                            ->exists();
                    $hasEligibleBill = in_array($lockedBill->status, ['issued', 'overdue'], true)
                        && ! $lockedBill->payments()->exists()
                        && BtnPaymentAmount::cents((string) $existingAttempt->amount)
                            === BtnPaymentAmount::cents((string) $account->total_amount);

                    if (! $hasConfirmedActiveOperation || ! $hasEligibleBill) {
                        throw new BtnSnapException('Existing BTN VA payment attempt is not pending and requires reconciliation.');
                    }

                    $existingAttempt->forceFill(['status' => 'pending'])->save();

                    Log::warning('BTN payment attempt restored to pending because its active VA has a confirmed provider operation.', [
                        'bill_id' => $lockedBill->getKey(),
                        'payment_attempt_id' => $existingAttempt->getKey(),
                        'virtual_account_id' => $account->getKey(),
                        'virtual_account_trx_id' => $account->trx_id,
                        'attempt_amount' => (string) $existingAttempt->amount,
                        'virtual_account_amount' => (string) $account->total_amount,
                    ]);
                }

                if ($existingAttempt->status !== 'pending') {
                    throw new BtnSnapException('Existing BTN VA payment attempt is not pending and requires reconciliation.');
                }

                return $existingAttempt;
            }

            $pendingAttempt = FinancePaymentAttempt::query()
                ->where('tenant_id', $lockedBill->tenant_id)
                ->where('finance_bill_id', $lockedBill->getKey())
                ->where('status', 'pending')
                ->lockForUpdate()
                ->first();

            if ($pendingAttempt !== null) {
                throw new BtnSnapException('An existing Finance payment attempt blocks a new BTN checkout.');
            }

            if (! in_array($lockedBill->status, ['issued', 'overdue'], true)
                || $lockedBill->payments()->exists()) {
                throw new BtnSnapException('Student invoice is not eligible for a new BTN payment attempt.');
            }

            $paymentMethod = PaymentMethod::query()
                ->where('tenant_id', $lockedBill->tenant_id)
                ->where('code', 'va')
                ->where('is_active', true)
                ->first();

            if (! $paymentMethod instanceof PaymentMethod) {
                throw new BtnSnapException('Tenant BTN Virtual Account payment method is unavailable.');
            }

            $amountCents = BtnPaymentAmount::cents((string) $lockedBill->amount_due);
            if ($amountCents === null || $amountCents <= 0) {
                throw new BtnSnapException('Student invoice amount cannot be represented as positive exact cents.');
            }

            return FinancePaymentAttempt::query()->create([
                'tenant_id' => $lockedBill->tenant_id,
                'finance_bill_id' => $lockedBill->getKey(),
                'payment_method_id' => $paymentMethod->getKey(),
                'provider' => 'btn_snap',
                'external_reference' => 'btn_snap:' . $idempotencyKey,
                'amount' => BtnPaymentAmount::format($amountCents),
                'status' => 'pending',
                'deployment_mode' => $mode->value,
                'deployment_mode_version' => $setting->version,
                'merchant_owner_type' => $merchant->ownerType->value,
                'merchant_owner_tenant_id' => $merchant->tenantId,
                'merchant_owner_key' => $merchant->ownerKey,
            ]);
        }, 3);
    }
}
