<?php

namespace App\Services;

use App\DTOs\BtnCredentialMetadata;
use App\DTOs\BtnSnapTransactionResponse;
use App\DTOs\PaymentRouteRequest;
use App\Enums\BtnCredentialOwnerType;
use App\Enums\BtnVaOperationStatus;
use App\Enums\BtnVirtualAccountStatus;
use App\Enums\DeploymentMode;
use App\Enums\PaymentRouteStatus;
use App\Exceptions\BtnSnapException;
use App\Exceptions\BtnSnapTokenException;
use App\Exceptions\BtnStatusInquiryIdentifierUnavailable;
use App\Exceptions\BtnStatusReconciliationRequired;
use App\Exceptions\PhoneNumberValidationException;
use App\Models\BtnPayerIdentity;
use App\Models\BtnVaInquiry;
use App\Models\BtnVaOperation;
use App\Models\BtnVirtualAccount;
use App\Models\CanonicalIdentity;
use App\Models\FinanceBill;
use App\Models\FinancePaymentAttempt;
use App\Models\IdentityPhone;
use App\Models\PlatformSetting;
use App\Models\Student;
use Closure;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

final class BtnVirtualAccountLifecycle
{
    private const CREATE_PATH = '/snap/v1/transfer-va/create-va';

    private const INQUIRY_PATH = '/snap/v1/transfer-va/inquiry-va';

    private const UPDATE_PATH = '/snap/v1/transfer-va/update-va';

    private const DELETE_PATH = '/snap/v1/transfer-va/delete-va';

    private const STATUS_PATH = '/snap/v1/transfer-va/status';

    /**
     * Prepare and send an outbound Create VA request for an existing Student invoice.
     * A checkout attempt may be supplied; this lifecycle never creates FinancePayment records.
     */
    public function createStudentBill(
        FinanceBill $bill,
        string $idempotencyKey,
        ?FinancePaymentAttempt $attempt = null,
    ): BtnVirtualAccount {
        $this->validateIdempotencyKey($idempotencyKey);

        Log::info('BTN student bill VA lifecycle preparation started.', [
            'bill_id' => $bill->getKey(),
            'payment_attempt_id' => $attempt?->getKey(),
            'idempotency_key_hash' => hash('sha256', $idempotencyKey),
        ]);

        $prepared = DB::transaction(function () use ($bill, $idempotencyKey, $attempt): array {
            $setting = PlatformSetting::query()->whereKey(1)->lockForUpdate()->first();
            $operationIdempotencyKey = $idempotencyKey;
            $priorOperation = BtnVaOperation::query()
                ->where('tenant_id', $bill->tenant_id)
                ->where('idempotency_key', $operationIdempotencyKey)
                ->first();

            while ($priorOperation?->operation === 'delete') {
                if ((string) $priorOperation->finance_bill_id !== (string) $bill->getKey()) {
                    throw new BtnSnapException('Idempotency key is already bound to a different BTN invoice.');
                }

                if ($priorOperation->status !== BtnVaOperationStatus::Succeeded) {
                    Log::warning('BTN VA Delete VA has not succeeded; the follow-up Create VA is blocked.', [
                        'delete_operation_id' => $priorOperation->getKey(),
                        'delete_operation_status' => $priorOperation->status->value,
                        'provider_response_code' => $priorOperation->response_code,
                        'target_bill_id' => $bill->getKey(),
                    ]);

                    throw new BtnSnapException('BTN Delete VA result requires reconciliation before another operation.');
                }

                $deleteOperationId = $priorOperation->getKey();
                $operationIdempotencyKey = $this->createIdempotencyKeyAfterDelete($operationIdempotencyKey);
                $priorOperation = BtnVaOperation::query()
                    ->where('tenant_id', $bill->tenant_id)
                    ->where('idempotency_key', $operationIdempotencyKey)
                    ->first();

                Log::info('BTN VA delete already succeeded; resuming the linked Create VA operation.', [
                    'delete_operation_id' => $deleteOperationId,
                    'target_bill_id' => $bill->getKey(),
                    'create_idempotency_key_hash' => hash('sha256', $operationIdempotencyKey),
                    'existing_create_operation_id' => $priorOperation?->getKey(),
                    'existing_create_operation_status' => $priorOperation?->status?->value,
                ]);
            }
            if ($priorOperation !== null) {
                if (! in_array($priorOperation->operation, ['create', 'update'], true)
                    || (string) $priorOperation->finance_bill_id !== (string) $bill->getKey()) {
                    throw new BtnSnapException('Idempotency key is already bound to a different BTN operation.');
                }
                if ($priorOperation->status === BtnVaOperationStatus::Succeeded
                    || ($priorOperation->operation === 'update'
                        && in_array($priorOperation->status, [BtnVaOperationStatus::Rejected, BtnVaOperationStatus::Reconciled], true))) {
                    $existingAccount = $priorOperation->virtualAccount;
                    if ($existingAccount instanceof BtnVirtualAccount) {
                        return ['account' => $existingAccount, 'operation' => null, 'payload' => null];
                    }
                }

                if ($priorOperation->operation === 'update'
                    && in_array($priorOperation->status, [BtnVaOperationStatus::Prepared, BtnVaOperationStatus::Sending, BtnVaOperationStatus::Unknown], true)) {
                    $existingAccount = $priorOperation->virtualAccount;
                    if ($existingAccount instanceof BtnVirtualAccount) {
                        return ['account' => $existingAccount, 'operation' => null, 'payload' => null];
                    }
                }

                throw new BtnSnapException('Previous BTN Create VA operation requires reconciliation or review.');
            }

            $mode = $setting?->mode();

            if ($setting === null || $mode === null) {
                throw new BtnSnapException('Deployment mode is not configured.');
            }

            $this->assertPaymentReadiness($mode);
            $lockedBill = FinanceBill::query()->whereKey($bill->getKey())->lockForUpdate()->firstOrFail();
            $student = Student::query()->whereKey($lockedBill->student_id)->firstOrFail();
            $attemptId = $attempt?->getKey();

            if ((string) $student->tenant_id !== (string) $lockedBill->tenant_id
                || in_array($lockedBill->status, ['paid', 'cancelled'], true)
                || $lockedBill->payments()->exists()
                || $lockedBill->paymentAttempts()
                    ->where('status', 'pending')
                    ->when($attemptId !== null, fn (Builder $query): Builder => $query->whereKeyNot($attemptId))
                    ->exists()) {
                throw new BtnSnapException('Student invoice is not available for a BTN VA checkout.');
            }

            if ($attempt !== null) {
                $attempt = FinancePaymentAttempt::query()
                    ->whereKey($attempt->getKey())
                    ->where('tenant_id', $lockedBill->tenant_id)
                    ->where('finance_bill_id', $lockedBill->getKey())
                    ->lockForUpdate()
                    ->firstOrFail();

                if ($attempt->provider !== 'btn_snap' || $attempt->status !== 'pending') {
                    throw new BtnSnapException('Payment attempt does not belong to this BTN checkout.');
                }
            }

            $canonicalIdentityId = $student->getAttribute('canonical_identity_id');
            if (! is_string($canonicalIdentityId) || $canonicalIdentityId === '') {
                throw new BtnSnapException('Student phone identity is not registered.');
            }
            $identity = CanonicalIdentity::query()->whereKey($canonicalIdentityId)->lockForUpdate()->firstOrFail();
            $phoneClaim = IdentityPhone::query()
                ->where('canonical_identity_id', $identity->getKey())
                ->where('is_primary', true)
                ->where('claim_status', 'active')
                ->first();

            if ($phoneClaim === null || $student->phone === null) {
                throw new BtnSnapException('Student has no active primary phone claim.');
            }

            try {
                $storedStudentPhone = app(PhoneNumberNormalizer::class)->normalize($student->phone, 'ID');
            } catch (PhoneNumberValidationException) {
                throw new BtnSnapException('Student phone is not a valid normalized phone identity.');
            }
            if ($storedStudentPhone !== $phoneClaim->phone_e164) {
                throw new BtnSnapException('Student phone does not match its active global phone claim.');
            }

            $eligibility = app(BtnCustomerNoEligibility::class)->evaluate($phoneClaim->phone_e164);
            if (! $eligibility->eligible || $eligibility->customerNo === null) {
                throw new BtnSnapException('Student phone is not eligible for the BTN VA format.');
            }

            $route = app(BtnPaymentRouteResolver::class)->resolve(PaymentRouteRequest::forStudentBill(
                $lockedBill,
                $student,
                (string) $lockedBill->tenant_id,
            ));

            if ($route->status !== PaymentRouteStatus::Allowed) {
                throw new BtnSnapException('BTN payment route is not available: ' . ($route->reasonCode ?? 'route_denied'));
            }
            if (strlen((string) $route->currentAccountNo) > 16) {
                throw new BtnSnapException('BTN destination Giro exceeds the documented currentAccountNo limit.');
            }

            if ($attempt !== null) {
                $merchant = BtnCredentialMetadata::forMode($mode);

                if ($attempt->deployment_mode !== $mode->value
                    || (int) $attempt->deployment_mode_version !== (int) $setting->version
                    || $attempt->merchant_owner_type !== $merchant->ownerType->value
                    || $attempt->merchant_owner_tenant_id !== $merchant->tenantId
                    || $attempt->merchant_owner_key !== $merchant->ownerKey) {
                    throw new BtnSnapException('BTN payment attempt belongs to a different or unknown deployment snapshot. Create a new attempt after the mode is ready.');
                }

                $attempt->forceFill([
                    'recipient_route' => $route->recipientRoute?->value,
                    'destination_version' => $route->recipientDestinationVersion,
                ])->save();
            }

            $this->assertMerchantPrefix();
            $payerIdentity = $this->payerIdentity($student, $identity, $eligibility->customerNo);
            $outstandingAmount = $this->outstandingAmount($lockedBill);
            $amount = $attempt === null
                ? $outstandingAmount
                : number_format((float) $attempt->amount, 2, '.', '');
            $this->validateAmount($amount);
            if (! hash_equals($outstandingAmount, $amount)) {
                throw new BtnSnapException('Partial BTN VA payments are not supported until confirmed by BTN.');
            }
            $prefix = (string) config('btn.partner_service_id');
            $numericVa = $prefix . $eligibility->customerNo;
            if (strlen($numericVa) !== 17 || preg_match('/^\d{17}$/', $numericVa) !== 1) {
                throw new BtnSnapException('Configured BTN prefix and phone are incompatible with the selected VA format.');
            }

            $existingQuery = BtnVirtualAccount::query()
                ->where('btn_payer_identity_id', $payerIdentity->getKey())
                ->where('phone_e164', $phoneClaim->phone_e164);
            $existing = (clone $existingQuery)
                ->where('status', BtnVirtualAccountStatus::Active->value)
                ->orderByDesc('generation')
                ->lockForUpdate()
                ->first();
            $existing ??= (clone $existingQuery)
                ->where('status', '!=', BtnVirtualAccountStatus::Rejected->value)
                ->orderByDesc('generation')
                ->lockForUpdate()
                ->first();
            $existing ??= $existingQuery
                ->orderByDesc('generation')
                ->lockForUpdate()
                ->first();
            $hasDeletedGeneration = (clone $existingQuery)
                ->where('status', BtnVirtualAccountStatus::Deleted->value)
                ->exists();
            if ($existing !== null
                && ! in_array($existing->status, [BtnVirtualAccountStatus::Active, BtnVirtualAccountStatus::Inactive], true)
                && $hasDeletedGeneration) {
                $existing = null;
            }
            $rejectedAccountToRetry = null;

            Log::info('BTN student bill VA candidate resolved.', [
                'target_bill_id' => $lockedBill->getKey(),
                'target_payment_attempt_id' => $attempt?->getKey(),
                'existing_va_id' => $existing?->getKey(),
                'existing_va_status' => $existing?->status->value,
                'existing_bill_id' => $existing?->finance_bill_id,
                'existing_payment_attempt_id' => $existing?->finance_payment_attempt_id,
                'existing_trx_id' => $existing?->trx_id,
                'selected_action' => $existing === null ? 'create' : 'evaluate_existing_va',
            ]);

            if ($existing !== null) {
                $isDifferentBill = (string) $existing->finance_bill_id !== (string) $lockedBill->getKey();

                if ($isDifferentBill && $existing->status !== BtnVirtualAccountStatus::Rejected) {
                    $unresolvedOperationStatuses = [
                        BtnVaOperationStatus::Prepared->value,
                        BtnVaOperationStatus::Sending->value,
                        BtnVaOperationStatus::Unknown->value,
                    ];
                    $unresolvedOperations = $existing->operations()
                        ->where(function (Builder $query) use ($unresolvedOperationStatuses): void {
                            $query->where(function (Builder $query) use ($unresolvedOperationStatuses): void {
                                $query->whereIn('operation', ['create', 'update', 'delete', 'inquiry'])
                                    ->whereIn('status', $unresolvedOperationStatuses);
                            })->orWhere(function (Builder $query): void {
                                $query->where('operation', 'status')
                                    ->whereIn('status', [
                                        BtnVaOperationStatus::Prepared->value,
                                        BtnVaOperationStatus::Sending->value,
                                    ]);
                            });
                        })
                        ->get(['id', 'operation', 'status', 'response_code']);
                    $unresolvedPaymentEvents = DB::table('btn_payment_events')
                        ->where('btn_va_lifecycle_account_id', $existing->getKey())
                        ->whereIn('processing_status', ['received', 'reconciliation_required', 'conflicting_duplicate'])
                        ->get(['id', 'processing_status']);
                    $redirectBlockers = [];
                    if (! in_array($existing->status, [BtnVirtualAccountStatus::Active, BtnVirtualAccountStatus::Inactive], true)) {
                        $redirectBlockers[] = 'va_not_active';
                    }
                    if ($attempt === null) {
                        $redirectBlockers[] = 'new_payment_attempt_missing';
                    }
                    if ((string) $existing->tenant_id !== (string) $lockedBill->tenant_id) {
                        $redirectBlockers[] = 'tenant_mismatch';
                    }
                    if ((string) $existing->btn_payer_identity_id !== (string) $payerIdentity->getKey()) {
                        $redirectBlockers[] = 'payer_identity_mismatch';
                    }
                    if ($unresolvedPaymentEvents->isNotEmpty()) {
                        $redirectBlockers[] = 'unresolved_payment_events';
                    }
                    if ($unresolvedOperations->isNotEmpty()) {
                        $redirectBlockers[] = 'unresolved_provider_operations';
                    }

                    if ($redirectBlockers !== []) {
                        Log::warning('BTN VA redirect preflight blocked.', [
                            'existing_va_id' => $existing->getKey(),
                            'existing_bill_id' => $existing->finance_bill_id,
                            'target_bill_id' => $lockedBill->getKey(),
                            'target_payment_attempt_id' => $attempt?->getKey(),
                            'blockers' => $redirectBlockers,
                            'va_status' => $existing->status->value,
                            'account_tenant_id' => $existing->tenant_id,
                            'target_tenant_id' => $lockedBill->tenant_id,
                            'account_payer_identity_id' => $existing->btn_payer_identity_id,
                            'resolved_payer_identity_id' => $payerIdentity->getKey(),
                            'unresolved_provider_operations' => $unresolvedOperations->map(fn (object $operation): array => [
                                'operation_id' => $operation->id,
                                'operation' => $operation->operation,
                                'status' => $operation->status,
                                'response_code' => $operation->response_code,
                            ])->all(),
                            'unresolved_payment_events' => $unresolvedPaymentEvents->map(fn (object $event): array => [
                                'event_id' => $event->id,
                                'processing_status' => $event->processing_status,
                            ])->all(),
                        ]);

                        throw new BtnSnapException('Existing VA cannot be redirected while its current invoice or provider state is unresolved.');
                    }

                    $previousBill = FinanceBill::query()
                        ->where('tenant_id', $existing->tenant_id)
                        ->whereKey($existing->finance_bill_id)
                        ->lockForUpdate()
                        ->first();
                    $previousAttempt = $existing->finance_payment_attempt_id === null
                        ? null
                        : FinancePaymentAttempt::query()
                            ->where('tenant_id', $existing->tenant_id)
                            ->where('finance_bill_id', $existing->finance_bill_id)
                            ->whereKey($existing->finance_payment_attempt_id)
                            ->lockForUpdate()
                            ->first();
                    $hasConfirmedCurrentOperation = $existing->operations()
                        ->whereIn('operation', ['create', 'update'])
                        ->where('trx_id', $existing->trx_id)
                        ->whereIn('status', [BtnVaOperationStatus::Succeeded->value, BtnVaOperationStatus::Reconciled->value])
                        ->exists();

                    $sameImmutableRoute = $existing->current_account_no_encrypted === $route->currentAccountNo
                        && $existing->deployment_mode === $mode->value
                        && $existing->deployment_mode_version === $setting->version
                        && $existing->merchant_owner_type === $route->merchantOwnerType?->value
                        && $existing->merchant_owner_tenant_id === $route->merchantOwnerTenantId
                        && $existing->merchant_owner_key === $route->merchantOwnerKey
                        && $existing->recipient_route === $route->recipientRoute?->value
                        && $existing->destination_version === $route->recipientDestinationVersion;
                    $previousBillIsPaid = $previousBill instanceof FinanceBill
                        && $previousBill->status === 'paid'
                        && $previousBill->payments()->exists()
                        && $previousAttempt instanceof FinancePaymentAttempt
                        && $previousAttempt->status === 'paid'
                        && $previousAttempt->payment()->exists()
                        && ! $previousBill->paymentAttempts()->where('status', 'pending')->whereKeyNot($previousAttempt->getKey())->exists();

                    if ($existing->status === BtnVirtualAccountStatus::Inactive && ! $previousBillIsPaid) {
                        Log::warning('BTN inactive VA cannot be redirected because its previous Finance invoice is not confirmed paid.', [
                            'va_id' => $existing->getKey(),
                            'previous_bill_id' => $previousBill?->getKey(),
                            'previous_bill_status' => $previousBill?->status,
                            'target_bill_id' => $lockedBill->getKey(),
                        ]);

                        throw new BtnSnapException('Inactive VA cannot be redirected because the previous invoice is not confirmed paid.');
                    }

                    Log::info('BTN previous invoice state classified before VA redirect.', [
                        'va_id' => $existing->getKey(),
                        'previous_bill_id' => $existing->finance_bill_id,
                        'previous_bill_status' => $previousBill?->status,
                        'previous_payment_attempt_id' => $previousAttempt?->getKey(),
                        'previous_payment_attempt_status' => $previousAttempt?->status,
                        'previous_invoice_is_paid_in_finance' => $previousBillIsPaid,
                        'has_confirmed_current_va_operation' => $hasConfirmedCurrentOperation,
                        'immutable_route_matches' => $sameImmutableRoute,
                        'target_bill_id' => $lockedBill->getKey(),
                        'target_payment_attempt_id' => $attempt?->getKey(),
                    ]);

                    if (! $hasConfirmedCurrentOperation || (! $previousBillIsPaid && ! $sameImmutableRoute)) {
                        Log::warning('BTN VA redirect rejected by backend preconditions.', [
                            'va_id' => $existing->getKey(),
                            'previous_bill_id' => $existing->finance_bill_id,
                            'target_bill_id' => $lockedBill->getKey(),
                            'has_confirmed_current_va_operation' => $hasConfirmedCurrentOperation,
                            'immutable_route_matches' => $sameImmutableRoute,
                        ]);

                        throw new BtnSnapException('Existing VA cannot be redirected because its provider state or immutable routing snapshot is no longer eligible.');
                    }

                    if ($previousBillIsPaid && $existing->status !== BtnVirtualAccountStatus::Inactive) {
                        throw new BtnSnapException('Paid invoice VA must be inactive before it can be redirected to another invoice.');
                    }

                    $previousInquiry = null;
                    $previousInvoiceIsConfirmedUnpaid = false;
                    $inquiryTotalValue = null;
                    $providerPaidAmount = null;

                    if (! $previousBillIsPaid) {
                        $previousInquiry = $existing->operations()
                            ->where('operation', 'inquiry')
                            ->where('finance_bill_id', $existing->finance_bill_id)
                            ->where('finance_payment_attempt_id', $existing->finance_payment_attempt_id)
                            ->where('status', BtnVaOperationStatus::Succeeded->value)
                            ->where('response_code', '2003000')
                            ->latest('created_at')
                            ->first();
                        $inquiryData = $previousInquiry?->response_payload_encrypted['virtualAccountData'] ?? null;
                        $inquiryTotal = is_array($inquiryData) ? ($inquiryData['totalAmount'] ?? null) : null;
                        $inquiryTotalValue = is_array($inquiryTotal) && is_string($inquiryTotal['value'] ?? null)
                            ? $inquiryTotal['value']
                            : null;
                        $providerPaidAmount = is_array($inquiryData) ? $this->inquiryPaidBill($inquiryData) : null;
                        $previousInvoiceIsConfirmedUnpaid = $previousBill instanceof FinanceBill
                            && in_array($previousBill->status, ['issued', 'overdue'], true)
                            && ! $previousBill->payments()->exists()
                            && $previousAttempt instanceof FinancePaymentAttempt
                            && $previousAttempt->status === 'pending'
                            && ! $previousAttempt->payment()->exists()
                            && ! $previousBill->paymentAttempts()->where('status', 'pending')->whereKeyNot($previousAttempt->getKey())->exists()
                            && $previousInquiry instanceof BtnVaOperation
                            && $inquiryTotalValue !== null
                            && BtnPaymentAmount::cents($inquiryTotalValue) === BtnPaymentAmount::cents((string) $existing->total_amount)
                            && BtnPaymentAmount::cents($providerPaidAmount) === 0;

                        Log::info('BTN previous invoice provider state classified before VA redirect.', [
                            'va_id' => $existing->getKey(),
                            'previous_bill_id' => $existing->finance_bill_id,
                            'previous_payment_attempt_id' => $existing->finance_payment_attempt_id,
                            'previous_inquiry_operation_id' => $previousInquiry?->getKey(),
                            'previous_inquiry_status' => $previousInquiry?->status->value,
                            'previous_inquiry_response_code' => $previousInquiry?->response_code,
                            'provider_total_amount' => $inquiryTotalValue,
                            'provider_paid_amount' => $providerPaidAmount,
                            'previous_invoice_confirmed_unpaid' => $previousInvoiceIsConfirmedUnpaid,
                            'target_bill_id' => $lockedBill->getKey(),
                            'target_payment_attempt_id' => $attempt?->getKey(),
                        ]);

                        if (! $previousInvoiceIsConfirmedUnpaid) {
                            Log::warning('BTN VA redirect rejected because provider did not confirm the previous invoice as unpaid.', [
                                'va_id' => $existing->getKey(),
                                'previous_bill_id' => $existing->finance_bill_id,
                                'previous_inquiry_operation_id' => $previousInquiry?->getKey(),
                                'previous_inquiry_response_code' => $previousInquiry?->response_code,
                                'provider_total_amount' => $inquiryTotalValue,
                                'provider_paid_amount' => $providerPaidAmount,
                            ]);

                            throw new BtnSnapException('Existing VA cannot be redirected because the previous invoice is not confirmed unpaid by BTN.');
                        }

                    }

                    $supersededStatusOperations = $existing->operations()
                        ->where('operation', 'status')
                        ->where('status', BtnVaOperationStatus::Unknown->value)
                        ->lockForUpdate()
                        ->get();

                    foreach ($supersededStatusOperations as $supersededStatusOperation) {
                        $supersededStatusOperation->forceFill([
                            'status' => BtnVaOperationStatus::Reconciled,
                            'response_message' => 'Unknown read-only Status operation superseded by confirmed Finance state before redirecting the previous VA.',
                            'completed_at' => now(),
                        ])->save();

                        Log::info('BTN unknown Status operation superseded before redirecting the previous VA.', [
                            'status_operation_id' => $supersededStatusOperation->getKey(),
                            'va_id' => $existing->getKey(),
                            'previous_bill_id' => $previousBill->getKey(),
                            'previous_payment_attempt_id' => $previousAttempt->getKey(),
                            'target_bill_id' => $lockedBill->getKey(),
                        ]);
                    }

                    if ($previousBillIsPaid) {
                        Log::info('BTN settled inactive VA retained; creating a new VA generation for the next invoice.', [
                            'previous_va_id' => $existing->getKey(),
                            'previous_bill_id' => $previousBill->getKey(),
                            'previous_payment_attempt_id' => $previousAttempt->getKey(),
                            'target_bill_id' => $lockedBill->getKey(),
                            'target_payment_attempt_id' => $attempt?->getKey(),
                            'immutable_route_matches' => $sameImmutableRoute,
                        ]);

                        $existing = null;
                    } else {
                        $newAmount = $attempt === null
                            ? $outstandingAmount
                            : number_format((float) $attempt->amount, 2, '.', '');
                        if (! hash_equals($outstandingAmount, $newAmount)) {
                            throw new BtnSnapException('Partial BTN VA payments are not supported until confirmed by BTN.');
                        }
                        $newName = (string) $student->name;
                        $newTitle = (string) $lockedBill->title_id;
                        $description = (string) $lockedBill->invoice_number;
                        $this->validateCreateFields($newName, $newTitle, $description, $newAmount);
                        $updatePayload = [
                            'partnerServiceId' => $prefix,
                            'customerNo' => $payerIdentity->customer_no,
                            'virtualAccountNo' => $existing->wire_virtual_account_no,
                            'virtualAccountName' => $newName,
                            'trxId' => $existing->trx_id,
                            'totalAmount' => ['value' => $newAmount, 'currency' => 'IDR'],
                            'virtualAccountTrxType' => $existing->virtual_account_trx_type,
                            'expiredDate' => '',
                            'additionalInfo' => [
                                'description' => $description,
                                'payment' => $newTitle,
                                'paymentCode' => '',
                                'currentAccountNo' => $route->currentAccountNo,
                            ],
                        ];
                        $updateOperation = $this->createOperation(
                            $existing,
                            $payerIdentity,
                            $lockedBill,
                            $attempt,
                            'update',
                            $operationIdempotencyKey,
                            $existing->trx_id,
                            $updatePayload,
                            $route->merchantOwnerType,
                            $route->merchantOwnerTenantId,
                            $route->merchantOwnerKey,
                            $route->recipientRoute?->value,
                            $route->currentAccountNo,
                            $route->recipientDestinationVersion,
                            $mode->value,
                            $setting->version,
                        );
                        $updateOperation->forceFill([
                            'previous_state_encrypted' => [
                                'totalAmount' => (string) $existing->total_amount,
                                'expiredDate' => $existing->expired_date,
                                'virtualAccountName' => $existing->virtual_account_name,
                                'finance_bill_id' => (string) $previousBill->getKey(),
                                'finance_payment_attempt_id' => (string) $previousAttempt->getKey(),
                            ],
                        ])->save();

                        Log::info('BTN previous active unpaid VA scheduled for Update VA against the new invoice.', [
                            'va_id' => $existing->getKey(),
                            'previous_bill_id' => $previousBill->getKey(),
                            'previous_payment_attempt_id' => $previousAttempt->getKey(),
                            'target_bill_id' => $lockedBill->getKey(),
                            'target_payment_attempt_id' => $attempt->getKey(),
                            'inquiry_operation_id' => $previousInquiry?->getKey(),
                            'provider_paid_amount' => $providerPaidAmount,
                            'update_operation_id' => $updateOperation->getKey(),
                        ]);

                        return ['account' => $existing, 'operation' => $updateOperation, 'payload' => $updatePayload];
                    }
                }

                if ($existing !== null) {
                    if ($existing->status === BtnVirtualAccountStatus::Active) {
                        return ['account' => $existing, 'operation' => null, 'payload' => null];
                    }

                    $currentCreateOperation = $existing->operations()
                        ->where('operation', 'create')
                        ->where('trx_id', $existing->trx_id)
                        ->first();
                    $hasUnresolvedPayerOperation = BtnVaOperation::query()
                        ->where('btn_payer_identity_id', $payerIdentity->getKey())
                        ->whereIn('status', [
                            BtnVaOperationStatus::Prepared->value,
                            BtnVaOperationStatus::Sending->value,
                            BtnVaOperationStatus::Unknown->value,
                        ])
                        ->exists();
                    $sameImmutableRoute = $existing->deployment_mode === $mode->value
                        && $existing->deployment_mode_version === $setting->version
                        && $existing->merchant_owner_type === $route->merchantOwnerType?->value
                        && $existing->merchant_owner_tenant_id === $route->merchantOwnerTenantId
                        && $existing->merchant_owner_key === $route->merchantOwnerKey
                        && $existing->recipient_route === $route->recipientRoute?->value
                        && $existing->current_account_no_encrypted === $route->currentAccountNo
                        && $existing->destination_version === $route->recipientDestinationVersion;
                    $previousBill = $isDifferentBill
                        ? FinanceBill::query()->where('tenant_id', $existing->tenant_id)->whereKey($existing->finance_bill_id)->lockForUpdate()->first()
                        : null;
                    $previousAttempt = $isDifferentBill && $existing->finance_payment_attempt_id !== null
                        ? FinancePaymentAttempt::query()
                            ->where('tenant_id', $existing->tenant_id)
                            ->where('finance_bill_id', $existing->finance_bill_id)
                            ->whereKey($existing->finance_payment_attempt_id)
                            ->lockForUpdate()
                            ->first()
                        : null;
                    $rejectedAccountHasUnsafeHistory = $isDifferentBill && (
                        (string) $existing->tenant_id !== (string) $lockedBill->tenant_id
                        || ! $previousBill instanceof FinanceBill
                        || $previousBill->payments()->exists()
                        || ($existing->finance_payment_attempt_id !== null
                            && (! $previousAttempt instanceof FinancePaymentAttempt
                                || $previousAttempt->status !== 'failed'
                                || $previousAttempt->payment()->exists()))
                        || $existing->provider_created_at !== null
                        || $existing->operations()->whereIn('status', [
                            BtnVaOperationStatus::Succeeded->value,
                            BtnVaOperationStatus::Reconciled->value,
                        ])->exists()
                        || DB::table('btn_payment_events')->where('btn_va_lifecycle_account_id', $existing->getKey())->exists()
                    );

                    if ($existing->status !== BtnVirtualAccountStatus::Rejected
                        || $currentCreateOperation?->status !== BtnVaOperationStatus::Rejected
                        || $hasUnresolvedPayerOperation
                        || $rejectedAccountHasUnsafeHistory
                        || ! $sameImmutableRoute
                        || $existing->virtual_account_no !== $numericVa
                        || $existing->customer_no !== $payerIdentity->customer_no) {
                        throw new BtnSnapException('Existing VA operation requires reconciliation before reuse.');
                    }

                    $rejectedAccountToRetry = $existing;
                }
            }

            $latestGeneration = (int) BtnVirtualAccount::query()
                ->where('btn_payer_identity_id', $payerIdentity->getKey())
                ->max('generation');
            $studentName = (string) $student->name;
            $title = (string) $lockedBill->title_id;
            $description = (string) $lockedBill->invoice_number;
            $this->validateCreateFields($studentName, $title, $description, $amount);
            $trxId = $this->uniqueNumericId(19);
            $partnerServiceId = $prefix;
            $partnerServiceIdSnapshot = str_pad($prefix, 8, ' ', STR_PAD_LEFT);
            $wireVirtualAccountNo = $numericVa;

            if ($rejectedAccountToRetry !== null) {
                $account = $rejectedAccountToRetry->forceFill([
                    'finance_bill_id' => $lockedBill->getKey(),
                    'wire_virtual_account_no' => $wireVirtualAccountNo,
                    'trx_id' => $trxId,
                    'virtual_account_name' => $studentName,
                    'total_amount' => $amount,
                    'currency' => 'IDR',
                    'virtual_account_trx_type' => 'F',
                    'expired_date' => '',
                    'finance_payment_attempt_id' => $attempt?->getKey(),
                    'status' => BtnVirtualAccountStatus::Prepared,
                    'provider_created_at' => null,
                    'provider_response_encrypted' => null,
                ]);
                $account->save();
            } else {
                $account = BtnVirtualAccount::query()->create([
                    'tenant_id' => $lockedBill->tenant_id,
                    'btn_payer_identity_id' => $payerIdentity->getKey(),
                    'generation' => $latestGeneration + 1,
                    'phone_e164' => $phoneClaim->phone_e164,
                    'virtual_account_no' => $numericVa,
                    'wire_virtual_account_no' => $wireVirtualAccountNo,
                    'partner_service_id' => $partnerServiceIdSnapshot,
                    'customer_no' => $payerIdentity->customer_no,
                    'trx_id' => $trxId,
                    'virtual_account_name' => $studentName,
                    'total_amount' => $amount,
                    'currency' => 'IDR',
                    'virtual_account_trx_type' => 'F',
                    'expired_date' => '',
                    'finance_bill_id' => $lockedBill->getKey(),
                    'finance_payment_attempt_id' => $attempt?->getKey(),
                    'deployment_mode' => $mode->value,
                    'deployment_mode_version' => $setting->version,
                    'merchant_owner_type' => $route->merchantOwnerType?->value,
                    'merchant_owner_tenant_id' => $route->merchantOwnerTenantId,
                    'merchant_owner_key' => $route->merchantOwnerKey,
                    'recipient_route' => $route->recipientRoute?->value,
                    'current_account_no_encrypted' => $route->currentAccountNo,
                    'destination_version' => $route->recipientDestinationVersion,
                    'status' => BtnVirtualAccountStatus::Prepared,
                ]);
            }

            $payload = [
                'partnerServiceId' => $partnerServiceId,
                'customerNo' => $payerIdentity->customer_no,
                'virtualAccountNo' => $wireVirtualAccountNo,
                'virtualAccountName' => $studentName,
                'trxId' => $trxId,
                'totalAmount' => ['value' => $amount, 'currency' => 'IDR'],
                'virtualAccountTrxType' => 'F',
                'expiredDate' => '',
                'additionalInfo' => [
                    'description' => $description,
                    'payment' => $title,
                    'paymentCode' => '',
                    'currentAccountNo' => $route->currentAccountNo,
                ],
            ];

            $operation = $this->createOperation(
                $account,
                $payerIdentity,
                $lockedBill,
                $attempt,
                'create',
                $operationIdempotencyKey,
                $trxId,
                $payload,
                $route->merchantOwnerType,
                $route->merchantOwnerTenantId,
                $route->merchantOwnerKey,
                $route->recipientRoute?->value,
                $route->currentAccountNo,
                $route->recipientDestinationVersion,
                $mode->value,
                $setting->version,
            );

            return ['account' => $account, 'operation' => $operation, 'payload' => $payload];
        });

        if (! $prepared['operation'] instanceof BtnVaOperation) {
            return $prepared['account'];
        }

        $operationPath = match ($prepared['operation']->operation) {
            'update' => self::UPDATE_PATH,
            'delete' => self::DELETE_PATH,
            default => self::CREATE_PATH,
        };
        $successCode = match ($prepared['operation']->operation) {
            'update' => '2002800',
            'delete' => '2003100',
            default => '2002700',
        };

        Log::info('BTN student bill VA provider operation dispatching.', [
            'operation_id' => $prepared['operation']->getKey(),
            'operation' => $prepared['operation']->operation,
            'path' => $operationPath,
            'va_id' => $prepared['account']->getKey(),
            'bill_id' => $prepared['operation']->finance_bill_id,
            'payment_attempt_id' => $prepared['operation']->finance_payment_attempt_id,
            'external_id' => $prepared['operation']->external_id,
            'trx_id' => $prepared['operation']->trx_id,
            'idempotency_key_hash' => hash('sha256', $idempotencyKey),
        ]);

        try {
            $response = app(BtnSnapTransactionClient::class)->sendOnce($operationPath, $prepared['payload'], $prepared['operation']->external_id);
        } catch (BtnSnapTokenException $exception) {
            $this->rejectUnsentOperation($prepared['operation'], $prepared['account'], $exception);

            throw $exception;
        }

        $operation = $this->finishOperation($prepared['operation'], $prepared['account'], $response, $successCode);
        $account = $prepared['account']->refresh();

        Log::info('BTN student bill VA provider operation completed.', [
            'operation_id' => $operation->getKey(),
            'operation' => $operation->operation,
            'operation_status' => $operation->status->value,
            'va_id' => $account->getKey(),
            'va_status' => $account->status->value,
            'va_bill_id' => $account->finance_bill_id,
            'va_payment_attempt_id' => $account->finance_payment_attempt_id,
            'target_bill_id' => $operation->finance_bill_id,
            'target_payment_attempt_id' => $operation->finance_payment_attempt_id,
            'provider_http_status' => $response->httpStatus,
            'provider_response_code' => $operation->response_code,
            'provider_response_message' => $operation->response_message,
            'transport_unknown' => $response->transportUnknown,
        ]);

        if ($operation->operation === 'delete' && $operation->status === BtnVaOperationStatus::Succeeded) {
            Log::info('BTN old paid VA deletion confirmed; starting Create VA for the new invoice.', [
                'delete_operation_id' => $operation->getKey(),
                'deleted_va_id' => $account->getKey(),
                'deleted_bill_id' => $operation->previous_state_encrypted['finance_bill_id'] ?? null,
                'target_bill_id' => $operation->finance_bill_id,
                'target_payment_attempt_id' => $operation->finance_payment_attempt_id,
                'provider_response_code' => $operation->response_code,
            ]);

            return $this->createStudentBill(
                $bill,
                $this->createIdempotencyKeyAfterDelete($operation->idempotency_key),
                $attempt,
            );
        }

        return $account;
    }

    public function inquire(BtnVirtualAccount $account, string $idempotencyKey): BtnVaOperation
    {
        Log::info('BTN VA Inquiry preparation started.', [
            'va_id' => $account->getKey(),
            'bill_id' => $account->finance_bill_id,
            'payment_attempt_id' => $account->finance_payment_attempt_id,
            'idempotency_key_hash' => hash('sha256', $idempotencyKey),
        ]);
        $this->validateIdempotencyKey($idempotencyKey);
        $prepared = $this->prepareExistingAccountOperation($account, $idempotencyKey, 'inquiry', function (BtnVirtualAccount $locked): array {
            return [
                'partnerServiceId' => $this->partnerServiceIdForAccount($locked),
                'customerNo' => $locked->customer_no,
                'virtualAccountNo' => $locked->wire_virtual_account_no,
                'trxId' => $locked->trx_id,
            ];
        });

        if ($prepared['payload'] === null) {
            Log::info('BTN VA Inquiry reused existing operation.', [
                'operation_id' => $prepared['operation']->getKey(),
                'operation_status' => $prepared['operation']->status->value,
                'va_id' => $prepared['account']->getKey(),
            ]);

            return $prepared['operation'];
        }

        $response = app(BtnSnapTransactionClient::class)->send(self::INQUIRY_PATH, $prepared['payload'], $prepared['operation']->external_id);
        $operation = $this->finishOperation($prepared['operation'], $prepared['account'], $response, '2003000');

        Log::info('BTN VA Inquiry operation finished.', [
            'operation_id' => $operation->getKey(),
            'va_id' => $prepared['account']->getKey(),
            'bill_id' => $operation->finance_bill_id,
            'payment_attempt_id' => $operation->finance_payment_attempt_id,
            'operation_status' => $operation->status->value,
            'response_code' => $operation->response_code,
        ]);

        return $operation;
    }

    public function updateAmountAndExpiry(
        BtnVirtualAccount $account,
        string $amount,
        ?string $expiredDate,
        string $idempotencyKey,
    ): BtnVaOperation {
        $this->validateIdempotencyKey($idempotencyKey);
        $this->validateAmount($amount);

        $prepared = $this->prepareExistingAccountOperation($account, $idempotencyKey, 'update', function (BtnVirtualAccount $locked) use ($amount, $expiredDate): array {
            $bill = FinanceBill::query()
                ->where('tenant_id', $locked->tenant_id)
                ->whereKey($locked->finance_bill_id)
                ->lockForUpdate()
                ->first();
            if (! $bill instanceof FinanceBill
                || in_array($bill->status, ['paid', 'cancelled'], true)
                || $bill->payments()->exists()
                || $this->hasConflictingPaymentAttempt($locked, $bill)
                || $this->hasUnresolvedPaymentEvent($locked)) {
                throw new BtnSnapException('VA update is blocked because the related invoice has payment history or is not payable.');
            }

            if (! hash_equals($this->outstandingAmount($bill), $amount)) {
                throw new BtnSnapException('VA amount must match the currently payable invoice balance.');
            }

            if ($locked->status !== BtnVirtualAccountStatus::Active) {
                throw new BtnSnapException('Only an active VA can be updated.');
            }

            if ($expiredDate !== null && strlen($expiredDate) > 25) {
                throw new BtnSnapException('VA expiry value is invalid.');
            }

            return [
                'partnerServiceId' => $this->partnerServiceIdForAccount($locked),
                'customerNo' => $locked->customer_no,
                'virtualAccountNo' => $locked->virtual_account_no,
                'virtualAccountName' => $locked->virtual_account_name,
                'trxId' => $locked->trx_id,
                'totalAmount' => ['value' => $amount, 'currency' => $locked->currency],
                'virtualAccountTrxType' => $locked->virtual_account_trx_type,
                'expiredDate' => $expiredDate ?? $locked->expired_date ?? '',
                'additionalInfo' => ['currentAccountNo' => $locked->current_account_no_encrypted],
            ];
        });

        if ($prepared['payload'] === null) {
            return $prepared['operation'];
        }

        $response = app(BtnSnapTransactionClient::class)->send(self::UPDATE_PATH, $prepared['payload'], $prepared['operation']->external_id);
        $operation = $this->finishOperation($prepared['operation'], $prepared['account'], $response, '2002800');

        return $operation;
    }

    public function checkPaymentStatus(BtnVirtualAccount $account, string $idempotencyKey): BtnVaOperation
    {
        $this->validateIdempotencyKey($idempotencyKey);

        $prepared = $this->prepareExistingAccountOperation($account, $idempotencyKey, 'status', function (BtnVirtualAccount $locked): array {
            $inquiry = BtnVaInquiry::query()
                ->where('tenant_id', $locked->tenant_id)
                ->where('btn_va_lifecycle_account_id', $locked->getKey())
                ->where('finance_bill_id', $locked->finance_bill_id)
                ->where('finance_payment_attempt_id', $locked->finance_payment_attempt_id)
                ->where('merchant_owner_type', $locked->merchant_owner_type)
                ->where('merchant_owner_key', $locked->merchant_owner_key)
                ->where('partner_service_id', $locked->partner_service_id)
                ->where('customer_no', $locked->customer_no)
                ->where('virtual_account_no', $locked->virtual_account_no)
                ->where('trx_id', $locked->trx_id)
                ->latest('created_at')
                ->first();

            if (! $inquiry instanceof BtnVaInquiry || $inquiry->inquiry_request_id === '') {
                throw new BtnStatusInquiryIdentifierUnavailable;
            }

            $payload = [
                'partnerServiceId' => str_pad($this->partnerServiceIdForAccount($locked), 8, ' ', STR_PAD_LEFT),
                'customerNo' => $inquiry->customer_no,
                'virtualAccountNo' => str_pad($locked->wire_virtual_account_no, 20, ' ', STR_PAD_LEFT),
                'inquiryRequestId' => $inquiry->inquiry_request_id,
                'additionalInfo' => (object) [],
            ];
            if ($inquiry->payment_request_id !== null) {
                $payload['paymentRequestId'] = $inquiry->payment_request_id;
            }

            return $payload;
        });

        if ($prepared['payload'] === null) {
            return $prepared['operation'];
        }

        $response = app(BtnSnapTransactionClient::class)->sendOnce(self::STATUS_PATH, $prepared['payload'], $prepared['operation']->external_id);

        return $this->finishOperation($prepared['operation'], $prepared['account'], $response, '2002600');
    }

    public function refreshPaymentStatus(BtnVirtualAccount $account, string $idempotencyKey): BtnVaOperation
    {
        return $this->inquire($account, $idempotencyKey)->refresh();
    }

    /**
     * @param  Closure(BtnVirtualAccount): array<string, mixed>  $payloadFactory
     * @return array{account: BtnVirtualAccount, operation: BtnVaOperation, payload: ?array<string, mixed>}
     */
    private function prepareExistingAccountOperation(BtnVirtualAccount $account, string $idempotencyKey, string $operationType, Closure $payloadFactory): array
    {
        return DB::transaction(function () use ($account, $idempotencyKey, $operationType, $payloadFactory): array {
            $setting = PlatformSetting::query()->whereKey(1)->lockForUpdate()->first();
            $mode = $setting?->mode();
            if ($setting === null || $mode === null) {
                throw new BtnSnapException('Deployment mode is not configured.');
            }
            $this->assertPaymentReadiness($mode);
            $locked = BtnVirtualAccount::query()->whereKey($account->getKey())->lockForUpdate()->firstOrFail();
            $this->assertSnapshotCurrent($locked, $setting);
            $this->assertMerchantSnapshotCurrent($locked);
            $existing = BtnVaOperation::query()
                ->where('tenant_id', $locked->tenant_id)
                ->where('idempotency_key', $idempotencyKey)
                ->first();
            if ($existing !== null) {
                if ($existing->operation !== $operationType || (string) $existing->btn_va_lifecycle_account_id !== (string) $locked->getKey()) {
                    throw new BtnSnapException('Idempotency key is already bound to a different BTN operation.');
                }

                return ['account' => $locked, 'operation' => $existing, 'payload' => null];
            }

            $payload = $operationType === 'status' ? $payloadFactory($locked) : null;

            $unresolved = $locked->operations()->whereIn('status', [
                BtnVaOperationStatus::Prepared->value,
                BtnVaOperationStatus::Sending->value,
                BtnVaOperationStatus::Unknown->value,
            ]);
            if ($operationType === 'inquiry') {
                $providerOperationInProgress = $locked->operations()
                    ->whereIn('status', [BtnVaOperationStatus::Prepared->value, BtnVaOperationStatus::Sending->value])
                    ->exists();

                if ($providerOperationInProgress) {
                    throw new BtnSnapException('A previous BTN operation must finish or be reconciled before Inquiry VA.');
                }
            } elseif ($unresolved->exists()) {
                if ($operationType === 'status') {
                    throw new BtnStatusReconciliationRequired;
                }

                throw new BtnSnapException('A previous BTN operation must be reconciled before another request.');
            }

            $payload ??= $payloadFactory($locked);
            $payerIdentity = $locked->payerIdentity;
            if (! $payerIdentity instanceof BtnPayerIdentity) {
                throw new BtnSnapException('VA payer identity record is missing.');
            }
            $attempt = $locked->finance_payment_attempt_id === null
                ? null
                : FinancePaymentAttempt::query()
                    ->where('tenant_id', $locked->tenant_id)
                    ->where('finance_bill_id', $locked->finance_bill_id)
                    ->whereKey($locked->finance_payment_attempt_id)
                    ->first();

            $operation = $this->createOperation(
                $locked,
                $payerIdentity,
                $locked->financeBill,
                $attempt,
                $operationType,
                $idempotencyKey,
                $locked->trx_id,
                $payload,
                BtnCredentialOwnerType::tryFrom($locked->merchant_owner_type),
                $locked->merchant_owner_tenant_id,
                $locked->merchant_owner_key,
                $locked->recipient_route,
                $locked->current_account_no_encrypted,
                $locked->destination_version,
                $locked->deployment_mode,
                $locked->deployment_mode_version,
            );

            return ['account' => $locked, 'operation' => $operation, 'payload' => $payload];
        });
    }

    /** @param array<string, mixed> $payload */
    private function createOperation(
        BtnVirtualAccount $account,
        BtnPayerIdentity $payerIdentity,
        ?FinanceBill $bill,
        ?FinancePaymentAttempt $attempt,
        string $operationType,
        string $idempotencyKey,
        string $trxId,
        array $payload,
        ?BtnCredentialOwnerType $merchantOwnerType,
        ?string $merchantOwnerTenantId,
        ?string $merchantOwnerKey,
        ?string $recipientRoute,
        ?string $currentAccountNo,
        ?int $destinationVersion,
        string $mode,
        int $modeVersion,
    ): BtnVaOperation {
        $externalId = app(BtnSnapExternalIdGenerator::class)->generate();

        return BtnVaOperation::query()->create([
            'tenant_id' => $account->tenant_id,
            'btn_payer_identity_id' => $payerIdentity->getKey(),
            'btn_va_lifecycle_account_id' => $account->getKey(),
            'finance_bill_id' => $bill?->getKey(),
            'finance_payment_attempt_id' => $attempt?->getKey(),
            'operation' => $operationType,
            'idempotency_key' => $idempotencyKey,
            'external_id' => $externalId,
            'provider_request_ids' => [$externalId],
            'trx_id' => $trxId,
            'status' => BtnVaOperationStatus::Sending,
            'deployment_mode' => $mode,
            'deployment_mode_version' => $modeVersion,
            'merchant_owner_type' => $merchantOwnerType === null ? 'unconfigured' : $merchantOwnerType->value,
            'merchant_owner_tenant_id' => $merchantOwnerTenantId,
            'merchant_owner_key' => $merchantOwnerKey,
            'recipient_route' => $recipientRoute ?? 'unknown',
            'current_account_no_encrypted' => $currentAccountNo ?? '',
            'destination_version' => $destinationVersion,
            'request_payload_encrypted' => $payload,
            'previous_state_encrypted' => $operationType === 'update' ? [
                'totalAmount' => (string) $account->total_amount,
                'expiredDate' => $account->expired_date,
                'virtualAccountName' => $account->virtual_account_name,
            ] : null,
            'sent_at' => now(),
        ]);
    }

    private function rejectUnsentOperation(
        BtnVaOperation $operation,
        BtnVirtualAccount $account,
        BtnSnapTokenException $exception,
    ): void {
        DB::transaction(function () use ($operation, $account): void {
            $lockedOperation = BtnVaOperation::query()->whereKey($operation->getKey())->lockForUpdate()->firstOrFail();
            if ($lockedOperation->status !== BtnVaOperationStatus::Sending) {
                return;
            }

            $lockedOperation->forceFill([
                'status' => BtnVaOperationStatus::Rejected,
                'response_code' => null,
                'response_message' => 'Autentikasi ke BTN belum berhasil; transaksi VA belum dikirim.',
                'response_payload_encrypted' => null,
                'completed_at' => now(),
            ])->save();

            $lockedAccount = BtnVirtualAccount::query()->whereKey($account->getKey())->lockForUpdate()->firstOrFail();
            if ($lockedOperation->operation === 'create'
                && $lockedAccount->status === BtnVirtualAccountStatus::Prepared
                && $lockedAccount->provider_created_at === null) {
                $lockedAccount->forceFill([
                    'status' => BtnVirtualAccountStatus::Rejected,
                ])->save();
            }

            if ($lockedOperation->operation === 'delete' && $lockedOperation->finance_payment_attempt_id !== null) {
                FinancePaymentAttempt::query()
                    ->where('tenant_id', $lockedOperation->tenant_id)
                    ->whereKey($lockedOperation->finance_payment_attempt_id)
                    ->where('status', 'pending')
                    ->whereDoesntHave('payment')
                    ->update(['status' => 'failed']);
            }
        });

        Log::warning('BTN VA operation rejected before the transaction request was sent.', [
            'operation_id' => $operation->getKey(),
            'operation' => $operation->operation,
            'va_id' => $account->getKey(),
            'bill_id' => $operation->finance_bill_id,
            'payment_attempt_id' => $operation->finance_payment_attempt_id,
            'token_http_status' => $exception->httpStatus,
            'token_response_code' => $exception->responseCode,
        ]);
    }

    private function finishOperation(
        BtnVaOperation $operation,
        BtnVirtualAccount $account,
        BtnSnapTransactionResponse $response,
        string $successCode,
    ): BtnVaOperation {
        $expectedData = is_array($response->payload) ? ($response->payload['virtualAccountData'] ?? null) : null;
        $hasExpectedData = is_array($expectedData);
        $requestPayload = is_array($operation->request_payload_encrypted) ? $operation->request_payload_encrypted : [];
        $matchesAccount = $hasExpectedData && ($operation->operation === 'status'
            ? $this->statusResponseMatchesAccount($expectedData, $account, $requestPayload)
            : $this->responseMatchesAccount(
                $expectedData,
                $account,
                $operation->operation === 'update' ? $requestPayload : [],
                $operation->operation !== 'delete',
            ));
        if ($matchesAccount && $operation->operation === 'inquiry') {
            $responseTotalAmount = $expectedData['totalAmount'] ?? null;
            $responseAmount = is_array($responseTotalAmount) ? ($responseTotalAmount['value'] ?? null) : null;
            $matchesAccount = is_string($responseAmount)
                && BtnPaymentAmount::cents($responseAmount) === BtnPaymentAmount::cents((string) $account->total_amount);
        } elseif ($matchesAccount && in_array($operation->operation, ['create', 'update'], true)) {
            $requestTotalAmount = $operation->request_payload_encrypted['totalAmount'] ?? null;
            $requestedAmount = is_array($requestTotalAmount) ? ($requestTotalAmount['value'] ?? null) : null;
            $responseTotalAmount = $expectedData['totalAmount'] ?? null;
            $responseAmount = is_array($responseTotalAmount) ? ($responseTotalAmount['value'] ?? null) : null;
            $matchesAccount = is_string($requestedAmount) && is_string($responseAmount) && hash_equals($requestedAmount, $responseAmount);
        } elseif ($matchesAccount && $operation->operation === 'status') {
            $responseTotalAmount = $expectedData['totalAmount'] ?? null;
            $responseAmount = is_array($responseTotalAmount) ? ($responseTotalAmount['value'] ?? null) : null;
            $matchesAccount = is_string($responseAmount)
                && preg_match('/^(?:0|[1-9]\\d{0,18})\\.\\d{2}$/', $responseAmount) === 1
                && (float) $responseAmount > 0;
        }
        $regularSuccess = $response->httpStatus !== null
            && $response->httpStatus >= 200
            && $response->httpStatus < 300
            && $response->responseCode === $successCode
            && $matchesAccount;
        $paidBillInquiry = $operation->operation === 'inquiry'
            && $response->httpStatus === 404
            && $response->responseCode === '4043014'
            && $matchesAccount
            && is_array($expectedData)
            && $this->inquiryConfirmsFullPayment($expectedData, $account);
        $validSuccess = ! $response->transportUnknown && ($regularSuccess || $paidBillInquiry);
        $unknown = $response->transportUnknown
            || $response->httpStatus === null
            || $response->httpStatus === 409
            || $response->httpStatus >= 500
            || ($response->responseCode === $successCode && ! $matchesAccount)
            || ($response->httpStatus >= 200 && $response->httpStatus < 300 && $response->responseCode === null);
        $status = $validSuccess
            ? BtnVaOperationStatus::Succeeded
            : ($unknown ? BtnVaOperationStatus::Unknown : BtnVaOperationStatus::Rejected);

        Log::info('BTN VA provider response evaluated by backend.', [
            'operation_id' => $operation->getKey(),
            'operation' => $operation->operation,
            'external_id' => $operation->external_id,
            'va_id' => $account->getKey(),
            'bill_id' => $operation->finance_bill_id,
            'payment_attempt_id' => $operation->finance_payment_attempt_id,
            'expected_success_code' => $successCode,
            'provider_http_status' => $response->httpStatus,
            'provider_response_code' => $response->responseCode,
            'provider_response_message' => $this->safeProviderMessage($response->responseCode, $response->responseMessage),
            'response_matches_va_identity' => $matchesAccount,
            'provider_reported_paid_bill' => $paidBillInquiry,
            'transport_unknown' => $response->transportUnknown,
            'backend_operation_status' => $status->value,
        ]);

        DB::transaction(function () use ($operation, $account, $response, $status, $expectedData, $validSuccess): void {
            $lockedOperation = BtnVaOperation::query()->whereKey($operation->getKey())->lockForUpdate()->firstOrFail();
            $lockedOperation->forceFill([
                'status' => $status,
                'response_code' => $response->responseCode,
                'response_message' => $this->safeProviderMessage($response->responseCode, $response->responseMessage),
                'response_payload_encrypted' => is_array($response->payload) ? $response->payload : null,
                'provider_request_ids' => array_values(array_unique([
                    ...(is_array($lockedOperation->provider_request_ids) ? $lockedOperation->provider_request_ids : []),
                    ...$response->externalIds,
                ])),
                'completed_at' => $status === BtnVaOperationStatus::Unknown ? null : now(),
            ])->save();

            $lockedAccount = BtnVirtualAccount::query()->whereKey($account->getKey())->lockForUpdate()->firstOrFail();
            if ($validSuccess && in_array($operation->operation, ['create', 'inquiry'], true)) {
                $lockedAccount->forceFill([
                    'status' => BtnVirtualAccountStatus::Active,
                    'provider_created_at' => $lockedAccount->provider_created_at ?? now(),
                    'provider_response_encrypted' => $response->payload,
                ])->save();
                if ($operation->operation === 'inquiry') {
                    $this->reconcileMatchingUnresolvedOperations($lockedAccount, $lockedOperation, $expectedData);
                }
            } elseif ($validSuccess && $operation->operation === 'delete') {
                $lockedAccount->forceFill([
                    'status' => BtnVirtualAccountStatus::Deleted,
                    'provider_response_encrypted' => $response->payload,
                ])->save();
            } elseif ($validSuccess && $operation->operation === 'update') {
                $requestTotalAmount = $lockedOperation->request_payload_encrypted['totalAmount'] ?? null;
                $requestAmount = is_array($requestTotalAmount) ? ($requestTotalAmount['value'] ?? null) : null;
                $requestExpiry = $lockedOperation->request_payload_encrypted['expiredDate'] ?? null;
                $isInvoiceRedirect = (string) $lockedOperation->finance_bill_id !== (string) $lockedAccount->finance_bill_id;

                if (! $isInvoiceRedirect) {
                    if (is_string($requestAmount) && is_string($requestExpiry)) {
                        $lockedAccount->forceFill([
                            'total_amount' => $requestAmount,
                            'expired_date' => $requestExpiry,
                            'provider_response_encrypted' => $response->payload,
                        ])->save();
                    } else {
                        $lockedOperation->forceFill([
                            'status' => BtnVaOperationStatus::Unknown,
                            'response_message' => 'Provider accepted Update VA but local state could not be verified.',
                            'completed_at' => null,
                        ])->save();
                    }

                    return;
                }

                $newBill = $lockedOperation->finance_bill_id === null ? null : FinanceBill::query()
                    ->where('tenant_id', $lockedOperation->tenant_id)
                    ->whereKey($lockedOperation->finance_bill_id)
                    ->lockForUpdate()
                    ->first();
                $newAttempt = $lockedOperation->finance_payment_attempt_id === null ? null : FinancePaymentAttempt::query()
                    ->where('tenant_id', $lockedOperation->tenant_id)
                    ->where('finance_bill_id', $lockedOperation->finance_bill_id)
                    ->whereKey($lockedOperation->finance_payment_attempt_id)
                    ->lockForUpdate()
                    ->first();
                $newTrxId = $lockedOperation->request_payload_encrypted['trxId'] ?? null;
                $newName = $lockedOperation->request_payload_encrypted['virtualAccountName'] ?? null;
                if (is_string($requestAmount)
                    && is_string($requestExpiry)
                    && is_string($newTrxId)
                    && is_string($newName)
                    && $newBill instanceof FinanceBill
                    && $newAttempt instanceof FinancePaymentAttempt
                    && $newAttempt->status === 'pending'
                    && ! $newAttempt->payment()->exists()
                    && ! $newBill->payments()->exists()
                    && in_array($newBill->status, ['issued', 'overdue'], true)) {
                    $previousAttemptId = $lockedOperation->previous_state_encrypted['finance_payment_attempt_id'] ?? null;
                    if (is_string($previousAttemptId) && $previousAttemptId !== (string) $newAttempt->getKey()) {
                        FinancePaymentAttempt::query()
                            ->where('tenant_id', $lockedOperation->tenant_id)
                            ->whereKey($previousAttemptId)
                            ->where('status', 'pending')
                            ->whereDoesntHave('payment')
                            ->update(['status' => 'cancelled']);
                    }
                    $lockedAccount->forceFill([
                        'total_amount' => $requestAmount,
                        'expired_date' => $requestExpiry,
                        'trx_id' => $newTrxId,
                        'virtual_account_name' => $newName,
                        'finance_bill_id' => $newBill->getKey(),
                        'finance_payment_attempt_id' => $newAttempt->getKey(),
                        'status' => BtnVirtualAccountStatus::Active,
                        'provider_response_encrypted' => $response->payload,
                    ])->save();
                } else {
                    $lockedOperation->forceFill([
                        'status' => BtnVaOperationStatus::Unknown,
                        'response_message' => 'Provider accepted Update VA but local state could not be verified.',
                        'completed_at' => null,
                    ])->save();
                }
            } elseif ($status === BtnVaOperationStatus::Rejected && $operation->operation === 'create') {
                $lockedAccount->forceFill(['status' => BtnVirtualAccountStatus::Rejected])->save();

                if ($lockedOperation->finance_payment_attempt_id !== null) {
                    FinancePaymentAttempt::query()
                        ->where('tenant_id', $lockedOperation->tenant_id)
                        ->whereKey($lockedOperation->finance_payment_attempt_id)
                        ->where('status', 'pending')
                        ->whereDoesntHave('payment')
                        ->update(['status' => 'failed']);
                }
            } elseif ($status === BtnVaOperationStatus::Rejected && in_array($operation->operation, ['update', 'delete'], true)
                && $lockedOperation->finance_payment_attempt_id !== null) {
                FinancePaymentAttempt::query()
                    ->where('tenant_id', $lockedOperation->tenant_id)
                    ->whereKey($lockedOperation->finance_payment_attempt_id)
                    ->where('status', 'pending')
                    ->whereDoesntHave('payment')
                    ->update(['status' => 'failed']);
            }
        });

        $completedOperation = $operation->refresh();
        $updatedAccount = $account->refresh();
        $paymentAttemptStatus = $operation->finance_payment_attempt_id === null
            ? null
            : FinancePaymentAttempt::query()->whereKey($operation->finance_payment_attempt_id)->value('status');

        Log::info('BTN VA local state persisted after provider response.', [
            'operation_id' => $completedOperation->getKey(),
            'operation' => $completedOperation->operation,
            'operation_status' => $completedOperation->status->value,
            'provider_response_code' => $completedOperation->response_code,
            'va_id' => $updatedAccount->getKey(),
            'va_status' => $updatedAccount->status->value,
            'va_bill_id' => $updatedAccount->finance_bill_id,
            'va_payment_attempt_id' => $updatedAccount->finance_payment_attempt_id,
            'target_bill_id' => $completedOperation->finance_bill_id,
            'target_payment_attempt_id' => $completedOperation->finance_payment_attempt_id,
            'payment_attempt_status' => $paymentAttemptStatus,
        ]);

        return $completedOperation;
    }

    /**
     * @param  array<string, mixed>  $data
     * @param  array<string, mixed>  $requested
     */
    private function responseMatchesAccount(
        array $data,
        BtnVirtualAccount $account,
        array $requested = [],
        bool $requiresTotalAmount = true,
    ): bool {
        $totalAmount = $data['totalAmount'] ?? null;
        $expectedTrxId = $requested['trxId'] ?? $account->trx_id;

        return isset($data['partnerServiceId'], $data['trxId'], $data['virtualAccountNo'], $data['customerNo'])
            && trim((string) $data['partnerServiceId']) === trim($account->partner_service_id)
            && (string) $data['trxId'] === $expectedTrxId
            && trim((string) $data['virtualAccountNo']) === $account->virtual_account_no
            && trim((string) $data['customerNo']) === $account->customer_no
            && (! $requiresTotalAmount
                || (is_array($totalAmount) && ($totalAmount['currency'] ?? null) === $account->currency));
    }

    /** @param array<string, mixed> $data */
    private function inquiryConfirmsFullPayment(array $data, BtnVirtualAccount $account): bool
    {
        $totalAmount = $data['totalAmount'] ?? null;
        $totalAmountValue = is_array($totalAmount) && is_string($totalAmount['value'] ?? null)
            ? $totalAmount['value']
            : null;
        $paidBill = $this->inquiryPaidBill($data);
        $paidBillCents = BtnPaymentAmount::cents($paidBill);
        $totalAmountCents = BtnPaymentAmount::cents($totalAmountValue);

        return $paidBillCents !== null
            && $totalAmountCents !== null
            && $totalAmountCents > 0
            && $paidBillCents === $totalAmountCents
            && $totalAmountCents === BtnPaymentAmount::cents((string) $account->total_amount);
    }

    /** @param array<string, mixed> $data */
    private function inquiryPaidBill(array $data): ?string
    {
        $additionalInfo = $data['additionalInfo'] ?? null;
        $paidBill = $data['paidBill'] ?? (is_array($additionalInfo) ? ($additionalInfo['paidBill'] ?? null) : null);

        return is_string($paidBill) ? $paidBill : null;
    }

    /** @param array<string, mixed> $data */
    private function inquiryPaymentDate(array $data): ?string
    {
        $additionalInfo = $data['additionalInfo'] ?? null;
        $paymentDate = $data['paymentDate'] ?? (is_array($additionalInfo) ? ($additionalInfo['paymentDate'] ?? null) : null);

        return is_string($paymentDate) ? $paymentDate : null;
    }

    /** @param array<string, mixed> $data
     * @param  array<string, mixed>  $request
     */
    private function statusResponseMatchesAccount(array $data, BtnVirtualAccount $account, array $request): bool
    {
        $paidAmount = $data['paidAmount'] ?? null;
        $totalAmount = $data['totalAmount'] ?? null;
        $flag = $data['paymentFlagStatus'] ?? null;

        return isset($data['partnerServiceId'], $data['customerNo'], $data['virtualAccountNo'], $data['inquiryRequestId'])
            && is_array($paidAmount)
            && is_array($totalAmount)
            && is_string($paidAmount['value'] ?? null)
            && BtnPaymentAmount::cents($paidAmount['value']) !== null
            && ($paidAmount['currency'] ?? null) === 'IDR'
            && is_string($totalAmount['value'] ?? null)
            && BtnPaymentAmount::cents($totalAmount['value']) === BtnPaymentAmount::cents((string) $account->total_amount)
            && ($totalAmount['currency'] ?? null) === 'IDR'
            && is_string($flag)
            && preg_match('/^\\d{2}$/', $flag) === 1
            && trim((string) $data['partnerServiceId']) === trim($account->partner_service_id)
            && trim((string) $data['customerNo']) === trim($account->customer_no)
            && trim((string) $data['virtualAccountNo']) === $account->virtual_account_no
            && (string) $data['inquiryRequestId'] === ($request['inquiryRequestId'] ?? null)
            && (! isset($request['paymentRequestId']) || (string) ($data['paymentRequestId'] ?? '') === (string) $request['paymentRequestId']);
    }

    /** @param array<string, mixed> $observedData */
    private function reconcileMatchingUnresolvedOperations(BtnVirtualAccount $account, BtnVaOperation $inquiry, array $observedData): void
    {
        $unresolvedInquiryOperations = $account->operations()
            ->where('operation', 'inquiry')
            ->where('status', BtnVaOperationStatus::Unknown->value)
            ->whereKeyNot($inquiry->getKey())
            ->whereNotNull('sent_at')
            ->where('sent_at', '<=', $inquiry->sent_at)
            ->lockForUpdate()
            ->get();

        foreach ($unresolvedInquiryOperations as $unresolvedInquiryOperation) {
            $unresolvedInquiryOperation->forceFill([
                'status' => BtnVaOperationStatus::Reconciled,
                'response_code' => $inquiry->response_code,
                'response_message' => 'A later successful Inquiry VA observation superseded the unresolved read-only Inquiry.',
                'response_payload_encrypted' => $inquiry->response_payload_encrypted,
                'completed_at' => now(),
            ])->save();

            Log::info('BTN unknown Inquiry operation reconciled by a later successful Inquiry VA.', [
                'inquiry_operation_id' => $unresolvedInquiryOperation->getKey(),
                'reconciling_inquiry_operation_id' => $inquiry->getKey(),
                'va_id' => $account->getKey(),
                'bill_id' => $account->finance_bill_id,
                'inquiry_response_code' => $inquiry->response_code,
            ]);
        }

        $unresolvedStatusOperations = $account->operations()
            ->where('operation', 'status')
            ->where('status', BtnVaOperationStatus::Unknown->value)
            ->whereNotNull('sent_at')
            ->where('sent_at', '<=', $inquiry->sent_at)
            ->lockForUpdate()
            ->get();

        foreach ($unresolvedStatusOperations as $unresolvedStatusOperation) {
            $unresolvedStatusOperation->forceFill([
                'status' => BtnVaOperationStatus::Reconciled,
                'response_code' => $inquiry->response_code,
                'response_message' => 'A later successful Inquiry VA observation resolved the unknown Status operation.',
                'response_payload_encrypted' => $inquiry->response_payload_encrypted,
                'completed_at' => now(),
            ])->save();

            Log::info('BTN unknown Status operation reconciled by a later successful Inquiry VA.', [
                'status_operation_id' => $unresolvedStatusOperation->getKey(),
                'inquiry_operation_id' => $inquiry->getKey(),
                'va_id' => $account->getKey(),
                'bill_id' => $account->finance_bill_id,
                'inquiry_response_code' => $inquiry->response_code,
            ]);
        }

        $observedAmount = $observedData['totalAmount']['value'] ?? null;
        $observedExpiry = $observedData['expiredDate'] ?? null;
        if (! is_string($observedAmount) || ! is_string($observedExpiry)) {
            return;
        }

        $unresolvedOperations = $account->operations()
            ->whereKeyNot($inquiry->getKey())
            ->whereIn('operation', ['create', 'update'])
            ->whereIn('status', [BtnVaOperationStatus::Prepared, BtnVaOperationStatus::Sending, BtnVaOperationStatus::Unknown])
            ->lockForUpdate()
            ->get();

        foreach ($unresolvedOperations as $unresolvedOperation) {
            $requestedAmount = $unresolvedOperation->request_payload_encrypted['totalAmount']['value'] ?? null;
            $requestedExpiry = $unresolvedOperation->request_payload_encrypted['expiredDate'] ?? null;
            if (! is_string($requestedAmount)
                || BtnPaymentAmount::cents($requestedAmount) !== BtnPaymentAmount::cents($observedAmount)
                || ($requestedExpiry !== null && $requestedExpiry !== $observedExpiry)) {
                continue;
            }

            $unresolvedOperation->forceFill([
                'status' => BtnVaOperationStatus::Reconciled,
                'response_message' => 'Provider VA state confirmed by a matching Inquiry VA observation.',
                'response_payload_encrypted' => $inquiry->response_payload_encrypted,
                'completed_at' => now(),
            ])->save();
        }
    }

    private function hasConflictingPaymentAttempt(BtnVirtualAccount $account, FinanceBill $bill): bool
    {
        $pendingAttempts = $bill->paymentAttempts()->where('status', 'pending');
        if ($account->finance_payment_attempt_id === null) {
            return $pendingAttempts->exists();
        }

        $linkedAttempt = FinancePaymentAttempt::query()
            ->where('tenant_id', $bill->tenant_id)
            ->where('finance_bill_id', $bill->getKey())
            ->where('provider', 'btn_snap')
            ->where('status', 'pending')
            ->whereKey($account->finance_payment_attempt_id)
            ->exists();

        return ! $linkedAttempt || $pendingAttempts->whereKeyNot($account->finance_payment_attempt_id)->exists();
    }

    private function hasUnresolvedPaymentEvent(BtnVirtualAccount $account): bool
    {
        return DB::table('btn_payment_events')
            ->where('btn_va_lifecycle_account_id', $account->getKey())
            ->whereIn('processing_status', ['received', 'reconciliation_required', 'conflicting_duplicate'])
            ->exists();
    }

    private function payerIdentity(Student $student, CanonicalIdentity $identity, string $customerNo): BtnPayerIdentity
    {
        $payer = BtnPayerIdentity::query()
            ->where('canonical_identity_id', $identity->getKey())
            ->lockForUpdate()
            ->first();

        if ($payer !== null) {
            if ((string) $payer->canonical_identity_id !== (string) $identity->getKey()
                || $payer->payer_type !== 'student') {
                throw new BtnSnapException('Registered BTN payer identity does not match the Student.');
            }

            if ($payer->customer_no !== $customerNo) {
                $payer->forceFill(['customer_no' => $customerNo])->save();
            }

            return $payer;
        }

        return BtnPayerIdentity::query()->create([
            'canonical_identity_id' => $identity->getKey(),
            'payer_type' => 'student',
            'payer_id' => $student->getKey(),
            'customer_no' => $customerNo,
        ]);
    }

    private function assertPaymentReadiness(DeploymentMode $mode): void
    {
        $readiness = app(BtnPaymentReadiness::class)->evaluate($mode);
        if (! $readiness->ready) {
            throw new BtnSnapException('BTN payment operations are not ready.');
        }
    }

    private function assertMerchantPrefix(): void
    {
        $prefix = config('btn.partner_service_id');
        if (! is_string($prefix) || preg_match('/^\d{5}$/', $prefix) !== 1) {
            throw new BtnSnapException('Configured BTN partner service prefix must contain exactly five digits.');
        }
    }

    private function partnerServiceIdForAccount(BtnVirtualAccount $account): string
    {
        $configuredPrefix = config('btn.partner_service_id');
        if (! is_string($configuredPrefix)
            || preg_match('/^\d{5}$/', $configuredPrefix) !== 1
            || trim($account->partner_service_id) !== $configuredPrefix) {
            throw new BtnSnapException('Configured BTN_PARTNER_SERVICE_ID does not match the VA merchant snapshot.');
        }

        return $configuredPrefix;
    }

    private function assertSnapshotCurrent(BtnVirtualAccount $account, PlatformSetting $setting): void
    {
        if ($setting->mode()?->value !== $account->deployment_mode
            || $setting->version !== $account->deployment_mode_version) {
            throw new BtnSnapException('VA routing snapshot is no longer current; use historical merchant reconciliation.');
        }
    }

    private function assertMerchantSnapshotCurrent(BtnVirtualAccount $account): void
    {
        $configuredMerchant = BtnCredentialMetadata::forMode(DeploymentMode::from($account->deployment_mode));
        if (BtnCredentialOwnerType::tryFrom($account->merchant_owner_type) !== $configuredMerchant->ownerType
            || $account->merchant_owner_tenant_id !== $configuredMerchant->tenantId
            || $account->merchant_owner_key !== $configuredMerchant->ownerKey) {
            throw new BtnSnapException('VA merchant identity snapshot does not match the configured merchant; use historical merchant reconciliation.');
        }
    }

    private function outstandingAmount(FinanceBill $bill): string
    {
        $outstanding = round((float) $bill->amount_due - (float) $bill->payments()->sum('amount_paid'), 2);
        if ($outstanding <= 0) {
            throw new BtnSnapException('Student invoice has no outstanding amount.');
        }

        $amount = number_format($outstanding, 2, '.', '');
        $this->validateAmount($amount);

        return $amount;
    }

    private function validateCreateFields(string $name, string $payment, string $description, string $amount): void
    {
        if ($name === '' || mb_strlen($name) > 30
            || mb_strlen($payment) > 40
            || mb_strlen($description) > 60) {
            throw new BtnSnapException('BTN Create VA text fields exceed documented limits.');
        }

        $this->validateAmount($amount);
    }

    private function validateAmount(string $amount): void
    {
        if (preg_match('/^(?:0|[1-9]\d{0,18})\.\d{2}$/', $amount) !== 1 || strlen($amount) > 21 || (float) $amount <= 0) {
            throw new BtnSnapException('BTN amount must be a positive decimal with two fractional digits and at most 21 characters.');
        }
    }

    private function validateIdempotencyKey(string $key): void
    {
        if (preg_match('/^[A-Za-z0-9._:-]{1,120}$/', $key) !== 1) {
            throw new BtnSnapException('BTN idempotency key is invalid.');
        }
    }

    private function uniqueNumericId(int $length): string
    {
        $value = '';
        while (strlen($value) < $length) {
            $value .= (string) random_int(0, 9);
        }

        if ($value !== '' && $value[0] === '0') {
            $value[0] = (string) random_int(1, 9);
        }

        return $value;
    }

    private function createIdempotencyKeyAfterDelete(string $idempotencyKey): string
    {
        return 'delete-create:' . hash('sha256', $idempotencyKey);
    }

    private function safeProviderMessage(?string $responseCode, ?string $providerMessage = null): string
    {
        return match ($responseCode) {
            '2002700', '2003000', '2002800', '2002600' => 'Request has been processed successfully.',
            '4043014' => 'Paid Bill.',
            '4012701', '4013001', '4012801', '4012601' => 'BTN access token was rejected.',
            '4042602' => 'Invalid Routing.',
            '4042811' => 'Invalid Virtual Account.',
            '4042814' => 'Paid Bill.',
            '4002702' => 'Invalid Mandatory Field additionalInfo paymentCode; BTN v2.04 lists paymentCode optional.',
            '4002701', '4002801' => is_string($providerMessage)
                && strlen($providerMessage) <= 60
                && preg_match('/^Invalid Field Format [A-Za-z]+$/', $providerMessage) === 1
                    ? $providerMessage
                    : 'BTN rejected the format of a request field.',
            default => 'BTN provider returned a response requiring review.',
        };
    }
}
