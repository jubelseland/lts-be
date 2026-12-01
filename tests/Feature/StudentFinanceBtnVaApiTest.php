<?php

use App\Actions\Finance\CreateFinanceBill;
use App\DTOs\VerifiedBtnPaymentNotification;
use App\Enums\BtnVaOperationStatus;
use App\Enums\BtnVirtualAccountStatus;
use App\Enums\CanonicalIdentityKind;
use App\Enums\DeploymentMode;
use App\Models\BillType;
use App\Models\BtnCredentialOwnershipConfirmation;
use App\Models\BtnVaInquiry;
use App\Models\BtnVaOperation;
use App\Models\BtnVirtualAccount;
use App\Models\CanonicalIdentity;
use App\Models\FinanceBill;
use App\Models\FinancePayment;
use App\Models\FinancePaymentAttempt;
use App\Models\IdentityPhone;
use App\Models\PaymentMethod;
use App\Models\PlatformSetting;
use App\Models\Role;
use App\Models\Student;
use App\Models\Tenant;
use App\Models\TenantBtnGiroDestination;
use App\Models\User;
use App\Services\BtnCredentialFingerprint;
use App\Services\BtnPaymentEventProcessor;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;

beforeEach(function (): void {
    config([
        'phone_registry.writes_enabled' => false,
        'btn.base_url' => 'https://devapi.btn.co.id',
        'btn.institution_code' => '9333',
        'btn.oauth_id' => 'test-oauth-id',
        'btn.api_key' => 'test-partner-id',
        'btn.api_secret' => 'test-api-secret',
        'btn.origin' => 'https://ssb.example.test',
        'btn.channel_id' => '00001',
        'btn.partner_service_id' => '93333',
        'btn.timeout' => 8,
        'btn.connect_timeout' => 2,
        'btn.token_cache_safety_margin' => 30,
    ]);

    [$this->btnPrivateKeyPath, $this->btnPublicKeyPath] = makeStudentFinanceBtnApiKeyPair();
    config([
        'btn.private_key_path' => $this->btnPrivateKeyPath,
        'btn.public_key_path' => $this->btnPublicKeyPath,
    ]);

    PlatformSetting::query()->whereKey(1)->update([
        'deployment_mode' => DeploymentMode::DedicatedTenant->value,
        'version' => 3,
        'btn_provider_enabled' => true,
    ]);

    foreach (DeploymentMode::cases() as $mode) {
        BtnCredentialOwnershipConfirmation::query()->create([
            'deployment_mode' => $mode->value,
            'credential_fingerprint' => app(BtnCredentialFingerprint::class)->current(),
            'confirmed_by_platform_user_id' => null,
            'confirmed_at' => now(),
        ]);
    }

    $this->createResponseCode = '2002700';
    $this->createResponseHttpStatus = 200;
    $this->throwCreateConnectionFailure = false;
    $this->createRequestCount = 0;
    $this->createRequestUrls = [];
    $this->updateRequestCount = 0;
    $this->updateResponseCode = '2002800';
    $this->updateResponseHttpStatus = 200;
    $this->deleteRequestCount = 0;
    $this->deleteResponseCode = '2003100';
    $this->deleteResponseHttpStatus = 200;
    $this->statusRequestCount = 0;
    $this->inquiryRequestCount = 0;
    $this->inquiryResponseCode = '2003000';
    $this->inquiryResponseHttpStatus = 200;
    $this->inquiryPaidBill = '0';
    $this->inquiryPaymentDate = '';
    $this->statusPaymentFlag = '01';
    $this->statusPaidAmount = '0.00';
    $this->statusResponseCode = '2002600';

    Http::fake(function (Request $request): mixed {
        if (str_ends_with($request->url(), '/access-token/b2b')) {
            return Http::response([
                'responseCode' => '2007300',
                'responseMessage' => 'Successful',
                'accessToken' => 'test-student-billing-token',
                'tokenType' => 'Bearer',
                'expiresIn' => '900',
            ]);
        }

        if (str_ends_with($request->url(), '/transfer-va/create-va')) {
            $this->createRequestCount++;
            $this->createRequestUrls[] = $request->url();
        }

        if (str_ends_with($request->url(), '/transfer-va/update-va')) {
            $this->updateRequestCount++;
        }

        if (str_ends_with($request->url(), '/transfer-va/delete-va')) {
            $this->deleteRequestCount++;
            $payload = $request->data();

            return Http::response([
                'responseCode' => $this->deleteResponseCode,
                'responseMessage' => $this->deleteResponseCode === '2003100'
                    ? 'Request has been processed successfully'
                    : 'Invalid Virtual Account',
                ...($this->deleteResponseCode === '2003100' ? [
                    'virtualAccountData' => [
                        'partnerServiceId' => $payload['partnerServiceId'],
                        'customerNo' => $payload['customerNo'],
                        'virtualAccountNo' => $payload['virtualAccountNo'],
                        'trxId' => $payload['trxId'],
                    ],
                ] : []),
            ], $this->deleteResponseHttpStatus);
        }

        if (str_ends_with($request->url(), '/transfer-va/status')) {
            $this->statusRequestCount++;
            $payload = $request->data();

            $response = [
                'responseCode' => $this->statusResponseCode,
                'responseMessage' => 'Success',
                'virtualAccountData' => [
                    'partnerServiceId' => $payload['partnerServiceId'],
                    'customerNo' => $payload['customerNo'],
                    'virtualAccountNo' => $payload['virtualAccountNo'],
                    'inquiryRequestId' => $payload['inquiryRequestId'],
                    'paidAmount' => ['value' => $this->statusPaidAmount, 'currency' => 'IDR'],
                    'totalAmount' => ['value' => '1200.50', 'currency' => 'IDR'],
                    'transactionDate' => now()->toIso8601String(),
                    'referenceNo' => 'STATUS-REFERENCE',
                    'paymentFlagStatus' => $this->statusPaymentFlag,
                    'paymentFlagReason' => [
                        'english' => $this->statusPaymentFlag === '00' ? 'Success' : 'Transaction Incomplete',
                        'indonesia' => $this->statusPaymentFlag === '00' ? 'Sukses' : 'Transaksi Belum Selesai',
                    ],
                ],
            ];
            if (isset($payload['paymentRequestId'])) {
                $response['virtualAccountData']['paymentRequestId'] = $payload['paymentRequestId'];
            }

            return Http::response($response);
        }

        if (str_ends_with($request->url(), '/transfer-va/inquiry-va')) {
            $this->inquiryRequestCount++;
            $payload = $request->data();
            $account = BtnVirtualAccount::query()->where('trx_id', $payload['trxId'])->firstOrFail();

            return Http::response([
                'responseCode' => $this->inquiryResponseCode,
                'responseMessage' => $this->inquiryResponseCode === '4043014' ? 'Paid Bill' : 'Successful',
                'virtualAccountData' => [
                    'partnerServiceId' => $payload['partnerServiceId'],
                    'customerNo' => $payload['customerNo'],
                    'virtualAccountNo' => $payload['virtualAccountNo'],
                    'trxId' => $payload['trxId'],
                    'totalAmount' => ['value' => (string) $account->total_amount, 'currency' => 'IDR'],
                    'additionalInfo' => [
                        'paidBill' => $this->inquiryPaidBill,
                        'paymentDate' => $this->inquiryPaymentDate,
                    ],
                ],
            ], $this->inquiryResponseHttpStatus);
        }

        if ($this->throwCreateConnectionFailure && str_ends_with($request->url(), '/transfer-va/create-va')) {
            throw new ConnectionException('Mocked BTN connection failure');
        }

        $isUpdateRequest = str_ends_with($request->url(), '/transfer-va/update-va');
        $responseCode = $isUpdateRequest ? $this->updateResponseCode : $this->createResponseCode;
        if ($responseCode !== ($isUpdateRequest ? '2002800' : '2002700')) {
            $responseHttpStatus = $isUpdateRequest ? $this->updateResponseHttpStatus : $this->createResponseHttpStatus;

            return Http::response([
                'responseCode' => $responseCode,
                'responseMessage' => match ($responseCode) {
                    '4002801' => 'Invalid Field Format paymentCode',
                    '4042814' => 'Paid Bill',
                    default => 'Mocked provider rejection',
                },
            ], $responseHttpStatus);
        }

        $payload = $request->data();
        $successCode = $isUpdateRequest ? '2002800' : '2002700';

        return Http::response([
            'responseCode' => $successCode,
            'responseMessage' => 'Request has been processed successfully',
            'virtualAccountData' => [
                'partnerServiceId' => $payload['partnerServiceId'],
                'customerNo' => $payload['customerNo'],
                'virtualAccountNo' => $payload['virtualAccountNo'],
                'trxId' => $payload['trxId'],
                'virtualAccountName' => $payload['virtualAccountName'],
                'totalAmount' => $payload['totalAmount'],
                'virtualAccountTrxType' => $payload['virtualAccountTrxType'],
            ],
        ]);
    });
});

it('waits for callback settlement before creating a new VA generation for the next invoice', function (): void {
    [$tenant, $user, $student, $firstBill] = studentFinanceBtnApiBill();
    $token = $user->createToken('student-finance-update')->plainTextToken;

    $this->withToken($token)
        ->postJson('/api/v1/pwa/student/bills/' . $firstBill->id . '/payment', ['payment_method' => 'btn_va'], [
            'Idempotency-Key' => 'student-pay:first-invoice',
        ])
        ->assertOk()
        ->assertJsonPath('data.payment_status', 'active');

    $firstAccount = BtnVirtualAccount::query()->where('finance_bill_id', $firstBill->id)->firstOrFail();
    $firstTrxId = $firstAccount->trx_id;
    $firstAttempt = FinancePaymentAttempt::query()->where('finance_bill_id', $firstBill->id)->firstOrFail();
    $createOperation = BtnVaOperation::query()
        ->where('finance_bill_id', $firstBill->id)
        ->where('operation', 'create')
        ->firstOrFail();
    $unknownStatusOperation = $createOperation->replicate();
    $unknownStatusOperation->forceFill([
        'operation' => 'status',
        'idempotency_key' => 'student-pay:prior-unknown-status',
        'external_id' => substr(hash('sha256', (string) $firstBill->getKey() . ':prior-unknown-status'), 0, 32),
        'status' => BtnVaOperationStatus::Unknown,
        'response_code' => null,
        'response_message' => 'BTN provider returned a response requiring review.',
        'request_payload_encrypted' => ['inquiryRequestId' => 'prior-unknown-status-request'],
        'response_payload_encrypted' => null,
        'sent_at' => now()->subMinute(),
        'completed_at' => null,
    ])->save();
    $this->inquiryResponseCode = '4043014';
    $this->inquiryResponseHttpStatus = 404;
    $this->inquiryPaidBill = (string) $firstAccount->total_amount;
    $this->inquiryPaymentDate = now()->toIso8601String();
    $nextBill = FinanceBill::factory()->create([
        'tenant_id' => $tenant->id,
        'student_id' => $student->id,
        'bill_type_id' => $firstBill->bill_type_id,
        'title' => ['id' => 'Iuran Lanjutan', 'en' => 'Next Fee'],
        'original_amount' => 1500,
        'amount_due' => 1500,
        'status' => 'issued',
    ]);

    $this->withToken($token)
        ->postJson('/api/v1/pwa/student/bills/' . $nextBill->id . '/payment', ['payment_method' => 'btn_va'], [
            'Idempotency-Key' => 'student-pay:next-invoice-before-callback',
        ])
        ->assertStatus(409)
        ->assertJsonPath('error_code', 'BTN_PREVIOUS_INVOICE_RECONCILIATION_REQUIRED');

    expect($firstAttempt->refresh()->status)->toBe('pending')
        ->and($firstBill->refresh()->status)->toBe('issued')
        ->and(FinancePayment::query()->where('finance_bill_id', $firstBill->id)->count())->toBe(0);

    $firstPaymentEvent = app(BtnPaymentEventProcessor::class)->process(VerifiedBtnPaymentNotification::fromTestFixture([
        'merchantOwnerType' => $firstAccount->merchant_owner_type,
        'merchantOwnerKey' => $firstAccount->merchant_owner_key,
        'partnerServiceId' => $firstAccount->partner_service_id,
        'customerNo' => $firstAccount->customer_no,
        'virtualAccountNo' => $firstAccount->wire_virtual_account_no,
        'paymentRequestId' => 'previous-invoice-callback-1',
        'trxId' => $firstTrxId,
        'paidAmount' => (string) $firstAccount->total_amount,
        'paidCurrency' => 'IDR',
        'totalAmount' => (string) $firstAccount->total_amount,
        'totalCurrency' => 'IDR',
        'trxDateTime' => now()->toIso8601String(),
    ]));

    expect($firstPaymentEvent->processing_status)->toBe('processed')
        ->and($firstAttempt->refresh()->status)->toBe('paid')
        ->and($firstBill->refresh()->status)->toBe('paid');

    $this->withToken($token)
        ->postJson('/api/v1/pwa/student/bills/' . $nextBill->id . '/payment', ['payment_method' => 'btn_va'], [
            'Idempotency-Key' => 'student-pay:next-invoice-after-callback',
        ])
        ->assertOk()
        ->assertJsonPath('data.payment_status', 'active')
        ->assertJsonPath('data.latest_operation', 'create');

    $newAccount = BtnVirtualAccount::query()->where('finance_bill_id', $nextBill->id)->firstOrFail();
    $firstAccount->refresh();
    $newAccount->refresh();
    $createOperation = BtnVaOperation::query()
        ->where('finance_bill_id', $nextBill->id)
        ->where('operation', 'create')
        ->firstOrFail();
    $previousInquiryOperation = BtnVaOperation::query()
        ->where('btn_va_lifecycle_account_id', $firstAccount->getKey())
        ->where('operation', 'inquiry')
        ->where('finance_bill_id', $firstBill->getKey())
        ->where('finance_payment_attempt_id', $firstAttempt->getKey())
        ->firstOrFail();
    $createRequest = collect(Http::recorded())
        ->map(fn (array $pair): Request => $pair[0])
        ->filter(fn (Request $request): bool => str_ends_with($request->url(), '/transfer-va/create-va'))
        ->last();

    expect($this->createRequestCount)->toBe(2)
        ->and($this->deleteRequestCount)->toBe(0)
        ->and($this->inquiryRequestCount)->toBe(1)
        ->and($this->updateRequestCount)->toBe(0)
        ->and($firstAccount->getKey())->not->toBe($newAccount->getKey())
        ->and($firstAccount->finance_bill_id)->toBe($firstBill->id)
        ->and($firstAccount->status)->toBe(BtnVirtualAccountStatus::Inactive)
        ->and($newAccount->finance_bill_id)->toBe($nextBill->id)
        ->and($newAccount->status)->toBe(BtnVirtualAccountStatus::Active)
        ->and($newAccount->generation)->toBe($firstAccount->generation + 1)
        ->and($newAccount->virtual_account_no)->toBe($firstAccount->virtual_account_no)
        ->and($newAccount->finance_payment_attempt_id)->toBe($createOperation->finance_payment_attempt_id)
        ->and($newAccount->trx_id)->not->toBe($firstTrxId)
        ->and($firstAttempt->refresh()->status)->toBe('paid')
        ->and($unknownStatusOperation->refresh()->status)->toBe(BtnVaOperationStatus::Reconciled)
        ->and((string) $previousInquiryOperation->finance_bill_id)->toBe((string) $firstBill->getKey())
        ->and((string) $previousInquiryOperation->finance_payment_attempt_id)->toBe((string) $firstAttempt->getKey())
        ->and($createOperation->status)->toBe(BtnVaOperationStatus::Succeeded)
        ->and($createRequest)->toBeInstanceOf(Request::class)
        ->and($createRequest->data()['partnerServiceId'])->toBe('93333')
        ->and($createRequest->data()['virtualAccountNo'])->toBe($firstAccount->virtual_account_no)
        ->and($createRequest->data()['trxId'])->not->toBe($firstTrxId)
        ->and(BtnVirtualAccount::query()->where('btn_payer_identity_id', $firstAccount->btn_payer_identity_id)->count())->toBe(2)
        ->and(FinancePayment::query()->whereIn('finance_bill_id', [$firstBill->id, $nextBill->id])->count())->toBe(1)
        ->and(FinancePayment::query()->where('finance_bill_id', $firstBill->id)->value('amount_paid'))->toBe('1200.50')
        ->and($firstBill->refresh()->status)->toBe('paid')
        ->and(FinancePaymentAttempt::query()->where('finance_bill_id', $nextBill->id)->value('status'))->toBe('pending');

    $oldReferenceEvent = VerifiedBtnPaymentNotification::fromTestFixture([
        'merchantOwnerType' => $firstAccount->merchant_owner_type,
        'merchantOwnerKey' => $firstAccount->merchant_owner_key,
        'partnerServiceId' => $firstAccount->partner_service_id,
        'customerNo' => $firstAccount->customer_no,
        'virtualAccountNo' => $firstAccount->virtual_account_no,
        'paymentRequestId' => 'old-reference-event-1',
        'trxId' => $firstTrxId,
        'paidAmount' => '1200.50',
        'paidCurrency' => 'IDR',
        'totalAmount' => '1200.50',
        'totalCurrency' => 'IDR',
    ]);
    $oldReferenceResult = app(BtnPaymentEventProcessor::class)->process($oldReferenceEvent);
    expect($oldReferenceResult->error_code)->toBe('virtual_account_not_confirmed_active')
        ->and(FinancePayment::query()->whereIn('finance_bill_id', [$firstBill->id, $nextBill->id])->count())->toBe(1);

    $newReferenceEvent = VerifiedBtnPaymentNotification::fromTestFixture([
        'merchantOwnerType' => $newAccount->merchant_owner_type,
        'merchantOwnerKey' => $newAccount->merchant_owner_key,
        'partnerServiceId' => $newAccount->partner_service_id,
        'customerNo' => $newAccount->customer_no,
        'virtualAccountNo' => $newAccount->virtual_account_no,
        'paymentRequestId' => 'new-reference-event-1',
        'trxId' => $newAccount->trx_id,
        'paidAmount' => '1500.00',
        'paidCurrency' => 'IDR',
        'totalAmount' => '1500.00',
        'totalCurrency' => 'IDR',
    ]);
    $newReferenceResult = app(BtnPaymentEventProcessor::class)->process($newReferenceEvent);
    expect($newReferenceResult->processing_status)->toBe('processed')
        ->and($newReferenceResult->finance_bill_id)->toBe($nextBill->id)
        ->and($firstBill->refresh()->status)->toBe('paid')
        ->and($nextBill->refresh()->status)->toBe('paid');

    $this->withToken($token)
        ->getJson('/api/v1/pwa/student/bills/' . $firstBill->id . '/payment-status')
        ->assertOk()
        ->assertJsonPath('data.payment_status', 'paid')
        ->assertJsonPath('data.payment_attempt_status', 'paid');
});

it('reconciles an unknown prior inquiry with a fresh provider inquiry before switching invoices', function (): void {
    [$tenant, $user, $student, $firstBill] = studentFinanceBtnApiBill();
    $token = $user->createToken('student-finance-inquiry-reconciliation')->plainTextToken;

    $this->withToken($token)
        ->postJson('/api/v1/pwa/student/bills/' . $firstBill->id . '/payment', ['payment_method' => 'btn_va'], [
            'Idempotency-Key' => 'student-pay:inquiry-reconciliation-first',
        ])
        ->assertOk()
        ->assertJsonPath('data.payment_status', 'active');

    $account = BtnVirtualAccount::query()->where('finance_bill_id', $firstBill->id)->firstOrFail();
    $createOperation = BtnVaOperation::query()
        ->where('finance_bill_id', $firstBill->id)
        ->where('operation', 'create')
        ->firstOrFail();
    $unknownInquiry = $createOperation->replicate();
    $unknownInquiry->forceFill([
        'operation' => 'inquiry',
        'idempotency_key' => 'student-pay:prior-unknown-inquiry',
        'external_id' => substr(hash('sha256', (string) $firstBill->getKey() . ':prior-unknown-inquiry'), 0, 32),
        'status' => BtnVaOperationStatus::Unknown,
        'response_code' => '2003000',
        'response_message' => 'Inquiry response did not match the invoice snapshot.',
        'request_payload_encrypted' => [
            'partnerServiceId' => $account->partner_service_id,
            'customerNo' => $account->customer_no,
            'virtualAccountNo' => $account->wire_virtual_account_no,
            'trxId' => $account->trx_id,
        ],
        'response_payload_encrypted' => null,
        'sent_at' => now()->subMinute(),
        'completed_at' => null,
    ])->save();
    $nextBill = FinanceBill::factory()->create([
        'tenant_id' => $tenant->id,
        'student_id' => $student->id,
        'bill_type_id' => $firstBill->bill_type_id,
        'title' => ['id' => 'Tagihan Tujuan', 'en' => 'Target Fee'],
        'original_amount' => 1500,
        'amount_due' => 1500,
        'status' => 'issued',
    ]);

    $this->withToken($token)
        ->postJson('/api/v1/pwa/student/bills/' . $nextBill->id . '/payment', ['payment_method' => 'btn_va'], [
            'Idempotency-Key' => 'student-pay:inquiry-reconciliation-next',
        ])
        ->assertOk()
        ->assertJsonPath('data.invoice_id', $nextBill->id)
        ->assertJsonPath('data.payment_status', 'active')
        ->assertJsonPath('data.latest_operation', 'update');

    expect($unknownInquiry->refresh()->status)->toBe(BtnVaOperationStatus::Reconciled)
        ->and($this->inquiryRequestCount)->toBe(1)
        ->and($this->updateRequestCount)->toBe(1);
});

it('does not inquire or redirect a VA while an update operation is still in flight', function (): void {
    [$tenant, $user, $student, $firstBill] = studentFinanceBtnApiBill();
    $token = $user->createToken('student-finance-update-in-flight')->plainTextToken;

    $this->withToken($token)
        ->postJson('/api/v1/pwa/student/bills/' . $firstBill->id . '/payment', ['payment_method' => 'btn_va'], [
            'Idempotency-Key' => 'student-pay:update-in-flight-first',
        ])
        ->assertOk()
        ->assertJsonPath('data.payment_status', 'active');

    $account = BtnVirtualAccount::query()->where('finance_bill_id', $firstBill->id)->firstOrFail();
    $createOperation = BtnVaOperation::query()
        ->where('finance_bill_id', $firstBill->id)
        ->where('operation', 'create')
        ->firstOrFail();
    $inFlightUpdate = $createOperation->replicate();
    $inFlightUpdate->forceFill([
        'operation' => 'update',
        'idempotency_key' => 'student-pay:prior-in-flight-update',
        'external_id' => substr(hash('sha256', (string) $firstBill->getKey() . ':prior-in-flight-update'), 0, 32),
        'status' => BtnVaOperationStatus::Sending,
        'request_payload_encrypted' => [
            'partnerServiceId' => $account->partner_service_id,
            'customerNo' => $account->customer_no,
            'virtualAccountNo' => $account->wire_virtual_account_no,
            'trxId' => $account->trx_id,
            'totalAmount' => ['value' => (string) $account->total_amount, 'currency' => 'IDR'],
        ],
        'response_payload_encrypted' => null,
        'sent_at' => now(),
        'completed_at' => null,
    ])->save();
    $nextBill = FinanceBill::factory()->create([
        'tenant_id' => $tenant->id,
        'student_id' => $student->id,
        'bill_type_id' => $firstBill->bill_type_id,
        'title' => ['id' => 'Tagihan Selanjutnya', 'en' => 'Next Fee'],
        'original_amount' => 2500,
        'amount_due' => 2500,
        'status' => 'issued',
    ]);

    $this->withToken($token)
        ->postJson('/api/v1/pwa/student/bills/' . $nextBill->id . '/payment', ['payment_method' => 'btn_va'], [
            'Idempotency-Key' => 'student-pay:update-in-flight-next',
        ])
        ->assertStatus(409)
        ->assertJsonPath('error_code', 'BTN_PREVIOUS_INVOICE_CHECK_FAILED')
        ->assertJsonPath('errors.inquiry_request_sent', false);

    expect($inFlightUpdate->refresh()->status)->toBe(BtnVaOperationStatus::Sending)
        ->and($this->inquiryRequestCount)->toBe(0)
        ->and($this->updateRequestCount)->toBe(0)
        ->and(BtnVirtualAccount::query()->where('finance_bill_id', $nextBill->id)->doesntExist())->toBeTrue();
});

it('creates a new VA generation for each invoice after settlement without deleting prior VAs', function (): void {
    [$tenant, $user, $student, $firstBill] = studentFinanceBtnApiBill();
    $token = $user->createToken('student-multiple-stale-paid-vas')->plainTextToken;

    $this->withToken($token)
        ->postJson('/api/v1/pwa/student/bills/' . $firstBill->id . '/payment', ['payment_method' => 'btn_va'], [
            'Idempotency-Key' => 'student-pay:multiple-delete-first',
        ])
        ->assertOk();

    $firstAccount = BtnVirtualAccount::query()->where('finance_bill_id', $firstBill->id)->firstOrFail();
    app(BtnPaymentEventProcessor::class)->process(VerifiedBtnPaymentNotification::fromTestFixture([
        'merchantOwnerType' => $firstAccount->merchant_owner_type,
        'merchantOwnerKey' => $firstAccount->merchant_owner_key,
        'partnerServiceId' => $firstAccount->partner_service_id,
        'customerNo' => $firstAccount->customer_no,
        'virtualAccountNo' => $firstAccount->wire_virtual_account_no,
        'paymentRequestId' => 'multiple-first-invoice-callback',
        'trxId' => $firstAccount->trx_id,
        'paidAmount' => (string) $firstAccount->total_amount,
        'paidCurrency' => 'IDR',
        'totalAmount' => (string) $firstAccount->total_amount,
        'totalCurrency' => 'IDR',
        'trxDateTime' => now()->toIso8601String(),
    ]));
    $secondBill = FinanceBill::factory()->create([
        'tenant_id' => $tenant->id,
        'student_id' => $student->id,
        'bill_type_id' => $firstBill->bill_type_id,
        'title' => ['id' => 'Iuran Kedua', 'en' => 'Second Fee'],
        'original_amount' => 1500,
        'amount_due' => 1500,
        'status' => 'issued',
    ]);

    $this->withToken($token)
        ->postJson('/api/v1/pwa/student/bills/' . $secondBill->id . '/payment', ['payment_method' => 'btn_va'], [
            'Idempotency-Key' => 'student-pay:multiple-update-second',
        ])
        ->assertOk()
        ->assertJsonPath('data.payment_status', 'active')
        ->assertJsonPath('data.latest_operation', 'create');

    $secondAccount = BtnVirtualAccount::query()->where('finance_bill_id', $secondBill->id)->firstOrFail();
    app(BtnPaymentEventProcessor::class)->process(VerifiedBtnPaymentNotification::fromTestFixture([
        'merchantOwnerType' => $secondAccount->merchant_owner_type,
        'merchantOwnerKey' => $secondAccount->merchant_owner_key,
        'partnerServiceId' => $secondAccount->partner_service_id,
        'customerNo' => $secondAccount->customer_no,
        'virtualAccountNo' => $secondAccount->wire_virtual_account_no,
        'paymentRequestId' => 'multiple-second-invoice-callback',
        'trxId' => $secondAccount->trx_id,
        'paidAmount' => (string) $secondAccount->total_amount,
        'paidCurrency' => 'IDR',
        'totalAmount' => (string) $secondAccount->total_amount,
        'totalCurrency' => 'IDR',
        'trxDateTime' => now()->toIso8601String(),
    ]));
    $thirdBill = FinanceBill::factory()->create([
        'tenant_id' => $tenant->id,
        'student_id' => $student->id,
        'bill_type_id' => $firstBill->bill_type_id,
        'title' => ['id' => 'Iuran Ketiga', 'en' => 'Third Fee'],
        'original_amount' => 2000,
        'amount_due' => 2000,
        'status' => 'issued',
    ]);

    $this->withToken($token)
        ->postJson('/api/v1/pwa/student/bills/' . $thirdBill->id . '/payment', ['payment_method' => 'btn_va'], [
            'Idempotency-Key' => 'student-pay:multiple-update-third',
        ])
        ->assertOk()
        ->assertJsonPath('data.payment_status', 'active')
        ->assertJsonPath('data.invoice_id', $thirdBill->id)
        ->assertJsonPath('data.latest_operation', 'create');

    $thirdCreateOperations = BtnVaOperation::query()
        ->where('finance_bill_id', $thirdBill->id)
        ->where('operation', 'create')
        ->get();

    expect($thirdCreateOperations)->toHaveCount(1)
        ->and($thirdCreateOperations->pluck('idempotency_key')->unique())->toHaveCount(1)
        ->and(BtnVirtualAccount::query()->where('finance_bill_id', $thirdBill->id)->where('status', 'active')->exists())->toBeTrue();

    $this->withToken($token)
        ->postJson('/api/v1/pwa/student/bills/' . $thirdBill->id . '/payment', ['payment_method' => 'btn_va'], [
            'Idempotency-Key' => 'student-pay:multiple-update-third',
        ])
        ->assertOk()
        ->assertJsonPath('data.payment_status', 'active');

    expect(BtnVirtualAccount::query()->where('btn_payer_identity_id', $secondAccount->btn_payer_identity_id)->count())->toBe(3)
        ->and($this->createRequestCount)->toBe(3)
        ->and($this->updateRequestCount)->toBe(0)
        ->and(BtnVaOperation::query()->where('btn_payer_identity_id', $secondAccount->btn_payer_identity_id)->where('operation', 'update')->count())->toBe(0)
        ->and(BtnVaOperation::query()->where('operation', 'delete')->whereIn('finance_bill_id', [$secondBill->id, $thirdBill->id])->count())->toBe(0)
        ->and($firstBill->refresh()->status)->toBe('paid')
        ->and($secondBill->refresh()->status)->toBe('paid')
        ->and($thirdBill->refresh()->status)->toBe('issued')
        ->and(FinancePayment::query()->whereIn('finance_bill_id', [$firstBill->id, $secondBill->id, $thirdBill->id])->count())->toBe(2);
});

it('creates a new VA after callback settlement despite an unknown read-only Status operation', function (): void {
    [$tenant, $user, $student, $firstBill] = studentFinanceBtnApiBill();
    $token = $user->createToken('student-finance-redirect-after-unknown-status')->plainTextToken;

    $this->withToken($token)
        ->postJson('/api/v1/pwa/student/bills/' . $firstBill->id . '/payment', ['payment_method' => 'btn_va'], [
            'Idempotency-Key' => 'student-pay:unknown-status-initial-create',
        ])
        ->assertOk();

    $account = BtnVirtualAccount::query()->where('finance_bill_id', $firstBill->id)->firstOrFail();
    $this->withToken($token)
        ->postJson('/api/v1/pwa/student/bills/' . $firstBill->id . '/payment', ['payment_method' => 'btn_va'], [
            'Idempotency-Key' => 'student-pay:unknown-status-settle-old-bill',
        ])
        ->assertOk()
        ->assertJsonPath('data.payment_attempt_status', 'pending')
        ->assertJsonPath('data.provider_payment_status', 'pending');

    app(BtnPaymentEventProcessor::class)->process(VerifiedBtnPaymentNotification::fromTestFixture([
        'merchantOwnerType' => $account->merchant_owner_type,
        'merchantOwnerKey' => $account->merchant_owner_key,
        'partnerServiceId' => $account->partner_service_id,
        'customerNo' => $account->customer_no,
        'virtualAccountNo' => $account->wire_virtual_account_no,
        'paymentRequestId' => 'unknown-status-payment-callback',
        'trxId' => $account->trx_id,
        'paidAmount' => (string) $account->total_amount,
        'paidCurrency' => 'IDR',
        'totalAmount' => (string) $account->total_amount,
        'totalCurrency' => 'IDR',
        'trxDateTime' => now()->toIso8601String(),
    ]));

    $createOperation = BtnVaOperation::query()
        ->where('finance_bill_id', $firstBill->id)
        ->where('operation', 'create')
        ->where('status', BtnVaOperationStatus::Succeeded)
        ->firstOrFail();
    $unknownStatusOperation = $createOperation->replicate();
    $unknownStatusOperation->forceFill([
        'operation' => 'status',
        'idempotency_key' => 'student-pay:unknown-status-after-settlement',
        'external_id' => substr(hash('sha256', (string) $firstBill->getKey() . ':unknown-status-after-settlement'), 0, 32),
        'status' => BtnVaOperationStatus::Unknown,
        'response_code' => null,
        'response_message' => 'BTN provider returned a response requiring review.',
        'request_payload_encrypted' => ['inquiryRequestId' => 'unknown-status-after-settlement'],
        'response_payload_encrypted' => null,
        'sent_at' => now(),
        'completed_at' => null,
    ])->save();

    $rejectedBill = FinanceBill::factory()->create([
        'tenant_id' => $tenant->id,
        'student_id' => $student->id,
        'bill_type_id' => $firstBill->bill_type_id,
        'title' => ['id' => 'Tagihan Ditolak BTN', 'en' => 'BTN Rejected Bill'],
        'original_amount' => 500000,
        'amount_due' => 500000,
        'status' => 'issued',
    ]);
    $rejectedAttempt = FinancePaymentAttempt::factory()->create([
        'tenant_id' => $tenant->id,
        'finance_bill_id' => $rejectedBill->id,
        'status' => 'failed',
        'provider' => 'btn_snap',
    ]);
    $rejectedAccount = $account->replicate();
    $rejectedAccount->forceFill([
        'generation' => $account->generation + 1,
        'finance_bill_id' => $rejectedBill->id,
        'finance_payment_attempt_id' => $rejectedAttempt->getKey(),
        'trx_id' => '9999999999999999999',
        'status' => BtnVirtualAccountStatus::Rejected,
        'provider_created_at' => null,
        'provider_response_encrypted' => null,
    ])->save();

    $nextBill = FinanceBill::factory()->create([
        'tenant_id' => $tenant->id,
        'student_id' => $student->id,
        'bill_type_id' => $firstBill->bill_type_id,
        'title' => ['id' => 'Baju Lanjutan', 'en' => 'Next Uniform'],
        'original_amount' => 500000,
        'amount_due' => 500000,
        'status' => 'issued',
    ]);

    $this->withToken($token)
        ->postJson('/api/v1/pwa/student/bills/' . $nextBill->id . '/payment', ['payment_method' => 'btn_va'], [
            'Idempotency-Key' => 'student-pay:unknown-status-new-invoice',
        ])
        ->assertOk()
        ->assertJsonPath('data.invoice_id', $nextBill->id)
        ->assertJsonPath('data.payment_status', 'active')
        ->assertJsonPath('data.latest_operation', 'create')
        ->assertJsonPath('data.payment_attempt_status', 'pending');

    $newAccount = BtnVirtualAccount::query()->where('finance_bill_id', $nextBill->id)->firstOrFail();
    $newCreateOperation = BtnVaOperation::query()->where('finance_bill_id', $nextBill->id)->where('operation', 'create')->firstOrFail();
    expect($unknownStatusOperation->refresh()->status)->toBe(BtnVaOperationStatus::Reconciled)
        ->and($newCreateOperation->status)->toBe(BtnVaOperationStatus::Succeeded)
        ->and(BtnVaOperation::query()->where('finance_bill_id', $nextBill->id)->where('operation', 'update')->doesntExist())
        ->and(BtnVaOperation::query()->where('finance_bill_id', $nextBill->id)->where('operation', 'delete')->doesntExist())
        ->and($account->refresh()->finance_bill_id)->toBe($firstBill->id)
        ->and($account->refresh()->status)->toBe(BtnVirtualAccountStatus::Inactive)
        ->and($newAccount->status)->toBe(BtnVirtualAccountStatus::Active)
        ->and($newAccount->generation)->toBe($rejectedAccount->generation + 1)
        ->and($newAccount->virtual_account_no)->toBe($account->virtual_account_no)
        ->and(BtnVirtualAccount::query()->where('btn_payer_identity_id', $account->btn_payer_identity_id)->count())->toBe(3)
        ->and(BtnVirtualAccount::query()->where('btn_payer_identity_id', $account->btn_payer_identity_id)->where('status', BtnVirtualAccountStatus::Active->value)->count())->toBe(1)
        ->and($rejectedAccount->refresh()->status)->toBe(BtnVirtualAccountStatus::Rejected)
        ->and($newAccount->virtual_account_no)->toBe($account->virtual_account_no)
        ->and($firstBill->refresh()->status)->toBe('paid')
        ->and($nextBill->refresh()->status)->toBe('issued');
});

it('creates a new VA generation instead of updating the inactive paid VA for the next invoice', function (): void {
    [$tenant, $user, $student, $firstBill] = studentFinanceBtnApiBill();
    $token = $user->createToken('student-finance-update-rejection')->plainTextToken;
    $this->withToken($token)
        ->postJson('/api/v1/pwa/student/bills/' . $firstBill->id . '/payment', ['payment_method' => 'btn_va'], [
            'Idempotency-Key' => 'student-pay:redirect-setup',
        ])
        ->assertOk();

    $nextBill = FinanceBill::factory()->create([
        'tenant_id' => $tenant->id,
        'student_id' => $student->id,
        'bill_type_id' => $firstBill->bill_type_id,
        'title' => ['id' => 'Iuran Lanjutan', 'en' => 'Next Fee'],
        'original_amount' => 1500,
        'amount_due' => 1500,
        'status' => 'issued',
    ]);
    $existingAccount = BtnVirtualAccount::query()->where('finance_bill_id', $firstBill->id)->firstOrFail();
    app(BtnPaymentEventProcessor::class)->process(VerifiedBtnPaymentNotification::fromTestFixture([
        'merchantOwnerType' => $existingAccount->merchant_owner_type,
        'merchantOwnerKey' => $existingAccount->merchant_owner_key,
        'partnerServiceId' => $existingAccount->partner_service_id,
        'customerNo' => $existingAccount->customer_no,
        'virtualAccountNo' => $existingAccount->wire_virtual_account_no,
        'paymentRequestId' => 'inactive-previous-va-callback',
        'trxId' => $existingAccount->trx_id,
        'paidAmount' => (string) $existingAccount->total_amount,
        'paidCurrency' => 'IDR',
        'totalAmount' => (string) $existingAccount->total_amount,
        'totalCurrency' => 'IDR',
        'trxDateTime' => now()->toIso8601String(),
    ]));
    $this->updateResponseCode = '4042811';
    $this->updateResponseHttpStatus = 404;

    $this->withToken($token)
        ->postJson('/api/v1/pwa/student/bills/' . $nextBill->id . '/payment', ['payment_method' => 'btn_va'], [
            'Idempotency-Key' => 'student-pay:redirect-rejected',
        ])
        ->assertOk()
        ->assertJsonPath('data.payment_status', 'active')
        ->assertJsonPath('data.latest_operation', 'create')
        ->assertJsonPath('data.payment_attempt_status', 'pending');

    $account = BtnVirtualAccount::query()->where('finance_bill_id', $firstBill->id)->firstOrFail();
    $newAccount = BtnVirtualAccount::query()->where('finance_bill_id', $nextBill->id)->firstOrFail();
    expect($this->createRequestCount)->toBe(2)
        ->and($this->deleteRequestCount)->toBe(0)
        ->and($this->updateRequestCount)->toBe(0)
        ->and($account->refresh()->finance_bill_id)->toBe($firstBill->id)
        ->and($account->refresh()->status)->toBe(BtnVirtualAccountStatus::Inactive)
        ->and($newAccount->generation)->toBe($account->generation + 1)
        ->and($newAccount->status)->toBe(BtnVirtualAccountStatus::Active)
        ->and($newAccount->virtual_account_no)->toBe($account->virtual_account_no)
        ->and(FinancePaymentAttempt::query()->where('finance_bill_id', $nextBill->id)->value('status'))->toBe('pending')
        ->and(BtnVaOperation::query()->where('finance_bill_id', $nextBill->id)->where('operation', 'update')->doesntExist())
        ->and(BtnVaOperation::query()->where('finance_bill_id', $nextBill->id)->where('operation', 'create')->firstOrFail()->status)->toBe(BtnVaOperationStatus::Succeeded);

    $this->withToken($token)
        ->postJson('/api/v1/pwa/student/bills/' . $nextBill->id . '/payment', ['payment_method' => 'btn_va'], [
            'Idempotency-Key' => 'student-pay:redirect-rejected',
        ])
        ->assertOk()
        ->assertJsonPath('data.payment_status', 'active')
        ->assertJsonPath('data.latest_operation', 'create');

    expect($this->createRequestCount)->toBe(2)
        ->and($this->deleteRequestCount)->toBe(0)
        ->and($this->updateRequestCount)->toBe(0);
});

afterEach(function (): void {
    foreach ([$this->btnPrivateKeyPath ?? null, $this->btnPublicKeyPath ?? null] as $keyPath) {
        if (is_string($keyPath) && is_file($keyPath)) {
            unlink($keyPath);
        }
    }
});

it('serves paginated Student bills and creates a dedicated BTN VA without settling Finance', function (): void {
    [$tenant, $user, $student, $bill] = studentFinanceBtnApiBill();
    $token = $user->createToken('student-finance-api')->plainTextToken;

    $this->withToken($token)
        ->postJson('/api/v1/pwa/student/bills/' . $bill->id . '/payment', [
            'payment_method' => 'btn_va',
            'amount' => 1,
            'student_id' => 'attacker-controlled-id',
            'tenant_id' => 'attacker-controlled-id',
        ], [
            'Idempotency-Key' => 'student-pay:' . $bill->id,
        ])
        ->assertOk()
        ->assertJsonPath('data.invoice_id', $bill->id)
        ->assertJsonPath('data.invoice_number', $bill->invoice_number)
        ->assertJsonPath('data.amount', '1200.50')
        ->assertJsonPath('data.currency', 'IDR')
        ->assertJsonPath('data.payment_status', 'active')
        ->assertJsonPath('data.virtual_account.status', 'active')
        ->assertJsonPath('data.virtual_account.bank', 'BTN');

    $account = BtnVirtualAccount::query()->where('finance_bill_id', $bill->id)->firstOrFail();
    $operation = BtnVaOperation::query()->where('finance_bill_id', $bill->id)->firstOrFail();
    $createRequest = collect(Http::recorded())
        ->map(fn (array $pair): Request => $pair[0])
        ->first(fn (Request $request): bool => str_ends_with($request->url(), '/create-va'));

    expect($account->status)->toBe(BtnVirtualAccountStatus::Active)
        ->and($operation->status)->toBe(BtnVaOperationStatus::Succeeded)
        ->and($account->finance_payment_attempt_id)->not->toBeNull()
        ->and($createRequest)->toBeInstanceOf(Request::class)
        ->and($createRequest->data()['additionalInfo']['currentAccountNo'])->toBe('')
        ->and(array_key_exists('paymentCode', $createRequest->data()['additionalInfo']))->toBeTrue()
        ->and($createRequest->data()['additionalInfo']['paymentCode'])->toBe('')
        ->and($account->virtual_account_no)->toMatch('/^93333\d{12}$/')
        ->and($account->customer_no)->toMatch('/^\d{12}$/')
        ->and($bill->refresh()->status)->toBe('issued')
        ->and(FinancePayment::query()->where('finance_bill_id', $bill->id)->count())->toBe(0)
        ->and(FinancePaymentAttempt::query()->where('finance_bill_id', $bill->id)->count())->toBe(1)
        ->and(FinancePaymentAttempt::query()->where('finance_bill_id', $bill->id)->value('provider'))->toBe('btn_snap')
        ->and(FinancePaymentAttempt::query()->where('finance_bill_id', $bill->id)->value('status'))->toBe('pending');

    $this->withToken($token)
        ->getJson('/api/v1/pwa/student/bills?per_page=1')
        ->assertOk()
        ->assertJsonPath('meta.per_page', 1)
        ->assertJsonPath('data.0.billing_cycle', 'four_monthly')
        ->assertJsonPath('data.0.payment_status', 'active')
        ->assertJsonPath('data.0.virtual_account.number', $account->virtual_account_no);

    $this->withToken($token)
        ->getJson('/api/v1/pwa/student/bills/' . $bill->id)
        ->assertOk()
        ->assertJsonPath('data.payment_status', 'active')
        ->assertJsonPath('data.virtual_account.number', $account->virtual_account_no);

    $this->withToken($token)
        ->getJson('/api/v1/pwa/student/bills/' . $bill->id . '/payment-status')
        ->assertOk()
        ->assertJsonPath('data.payment_status', 'active')
        ->assertJsonPath('data.invoice_status', 'issued')
        ->assertJsonPath('data.outstanding_amount', '1200.50');

    $this->withToken($token)
        ->postJson('/api/v1/pwa/student/bills/' . $bill->id . '/payment', ['payment_method' => 'btn_va'], [
            'Idempotency-Key' => 'student-pay:' . $bill->id,
        ])
        ->assertOk()
        ->assertJsonPath('data.virtual_account.number', $account->virtual_account_no);

    expect($this->createRequestCount)->toBe(1)
        ->and(BtnVaOperation::query()->where('finance_bill_id', $bill->id)->count())->toBe(1)
        ->and(FinancePaymentAttempt::query()->where('finance_bill_id', $bill->id)->count())->toBe(1);
});

it('resumes an orphan pending Finance attempt with its original idempotency key', function (): void {
    [, $user, , $bill] = studentFinanceBtnApiBill();
    $token = $user->createToken('student-finance-orphan-attempt')->plainTextToken;
    $paymentMethod = PaymentMethod::query()
        ->where('tenant_id', $bill->tenant_id)
        ->where('code', 'va')
        ->firstOrFail();
    $idempotencyKey = 'student-pay:orphan-resume';

    $attempt = FinancePaymentAttempt::query()->create([
        'tenant_id' => $bill->tenant_id,
        'finance_bill_id' => $bill->getKey(),
        'payment_method_id' => $paymentMethod->getKey(),
        'provider' => 'btn_snap',
        'external_reference' => 'btn_snap:' . $idempotencyKey,
        'amount' => '1200.50',
        'status' => 'pending',
        'deployment_mode' => DeploymentMode::DedicatedTenant->value,
        'deployment_mode_version' => 3,
        'merchant_owner_type' => 'dedicated_merchant',
        'merchant_owner_tenant_id' => null,
        'merchant_owner_key' => 'BINNA_BANUA',
    ]);

    $this->withToken($token)
        ->getJson('/api/v1/pwa/student/bills/' . $bill->id . '/payment-status')
        ->assertOk()
        ->assertJsonPath('data.payment_status', 'not_started')
        ->assertJsonPath('data.payment_attempt_status', 'pending')
        ->assertJsonPath('data.latest_operation_status', null);

    $this->withToken($token)
        ->postJson('/api/v1/pwa/student/bills/' . $bill->id . '/payment', ['payment_method' => 'btn_va'], [
            'Idempotency-Key' => $idempotencyKey,
        ])
        ->assertOk()
        ->assertJsonPath('data.payment_status', 'active');

    expect($attempt->refresh()->status)->toBe('pending')
        ->and(FinancePaymentAttempt::query()->where('finance_bill_id', $bill->id)->count())->toBe(1)
        ->and(BtnVaOperation::query()->where('finance_bill_id', $bill->id)->count())->toBe(1)
        ->and($this->createRequestCount)->toBe(1);
});

it('checks BTN payment through Inquiry VA on a later pay request without creating another VA', function (): void {
    [, $user, , $bill] = studentFinanceBtnApiBill();
    $token = $user->createToken('student-finance-status-pending')->plainTextToken;

    $this->withToken($token)
        ->postJson('/api/v1/pwa/student/bills/' . $bill->id . '/payment', ['payment_method' => 'btn_va'], [
            'Idempotency-Key' => 'student-pay:status-initial',
        ])
        ->assertOk()
        ->assertJsonPath('data.payment_status', 'active');

    $account = BtnVirtualAccount::query()->where('finance_bill_id', $bill->id)->firstOrFail();
    $this->withToken($token)
        ->postJson('/api/v1/pwa/student/bills/' . $bill->id . '/payment', ['payment_method' => 'btn_va'], [
            'Idempotency-Key' => 'student-pay:status-pending-check',
        ])
        ->assertOk()
        ->assertJsonPath('message', 'Pemeriksaan status pembayaran berhasil.')
        ->assertJsonPath('data.payment_status', 'active')
        ->assertJsonPath('data.payment_attempt_status', 'pending')
        ->assertJsonPath('data.provider_payment_status', 'pending')
        ->assertJsonPath('data.provider_paid_amount', '0');

    $inquiryRequest = collect(Http::recorded())
        ->map(fn (array $pair): Request => $pair[0])
        ->first(fn (Request $request): bool => str_ends_with($request->url(), '/transfer-va/inquiry-va'));

    $this->withToken($token)
        ->getJson('/api/v1/pwa/student/bills/' . $bill->id)
        ->assertOk()
        ->assertJsonCount(1, 'data.payment_attempts')
        ->assertJsonPath('data.payment_attempts.0.status_code', 'pending');

    expect($this->createRequestCount)->toBe(1)
        ->and($this->statusRequestCount)->toBe(0)
        ->and($this->inquiryRequestCount)->toBe(1)
        ->and($inquiryRequest)->toBeInstanceOf(Request::class)
        ->and($inquiryRequest->data()['partnerServiceId'])->toBe('93333')
        ->and($inquiryRequest->data()['customerNo'])->toBe($account->customer_no)
        ->and($inquiryRequest->data()['virtualAccountNo'])->toBe($account->wire_virtual_account_no)
        ->and($inquiryRequest->data()['trxId'])->toBe($account->trx_id)
        ->and(array_key_exists('inquiryRequestId', $inquiryRequest->data()))->toBeFalse()
        ->and(FinancePaymentAttempt::query()->where('finance_bill_id', $bill->id)->count())->toBe(1)
        ->and($bill->refresh()->status)->toBe('issued')
        ->and(FinancePayment::query()->where('finance_bill_id', $bill->id)->count())->toBe(0);
});

it('does not settle Finance when Inquiry VA observes a fully paid amount', function (): void {
    [, $user, , $bill] = studentFinanceBtnApiBill();
    $token = $user->createToken('student-finance-inquiry-paid')->plainTextToken;

    $this->withToken($token)
        ->postJson('/api/v1/pwa/student/bills/' . $bill->id . '/payment', ['payment_method' => 'btn_va'], [
            'Idempotency-Key' => 'student-pay:inquiry-paid-create',
        ])
        ->assertOk()
        ->assertJsonPath('data.payment_attempt_status', 'pending');

    $account = BtnVirtualAccount::query()->where('finance_bill_id', $bill->id)->firstOrFail();
    $this->inquiryPaidBill = (string) $account->total_amount;
    $this->inquiryPaymentDate = now()->toIso8601String();

    $settledResponse = $this->withToken($token)
        ->postJson('/api/v1/pwa/student/bills/' . $bill->id . '/payment', ['payment_method' => 'btn_va'], [
            'Idempotency-Key' => 'student-pay:inquiry-paid-refresh',
        ]);

    $settledResponse
        ->assertOk()
        ->assertJsonPath('data.invoice_status', 'issued')
        ->assertJsonPath('data.payment_status', 'active')
        ->assertJsonPath('data.payment_attempt_status', 'pending')
        ->assertJsonPath('data.provider_payment_status', 'review_required')
        ->assertJsonPath('data.provider_paid_amount', (string) $account->total_amount);

    $this->withToken($token)
        ->postJson('/api/v1/pwa/student/bills/' . $bill->id . '/payment', ['payment_method' => 'btn_va'], [
            'Idempotency-Key' => 'student-pay:inquiry-paid-refresh',
        ])
        ->assertOk()
        ->assertJsonPath('data.payment_attempt_status', 'pending');

    expect($this->createRequestCount)->toBe(1)
        ->and($this->inquiryRequestCount)->toBe(1)
        ->and($this->statusRequestCount)->toBe(0)
        ->and($bill->refresh()->status)->toBe('issued')
        ->and(FinancePaymentAttempt::query()->where('finance_bill_id', $bill->id)->value('status'))->toBe('pending')
        ->and(FinancePayment::query()->where('finance_bill_id', $bill->id)->count())->toBe(0)
        ->and($account->refresh()->status)->toBe(BtnVirtualAccountStatus::Active);
});

it('does not settle a failed attempt from an Inquiry observation even when the amount is exact', function (): void {
    [, $user, , $bill] = studentFinanceBtnApiBill();
    $token = $user->createToken('student-finance-inquiry-recovers-failed-attempt')->plainTextToken;

    $this->withToken($token)
        ->postJson('/api/v1/pwa/student/bills/' . $bill->id . '/payment', ['payment_method' => 'btn_va'], [
            'Idempotency-Key' => 'student-pay:inquiry-recovers-failed-attempt-create',
        ])
        ->assertOk()
        ->assertJsonPath('data.payment_attempt_status', 'pending');

    $account = BtnVirtualAccount::query()->where('finance_bill_id', $bill->id)->firstOrFail();
    $attempt = FinancePaymentAttempt::query()->whereKey($account->finance_payment_attempt_id)->firstOrFail();
    $attempt->update(['status' => 'failed']);
    $this->inquiryResponseCode = '4043014';
    $this->inquiryResponseHttpStatus = 404;
    $this->inquiryPaidBill = (string) $account->total_amount;
    $this->inquiryPaymentDate = now()->toIso8601String();

    $this->withToken($token)
        ->postJson('/api/v1/pwa/student/bills/' . $bill->id . '/payment', ['payment_method' => 'btn_va'], [
            'Idempotency-Key' => 'student-pay:inquiry-recovers-failed-attempt-check',
        ])
        ->assertOk()
        ->assertJsonPath('data.invoice_status', 'issued')
        ->assertJsonPath('data.payment_attempt_status', 'pending')
        ->assertJsonPath('data.provider_paid_amount', (string) $account->total_amount);

    expect($attempt->refresh()->status)->toBe('pending')
        ->and($bill->refresh()->status)->toBe('issued')
        ->and(FinancePayment::query()->where('payment_attempt_id', $attempt->getKey())->count())->toBe(0);
});

it('reports the Paid Bill response code without settling Finance from Inquiry', function (): void {
    [, $user, , $bill] = studentFinanceBtnApiBill();
    $token = $user->createToken('student-finance-inquiry-paid-code')->plainTextToken;

    $this->withToken($token)
        ->postJson('/api/v1/pwa/student/bills/' . $bill->id . '/payment', ['payment_method' => 'btn_va'], [
            'Idempotency-Key' => 'student-pay:inquiry-paid-code-create',
        ])
        ->assertOk()
        ->assertJsonPath('data.payment_attempt_status', 'pending');

    $account = BtnVirtualAccount::query()->where('finance_bill_id', $bill->id)->firstOrFail();
    $this->inquiryResponseCode = '4043014';
    $this->inquiryResponseHttpStatus = 404;
    $this->inquiryPaidBill = (string) $account->total_amount;
    $this->inquiryPaymentDate = now()->toIso8601String();

    $this->withToken($token)
        ->postJson('/api/v1/pwa/student/bills/' . $bill->id . '/payment', ['payment_method' => 'btn_va'], [
            'Idempotency-Key' => 'student-pay:inquiry-paid-code-refresh',
        ])
        ->assertOk()
        ->assertJsonPath('data.invoice_status', 'issued')
        ->assertJsonPath('data.payment_attempt_status', 'pending')
        ->assertJsonPath('data.provider_payment_status', 'review_required')
        ->assertJsonPath('data.inquiry_operation_status', 'succeeded')
        ->assertJsonPath('data.inquiry_response_code', '4043014')
        ->assertJsonPath('data.inquiry_response_message', 'Paid Bill.');

    expect($this->inquiryRequestCount)->toBe(1)
        ->and(FinancePaymentAttempt::query()->where('finance_bill_id', $bill->id)->value('status'))->toBe('pending')
        ->and(FinancePayment::query()->where('finance_bill_id', $bill->id)->count())->toBe(0)
        ->and($bill->refresh()->status)->toBe('issued');
});

it('checks Inquiry VA with the stored trxId without callback request identifiers', function (): void {
    [, $user, , $bill] = studentFinanceBtnApiBill();
    $token = $user->createToken('student-finance-status-payment-id')->plainTextToken;

    $this->withToken($token)
        ->postJson('/api/v1/pwa/student/bills/' . $bill->id . '/payment', ['payment_method' => 'btn_va'], [
            'Idempotency-Key' => 'student-pay:status-payment-id-create',
        ])
        ->assertOk();

    $account = BtnVirtualAccount::query()->where('finance_bill_id', $bill->id)->firstOrFail();
    $this->withToken($token)
        ->postJson('/api/v1/pwa/student/bills/' . $bill->id . '/payment', ['payment_method' => 'btn_va'], [
            'Idempotency-Key' => 'student-pay:status-payment-id-check',
        ])
        ->assertOk()
        ->assertJsonPath('data.payment_attempt_status', 'pending');

    $inquiryRequest = collect(Http::recorded())
        ->map(fn (array $pair): Request => $pair[0])
        ->first(fn (Request $request): bool => str_ends_with($request->url(), '/transfer-va/inquiry-va'));

    expect($inquiryRequest)->toBeInstanceOf(Request::class)
        ->and($inquiryRequest->data()['trxId'])->toBe($account->trx_id)
        ->and(array_key_exists('inquiryRequestId', $inquiryRequest->data()))->toBeFalse()
        ->and(array_key_exists('paymentRequestId', $inquiryRequest->data()))->toBeFalse()
        ->and($this->statusRequestCount)->toBe(0)
        ->and($account->refresh()->status)->toBe(BtnVirtualAccountStatus::Active);
});

it('checks BTN Inquiry VA without requiring a trusted callback Inquiry identifier', function (): void {
    [, $user, , $bill] = studentFinanceBtnApiBill();
    $token = $user->createToken('student-finance-status-no-inquiry')->plainTextToken;

    $this->withToken($token)
        ->postJson('/api/v1/pwa/student/bills/' . $bill->id . '/payment', ['payment_method' => 'btn_va'], [
            'Idempotency-Key' => 'student-pay:status-no-inquiry-create',
        ])
        ->assertOk();

    $this->withToken($token)
        ->postJson('/api/v1/pwa/student/bills/' . $bill->id . '/payment', ['payment_method' => 'btn_va'], [
            'Idempotency-Key' => 'student-pay:status-no-inquiry-check',
        ])
        ->assertOk()
        ->assertJsonPath('data.payment_attempt_status', 'pending')
        ->assertJsonPath('data.provider_payment_status', 'pending');

    expect($this->createRequestCount)->toBe(1)
        ->and($this->statusRequestCount)->toBe(0)
        ->and($this->inquiryRequestCount)->toBe(1)
        ->and(BtnVaInquiry::query()->where('finance_bill_id', $bill->id)->count())->toBe(0)
        ->and(FinancePaymentAttempt::query()->where('finance_bill_id', $bill->id)->value('status'))->toBe('pending');
});

it('uses Inquiry VA even when a legacy Status operation is unresolved', function (): void {
    [, $user, , $bill] = studentFinanceBtnApiBill();
    $token = $user->createToken('student-finance-status-reconciliation')->plainTextToken;

    $this->withToken($token)
        ->postJson('/api/v1/pwa/student/bills/' . $bill->id . '/payment', ['payment_method' => 'btn_va'], [
            'Idempotency-Key' => 'student-pay:status-reconciliation-create',
        ])
        ->assertOk();

    $account = BtnVirtualAccount::query()->where('finance_bill_id', $bill->id)->firstOrFail();
    $createOperation = BtnVaOperation::query()->where('finance_bill_id', $bill->id)->where('operation', 'create')->firstOrFail();
    $unresolvedStatusOperation = $createOperation->replicate();
    $unresolvedStatusOperation->forceFill([
        'operation' => 'status',
        'idempotency_key' => 'student-pay:legacy-status-reconciliation',
        'external_id' => substr(hash('sha256', (string) $bill->getKey() . 'status-reconciliation'), 0, 32),
        'status' => BtnVaOperationStatus::Unknown,
        'response_code' => null,
        'response_message' => 'BTN provider returned a response requiring review.',
        'request_payload_encrypted' => ['inquiryRequestId' => 'legacy-generated-identifier'],
        'response_payload_encrypted' => null,
        'sent_at' => now(),
        'completed_at' => null,
    ])->save();

    $this->withToken($token)
        ->postJson('/api/v1/pwa/student/bills/' . $bill->id . '/payment', ['payment_method' => 'btn_va'], [
            'Idempotency-Key' => 'student-pay:status-reconciliation-new-key',
        ])
        ->assertOk()
        ->assertJsonPath('data.payment_attempt_status', 'pending');

    expect($this->statusRequestCount)->toBe(0)
        ->and($this->inquiryRequestCount)->toBe(1)
        ->and(BtnVaOperation::query()->where('finance_bill_id', $bill->id)->where('operation', 'status')->count())->toBe(1)
        ->and($unresolvedStatusOperation->refresh()->status)->toBe(BtnVaOperationStatus::Reconciled)
        ->and(FinancePaymentAttempt::query()->where('finance_bill_id', $bill->id)->value('status'))->toBe('pending');
});

it('exposes BTN Inquiry VA rejection in the refresh response', function (): void {
    [, $user, , $bill] = studentFinanceBtnApiBill();
    $token = $user->createToken('student-finance-status-routing-error')->plainTextToken;

    $this->withToken($token)
        ->postJson('/api/v1/pwa/student/bills/' . $bill->id . '/payment', ['payment_method' => 'btn_va'], [
            'Idempotency-Key' => 'student-pay:status-routing-initial',
        ])
        ->assertOk()
        ->assertJsonPath('data.payment_status', 'active');

    $account = BtnVirtualAccount::query()->where('finance_bill_id', $bill->id)->firstOrFail();
    $this->inquiryResponseCode = '4043002';

    $this->withToken($token)
        ->postJson('/api/v1/pwa/student/bills/' . $bill->id . '/payment', ['payment_method' => 'btn_va'], [
            'Idempotency-Key' => 'student-pay:status-routing-check',
        ])
        ->assertOk()
        ->assertJsonPath('message', 'Pemeriksaan status pembayaran belum berhasil. Status pembayaran belum dapat dipastikan.')
        ->assertJsonPath('data.payment_attempt_status', 'pending')
        ->assertJsonPath('data.provider_payment_status', 'review_required')
        ->assertJsonPath('data.provider_paid_amount', null)
        ->assertJsonPath('data.inquiry_operation_status', 'rejected')
        ->assertJsonPath('data.inquiry_response_code', '4043002');

    expect(FinancePaymentAttempt::query()->where('finance_bill_id', $bill->id)->value('status'))->toBe('pending')
        ->and(FinancePayment::query()->where('finance_bill_id', $bill->id)->exists())->toBeFalse();
});

it('does not settle Finance for a partial Inquiry VA paidBill observation', function (): void {
    [, $user, , $bill] = studentFinanceBtnApiBill();
    $token = $user->createToken('student-finance-status-paid')->plainTextToken;

    $this->withToken($token)
        ->postJson('/api/v1/pwa/student/bills/' . $bill->id . '/payment', ['payment_method' => 'btn_va'], [
            'Idempotency-Key' => 'student-pay:status-paid-initial',
        ])
        ->assertOk()
        ->assertJsonPath('data.payment_status', 'active');

    $account = BtnVirtualAccount::query()->where('finance_bill_id', $bill->id)->firstOrFail();
    $this->inquiryPaidBill = '1000.00';

    $this->withToken($token)
        ->postJson('/api/v1/pwa/student/bills/' . $bill->id . '/payment', ['payment_method' => 'btn_va'], [
            'Idempotency-Key' => 'student-pay:status-paid-check',
        ])
        ->assertOk()
        ->assertJsonPath('message', 'Pemeriksaan status pembayaran berhasil.')
        ->assertJsonPath('data.payment_status', 'active')
        ->assertJsonPath('data.payment_attempt_status', 'pending')
        ->assertJsonPath('data.provider_payment_status', 'review_required')
        ->assertJsonPath('data.provider_paid_amount', '1000.00');

    expect($this->createRequestCount)->toBe(1)
        ->and($this->statusRequestCount)->toBe(0)
        ->and($this->inquiryRequestCount)->toBe(1)
        ->and(FinancePaymentAttempt::query()->where('finance_bill_id', $bill->id)->count())->toBe(1)
        ->and(FinancePaymentAttempt::query()->where('finance_bill_id', $bill->id)->value('status'))->toBe('pending')
        ->and($bill->refresh()->status)->toBe('issued')
        ->and(FinancePayment::query()->where('finance_bill_id', $bill->id)->count())->toBe(0)
        ->and(BtnVirtualAccount::query()->where('finance_bill_id', $bill->id)->firstOrFail()->operations()->where('operation', 'inquiry')->count())->toBe(1);
});

it('completes the test-only Student billing lifecycle from Create VA through verified payment event to PWA status', function (): void {
    [$tenant, $user, $student, $bill] = studentFinanceBtnApiBill(issueBillAsAdmin: true);
    $novemberBill = FinanceBill::factory()->create([
        'tenant_id' => $tenant->id,
        'student_id' => $student->id,
        'bill_type_id' => $bill->bill_type_id,
        'amount_due' => '1200.50',
        'original_amount' => '1200.50',
        'issued_at' => '2026-11-01 00:00:00',
        'status' => 'issued',
    ]);
    $decemberBill = FinanceBill::factory()->create([
        'tenant_id' => $tenant->id,
        'student_id' => $student->id,
        'bill_type_id' => $bill->bill_type_id,
        'amount_due' => '1200.50',
        'original_amount' => '1200.50',
        'issued_at' => '2026-12-01 00:00:00',
        'status' => 'issued',
    ]);
    $token = $user->createToken('student-btn-end-to-end')->plainTextToken;

    $this->withToken($token)
        ->postJson('/api/v1/pwa/student/bills/' . $bill->id . '/payment', ['payment_method' => 'btn_va'], [
            'Idempotency-Key' => 'student-pay:e2e:' . $bill->id,
        ])
        ->assertOk()
        ->assertJsonPath('data.payment_status', 'active');

    $account = BtnVirtualAccount::query()->where('finance_bill_id', $bill->id)->firstOrFail();
    $operation = BtnVaOperation::query()->where('finance_bill_id', $bill->id)->where('operation', 'create')->firstOrFail();
    $attempt = FinancePaymentAttempt::query()->whereKey($account->finance_payment_attempt_id)->firstOrFail();

    expect($operation->status)->toBe(BtnVaOperationStatus::Succeeded)
        ->and($account->status)->toBe(BtnVirtualAccountStatus::Active)
        ->and($attempt->status)->toBe('pending')
        ->and($bill->refresh()->status)->toBe('issued')
        ->and(FinancePayment::query()->where('finance_bill_id', $bill->id)->count())->toBe(0);

    $this->withToken($token)
        ->getJson('/api/v1/pwa/student/bills/' . $bill->id . '/payment-status')
        ->assertOk()
        ->assertJsonPath('data.payment_status', 'active')
        ->assertJsonPath('data.virtual_account.number', $account->virtual_account_no);

    $notification = VerifiedBtnPaymentNotification::fromTestFixture([
        'merchantOwnerType' => $account->merchant_owner_type,
        'merchantOwnerKey' => $account->merchant_owner_key,
        'partnerServiceId' => $account->partner_service_id,
        'customerNo' => $account->customer_no,
        'virtualAccountNo' => $account->wire_virtual_account_no,
        'paymentRequestId' => str_pad((string) random_int(0, 999999999999), 12, '0', STR_PAD_LEFT),
        'trxId' => $account->trx_id,
        'paidAmount' => (string) $account->total_amount,
        'paidCurrency' => 'IDR',
        'totalAmount' => (string) $account->total_amount,
        'totalCurrency' => 'IDR',
        'trxDateTime' => now()->toIso8601String(),
        'referenceNo' => 'E2E-TEST-REFERENCE',
        'journalNum' => 'E2E-TEST-JOURNAL',
    ]);

    $event = app(BtnPaymentEventProcessor::class)->process($notification);
    $duplicate = app(BtnPaymentEventProcessor::class)->process($notification);

    expect($event->processing_status)->toBe('processed')
        ->and($duplicate->getKey())->toBe($event->getKey())
        ->and($attempt->refresh()->status)->toBe('paid')
        ->and($bill->refresh()->status)->toBe('paid')
        ->and(FinancePayment::query()->where('finance_bill_id', $bill->id)->count())->toBe(1)
        ->and(FinancePayment::query()->where('payment_attempt_id', $attempt->id)->value('settled_at'))->toBeNull();

    $this->withToken($token)
        ->getJson('/api/v1/pwa/student/bills/' . $bill->id . '/payment-status')
        ->assertOk()
        ->assertJsonPath('data.payment_status', 'paid')
        ->assertJsonPath('data.invoice_status', 'paid')
        ->assertJsonPath('data.outstanding_amount', '0.00');

    $billsById = collect($this->withToken($token)->getJson('/api/v1/pwa/student/bills?per_page=100')->assertOk()->json('data'))->keyBy('id');
    expect($billsById)->toHaveCount(3)
        ->and($billsById[(string) $bill->getKey()]['payment_status'])->toBe('paid')
        ->and($billsById[(string) $novemberBill->getKey()]['payment_status'])->toBe('not_started')
        ->and($billsById[(string) $decemberBill->getKey()]['payment_status'])->toBe('not_started')
        ->and($novemberBill->refresh()->status)->toBe('issued')
        ->and($decemberBill->refresh()->status)->toBe('issued')
        ->and(FinancePayment::query()->whereIn('finance_bill_id', [$novemberBill->id, $decemberBill->id])->count())->toBe(0);
});

it('records a rejected Create response and prevents an idempotent repeat from sending again', function (): void {
    [, $user, , $bill] = studentFinanceBtnApiBill();
    $token = $user->createToken('student-finance-rejection')->plainTextToken;
    $this->createResponseCode = '4002702';
    $this->createResponseHttpStatus = 400;

    $this->withToken($token)
        ->postJson('/api/v1/pwa/student/bills/' . $bill->id . '/payment', ['payment_method' => 'btn_va'], [
            'Idempotency-Key' => 'student-pay:rejected',
        ])
        ->assertStatus(502)
        ->assertJsonPath('error_code', 'BTN_CREATE_REJECTED')
        ->assertJsonPath('errors.provider_response_code', '4002702')
        ->assertJsonPath('errors.provider_response_message', 'Invalid Mandatory Field additionalInfo paymentCode; BTN v2.04 lists paymentCode optional.')
        ->assertJsonPath('errors.retry_requires_new_idempotency_key', true);

    $operation = BtnVaOperation::query()->where('finance_bill_id', $bill->id)->firstOrFail();
    expect($operation->status)->toBe(BtnVaOperationStatus::Rejected)
        ->and($operation->response_code)->toBe('4002702')
        ->and(FinancePaymentAttempt::query()->whereKey($operation->finance_payment_attempt_id)->value('status'))->toBe('failed')
        ->and($this->createRequestCount)->toBe(1);

    $this->withToken($token)
        ->postJson('/api/v1/pwa/student/bills/' . $bill->id . '/payment', ['payment_method' => 'btn_va'], [
            'Idempotency-Key' => 'student-pay:rejected',
        ])
        ->assertStatus(409);

    $this->withToken($token)
        ->getJson('/api/v1/pwa/student/bills/' . $bill->id . '/payment-status')
        ->assertOk()
        ->assertJsonPath('data.payment_status', 'rejected')
        ->assertJsonPath('data.latest_operation_status', 'rejected')
        ->assertJsonPath('data.provider_response_code', '4002702')
        ->assertJsonPath('data.provider_response_message', 'Invalid Mandatory Field additionalInfo paymentCode; BTN v2.04 lists paymentCode optional.');

    expect($this->createRequestCount)->toBe(1)
        ->and($operation->refresh()->status)->toBe(BtnVaOperationStatus::Rejected)
        ->and(FinancePayment::query()->where('finance_bill_id', $bill->id)->count())->toBe(0)
        ->and($bill->refresh()->status)->toBe('issued');

    $this->createResponseCode = '2002700';
    $this->createResponseHttpStatus = 200;
    $this->withToken($token)
        ->postJson('/api/v1/pwa/student/bills/' . $bill->id . '/payment', ['payment_method' => 'btn_va'], [
            'Idempotency-Key' => 'student-pay:rejected-retry',
        ])
        ->assertOk()
        ->assertJsonPath('data.payment_status', 'active');

    $rejectedKey = 'student-bill:' . $bill->id . ':' . hash('sha256', 'student-pay:rejected');
    $retryKey = 'student-bill:' . $bill->id . ':' . hash('sha256', 'student-pay:rejected-retry');
    $operations = BtnVaOperation::query()->where('finance_bill_id', $bill->id)->get()->keyBy('idempotency_key');
    $attempts = FinancePaymentAttempt::query()->where('finance_bill_id', $bill->id)->get()->keyBy('external_reference');
    expect($this->createRequestCount)->toBe(2)
        ->and($operations)->toHaveCount(2)
        ->and($operations[$rejectedKey]->status)->toBe(BtnVaOperationStatus::Rejected)
        ->and($operations[$retryKey]->status)->toBe(BtnVaOperationStatus::Succeeded)
        ->and($attempts)->toHaveCount(2)
        ->and($attempts['btn_snap:' . $rejectedKey]->status)->toBe('failed')
        ->and($attempts['btn_snap:' . $retryKey]->status)->toBe('pending')
        ->and($operation->refresh()->status)->toBe(BtnVaOperationStatus::Rejected);
});

it('reuses a definitively rejected VA for a new invoice through Create without losing rejected history', function (): void {
    [$tenant, $user, $student, $firstBill] = studentFinanceBtnApiBill();
    $token = $user->createToken('student-rejected-new-invoice')->plainTextToken;
    $this->createResponseCode = '4002702';
    $this->createResponseHttpStatus = 400;

    $this->withToken($token)
        ->postJson('/api/v1/pwa/student/bills/' . $firstBill->id . '/payment', ['payment_method' => 'btn_va'], [
            'Idempotency-Key' => 'student-pay:old-rejected-invoice',
        ])
        ->assertStatus(502)
        ->assertJsonPath('error_code', 'BTN_CREATE_REJECTED');

    $account = BtnVirtualAccount::query()->where('finance_bill_id', $firstBill->id)->firstOrFail();
    $rejectedOperation = BtnVaOperation::query()->where('finance_bill_id', $firstBill->id)->firstOrFail();
    $oldTrxId = $rejectedOperation->trx_id;
    $firstBill->forceFill(['status' => 'cancelled'])->save();
    $nextBill = FinanceBill::factory()->create([
        'tenant_id' => $tenant->id,
        'student_id' => $student->id,
        'bill_type_id' => $firstBill->bill_type_id,
        'title' => ['id' => 'Iuran Pengganti', 'en' => 'Replacement Fee'],
        'original_amount' => 10000,
        'amount_due' => 10000,
        'status' => 'issued',
    ]);

    $this->createResponseCode = '2002700';
    $this->createResponseHttpStatus = 200;
    $this->withToken($token)
        ->postJson('/api/v1/pwa/student/bills/' . $nextBill->id . '/payment', ['payment_method' => 'btn_va'], [
            'Idempotency-Key' => 'student-pay:new-after-rejected',
        ])
        ->assertOk()
        ->assertJsonPath('data.invoice_id', $nextBill->id)
        ->assertJsonPath('data.payment_status', 'active')
        ->assertJsonPath('data.latest_operation', 'create');

    $newOperation = BtnVaOperation::query()->where('finance_bill_id', $nextBill->id)->firstOrFail();
    expect($this->createRequestCount)->toBe(2)
        ->and($this->updateRequestCount)->toBe(0)
        ->and(BtnVirtualAccount::query()->where('btn_payer_identity_id', $account->btn_payer_identity_id)->count())->toBe(1)
        ->and($account->refresh()->finance_bill_id)->toBe($nextBill->id)
        ->and($account->status)->toBe(BtnVirtualAccountStatus::Active)
        ->and($rejectedOperation->refresh()->status)->toBe(BtnVaOperationStatus::Rejected)
        ->and($rejectedOperation->finance_bill_id)->toBe($firstBill->id)
        ->and($rejectedOperation->trx_id)->toBe($oldTrxId)
        ->and($newOperation->status)->toBe(BtnVaOperationStatus::Succeeded)
        ->and($newOperation->trx_id)->not->toBe($oldTrxId)
        ->and(FinancePaymentAttempt::query()->where('finance_bill_id', $firstBill->id)->value('status'))->toBe('failed')
        ->and(FinancePaymentAttempt::query()->where('finance_bill_id', $nextBill->id)->value('status'))->toBe('pending')
        ->and(FinancePayment::query()->whereIn('finance_bill_id', [$firstBill->id, $nextBill->id])->count())->toBe(0);
});

it('returns an unknown timeout honestly and does not retry it', function (): void {
    [, $user, , $bill] = studentFinanceBtnApiBill();
    $token = $user->createToken('student-finance-unknown')->plainTextToken;
    $this->throwCreateConnectionFailure = true;

    $this->withToken($token)
        ->postJson('/api/v1/pwa/student/bills/' . $bill->id . '/payment', ['payment_method' => 'btn_va'], [
            'Idempotency-Key' => 'student-pay:unknown',
        ])
        ->assertStatus(202)
        ->assertJsonPath('data.payment_status', 'unknown')
        ->assertJsonPath('data.virtual_account', null);

    $this->withToken($token)
        ->postJson('/api/v1/pwa/student/bills/' . $bill->id . '/payment', ['payment_method' => 'btn_va'], [
            'Idempotency-Key' => 'student-pay:unknown',
        ])
        ->assertStatus(409);

    expect($this->createRequestCount)->toBe(1)
        ->and(BtnVaOperation::query()->where('finance_bill_id', $bill->id)->firstOrFail()->status->value)->toBe('unknown')
        ->and(FinancePaymentAttempt::query()->where('finance_bill_id', $bill->id)->value('status'))->toBe('pending');
});

it('does not move a VA with an unknown Create outcome to another invoice', function (): void {
    [$tenant, $user, $student, $firstBill] = studentFinanceBtnApiBill();
    $token = $user->createToken('student-unknown-new-invoice')->plainTextToken;
    $this->throwCreateConnectionFailure = true;

    $this->withToken($token)
        ->postJson('/api/v1/pwa/student/bills/' . $firstBill->id . '/payment', ['payment_method' => 'btn_va'], [
            'Idempotency-Key' => 'student-pay:old-unknown-invoice',
        ])
        ->assertStatus(202)
        ->assertJsonPath('data.payment_status', 'unknown');

    $account = BtnVirtualAccount::query()->where('finance_bill_id', $firstBill->id)->firstOrFail();
    $nextBill = FinanceBill::factory()->create([
        'tenant_id' => $tenant->id,
        'student_id' => $student->id,
        'bill_type_id' => $firstBill->bill_type_id,
        'original_amount' => 1500,
        'amount_due' => 1500,
        'status' => 'issued',
    ]);
    $this->throwCreateConnectionFailure = false;

    $this->withToken($token)
        ->postJson('/api/v1/pwa/student/bills/' . $nextBill->id . '/payment', ['payment_method' => 'btn_va'], [
            'Idempotency-Key' => 'student-pay:new-after-unknown',
        ])
        ->assertStatus(409)
        ->assertJsonPath('error_code', 'PAYMENT_NOT_AVAILABLE');

    expect($this->createRequestCount)->toBe(1)
        ->and($this->updateRequestCount)->toBe(0)
        ->and($account->refresh()->finance_bill_id)->toBe($firstBill->id)
        ->and(FinancePaymentAttempt::query()->where('finance_bill_id', $firstBill->id)->value('status'))->toBe('pending')
        ->and(FinancePaymentAttempt::query()->where('finance_bill_id', $nextBill->id)->value('status'))->toBe('failed');
});

it('enforces Student ownership, Tenant scope, active actor, and authentication', function (): void {
    [, $userA, , $billA] = studentFinanceBtnApiBill();
    [, $userB, , $billB] = studentFinanceBtnApiBill();
    $tokenA = $userA->createToken('student-finance-a')->plainTextToken;

    $this->getJson('/api/v1/pwa/student/bills')
        ->assertUnauthorized()
        ->assertJsonPath('error_code', 'UNAUTHENTICATED');

    $this->withToken($tokenA)
        ->getJson('/api/v1/pwa/student/bills/' . $billB->id)
        ->assertNotFound();

    $this->withToken($tokenA)
        ->postJson('/api/v1/pwa/student/bills/' . $billB->id . '/payment', ['payment_method' => 'btn_va'], [
            'Idempotency-Key' => 'student-pay:cross-student',
        ])
        ->assertNotFound();

    $this->withToken($tokenA)
        ->getJson('/api/v1/pwa/student/bills?active_actor=coach')
        ->assertUnprocessable()
        ->assertJsonPath('error_code', 'INVALID_ACTOR_CONTEXT');

    $this->withToken($tokenA)
        ->getJson('/api/v1/pwa/student/bills')
        ->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.id', $billA->id);

    expect($this->createRequestCount)->toBe(0)
        ->and(BtnVaOperation::query()->where('finance_bill_id', $billB->id)->count())->toBe(0)
        ->and($userB->tenant_id)->not->toBe($userA->tenant_id);
});

it('updates an active confirmed-unpaid Student VA to the next invoice', function (): void {
    [$tenant, $user, $student, $firstBill] = studentFinanceBtnApiBill();
    $secondBill = FinanceBill::factory()->create([
        'tenant_id' => $tenant->id,
        'student_id' => $student->id,
        'bill_type_id' => $firstBill->bill_type_id,
        'title' => ['id' => 'Iuran Bulan Berikutnya', 'en' => 'Next Month Fee'],
        'amount_due' => 1300,
        'original_amount' => 1300,
        'issued_at' => now()->addMonth(),
        'status' => 'issued',
    ]);
    $token = $user->createToken('student-monthly-bills')->plainTextToken;

    $this->withToken($token)
        ->postJson('/api/v1/pwa/student/bills/' . $firstBill->id . '/payment', ['payment_method' => 'btn_va'], [
            'Idempotency-Key' => 'student-pay:bill-selection',
        ])
        ->assertOk();

    $firstAccount = BtnVirtualAccount::query()->where('finance_bill_id', $firstBill->id)->firstOrFail();
    $firstTrxId = $firstAccount->trx_id;

    $this->withToken($token)
        ->postJson('/api/v1/pwa/student/bills/' . $secondBill->id . '/payment', ['payment_method' => 'btn_va'], [
            'Idempotency-Key' => 'student-pay:bill-selection',
        ])
        ->assertOk()
        ->assertJsonPath('data.invoice_id', $secondBill->id)
        ->assertJsonPath('data.latest_operation', 'update')
        ->assertJsonPath('data.latest_operation_status', 'succeeded')
        ->assertJsonPath('data.payment_attempt_status', 'pending');

    $updateOperation = BtnVaOperation::query()->where('finance_bill_id', $secondBill->id)->where('operation', 'update')->firstOrFail();
    $account = BtnVirtualAccount::query()->whereKey($updateOperation->btn_va_lifecycle_account_id)->firstOrFail();
    $inquiryOperation = BtnVaOperation::query()
        ->where('btn_va_lifecycle_account_id', $account->getKey())
        ->where('operation', 'inquiry')
        ->firstOrFail();
    $targetAttempt = FinancePaymentAttempt::query()->where('finance_bill_id', $secondBill->id)->firstOrFail();

    expect(BtnVirtualAccount::query()->where('btn_payer_identity_id', $account->btn_payer_identity_id)->count())->toBe(1)
        ->and($this->createRequestCount)->toBe(1)
        ->and($this->inquiryRequestCount)->toBe(1)
        ->and($this->updateRequestCount)->toBe(1)
        ->and($account->refresh()->finance_bill_id)->toBe($secondBill->id)
        ->and($account->finance_payment_attempt_id)->toBe($targetAttempt->getKey())
        ->and($account->trx_id)->toBe($firstTrxId)
        ->and(FinancePaymentAttempt::query()->where('finance_bill_id', $firstBill->id)->value('status'))->toBe('cancelled')
        ->and((string) $inquiryOperation->finance_bill_id)->toBe((string) $firstBill->getKey())
        ->and((string) $inquiryOperation->finance_payment_attempt_id)->toBe((string) FinancePaymentAttempt::query()->where('finance_bill_id', $firstBill->id)->value('id'))
        ->and($updateOperation->status)->toBe(BtnVaOperationStatus::Succeeded)
        ->and($updateOperation->trx_id)->toBe($firstTrxId)
        ->and($updateOperation->request_payload_encrypted['trxId'])->toBe($firstTrxId)
        ->and($updateOperation->request_payload_encrypted['virtualAccountNo'])->toBe($account->virtual_account_no)
        ->and($updateOperation->request_payload_encrypted['totalAmount']['value'])->toBe('1300.00')
        ->and(FinancePaymentAttempt::query()->where('finance_bill_id', $secondBill->id)->value('status'))->toBe('pending')
        ->and(BtnVaOperation::query()->where('finance_bill_id', $secondBill->id)->where('operation', 'create')->count())->toBe(0)
        ->and($firstBill->refresh()->status)->toBe('issued')
        ->and($secondBill->refresh()->status)->toBe('issued');
});

it('routes SaaS Student VA to Tenant Giro and fails closed when Giro is missing', function (): void {
    [$tenant, $user, , $bill] = studentFinanceBtnApiBill();
    PlatformSetting::query()->whereKey(1)->update([
        'deployment_mode' => DeploymentMode::SaaSMultiTenant->value,
        'version' => 4,
    ]);
    TenantBtnGiroDestination::query()->create([
        'tenant_id' => $tenant->id,
        'bank_identifier' => 'BTN',
        'account_number_encrypted' => '123456789012',
        'account_number_last4' => '9012',
        'account_name_encrypted' => 'Tenant Recipient',
        'version' => 1,
    ]);
    $token = $user->createToken('student-saas-route')->plainTextToken;

    $this->withToken($token)
        ->postJson('/api/v1/pwa/student/bills/' . $bill->id . '/payment', ['payment_method' => 'btn_va'], [
            'Idempotency-Key' => 'student-pay:saas',
        ])
        ->assertOk();

    $request = collect(Http::recorded())
        ->map(fn (array $pair): Request => $pair[0])
        ->first(fn (Request $request): bool => str_ends_with($request->url(), '/create-va'));
    expect($request?->data()['additionalInfo']['currentAccountNo'])->toBe('123456789012');

    [, $userWithoutGiro, , $billWithoutGiro] = studentFinanceBtnApiBill();
    $tokenWithoutGiro = $userWithoutGiro->createToken('student-saas-no-giro')->plainTextToken;
    $this->app['auth']->forgetGuards();
    $this->withToken($tokenWithoutGiro)
        ->postJson('/api/v1/pwa/student/bills/' . $billWithoutGiro->id . '/payment', ['payment_method' => 'btn_va'], [
            'Idempotency-Key' => 'student-pay:saas-no-giro',
        ])
        ->assertStatus(409);

    expect($this->createRequestCount)->toBe(1);
});

it('requires btn_va and an Idempotency-Key without accepting a client amount', function (): void {
    [, $user, , $bill] = studentFinanceBtnApiBill();
    $token = $user->createToken('student-pay-validation')->plainTextToken;

    $this->withToken($token)
        ->postJson('/api/v1/pwa/student/bills/' . $bill->id . '/payment', ['payment_method' => 'transfer'], [
            'Idempotency-Key' => 'student-pay:invalid-method',
        ])
        ->assertUnprocessable()
        ->assertJsonPath('error_code', 'VALIDATION_ERROR');

    $this->withToken($token)
        ->postJson('/api/v1/pwa/student/bills/' . $bill->id . '/payment', ['payment_method' => 'btn_va', 'amount' => 1])
        ->assertUnprocessable()
        ->assertJsonPath('error_code', 'IDEMPOTENCY_KEY_REQUIRED');

    expect($this->createRequestCount)->toBe(0)
        ->and(BtnVirtualAccount::query()->where('finance_bill_id', $bill->id)->count())->toBe(0);
});

it('rejects paid and cancelled invoices without requesting a VA', function (): void {
    [$tenant, $user, $student, $paidBill] = studentFinanceBtnApiBill();
    $paidBill->update(['status' => 'paid']);
    $cancelledBill = FinanceBill::factory()->create([
        'tenant_id' => $tenant->id,
        'student_id' => $student->id,
        'bill_type_id' => $paidBill->bill_type_id,
        'amount_due' => 1200.5,
        'original_amount' => 1200.5,
        'status' => 'cancelled',
    ]);
    $token = $user->createToken('student-nonpayable-bills')->plainTextToken;

    $this->withToken($token)
        ->postJson('/api/v1/pwa/student/bills/' . $paidBill->id . '/payment', ['payment_method' => 'btn_va'], [
            'Idempotency-Key' => 'student-pay:already-paid',
        ])
        ->assertStatus(409)
        ->assertJsonPath('error_code', 'PAYMENT_NOT_AVAILABLE');

    $this->withToken($token)
        ->postJson('/api/v1/pwa/student/bills/' . $cancelledBill->id . '/payment', ['payment_method' => 'btn_va'], [
            'Idempotency-Key' => 'student-pay:cancelled',
        ])
        ->assertStatus(409)
        ->assertJsonPath('error_code', 'PAYMENT_NOT_AVAILABLE');

    expect($this->createRequestCount)->toBe(0)
        ->and($this->createRequestUrls)->toBe([])
        ->and(BtnVirtualAccount::query()->whereIn('finance_bill_id', [$paidBill->id, $cancelledBill->id])->count())->toBe(0);
});

/** @return array{string, string} */
function makeStudentFinanceBtnApiKeyPair(): array
{
    $options = ['private_key_bits' => 2048, 'private_key_type' => OPENSSL_KEYTYPE_RSA];
    $opensslConfig = 'C:\\Program Files\\Herd\\resources\\app.asar.unpacked\\resources\\bin\\openssl.cnf';
    $exportOptions = [];
    if (is_file($opensslConfig)) {
        $options['config'] = $opensslConfig;
        $exportOptions['config'] = $opensslConfig;
    }

    $key = openssl_pkey_new($options);
    if (! $key instanceof OpenSSLAsymmetricKey || ! openssl_pkey_export($key, $privateKey, null, $exportOptions)) {
        throw new RuntimeException('Unable to create mock BTN signing keys for Student finance API tests.');
    }
    $details = openssl_pkey_get_details($key);
    if (! is_array($details) || ! isset($details['key'])) {
        throw new RuntimeException('Unable to inspect mock BTN signing keys for Student finance API tests.');
    }

    $privatePath = tempnam(sys_get_temp_dir(), 'student-btn-private-');
    $publicPath = tempnam(sys_get_temp_dir(), 'student-btn-public-');
    file_put_contents($privatePath, $privateKey);
    file_put_contents($publicPath, $details['key']);

    return [$privatePath, $publicPath];
}

/** @return array{Tenant, User, Student, FinanceBill} */
function studentFinanceBtnApiBill(bool $issueBillAsAdmin = false): array
{
    $tenant = Tenant::factory()->create();
    $user = User::factory()->create(['tenant_id' => $tenant->id]);
    $studentRole = Role::factory()->create(['tenant_id' => $tenant->id, 'code' => 'siswa']);
    $studentRole->users()->attach($user->id);
    $phone = '+62812' . fake()->unique()->numerify('########');
    $identity = CanonicalIdentity::query()->create(['identity_kind' => CanonicalIdentityKind::Person]);
    IdentityPhone::query()->create([
        'canonical_identity_id' => $identity->id,
        'phone_e164' => $phone,
        'original_input' => $phone,
        'region' => 'ID',
        'claim_status' => 'active',
        'is_primary' => true,
    ]);
    $student = Student::factory()->create([
        'tenant_id' => $tenant->id,
        'user_id' => $user->id,
        'phone' => $phone,
        'name' => 'API Test Student',
        'registration_status' => 'accepted',
        'player_status' => 'active',
    ]);
    $student->forceFill(['canonical_identity_id' => $identity->id])->saveQuietly();
    $billType = BillType::factory()->create([
        'tenant_id' => $tenant->id,
        'billing_cycle' => $issueBillAsAdmin ? 'one_time' : 'four_monthly',
        'default_amount' => 1200.5,
    ]);
    if ($issueBillAsAdmin) {
        $admin = User::factory()->create(['tenant_id' => $tenant->id]);
        $adminRole = Role::factory()->create(['tenant_id' => $tenant->id, 'code' => 'admin']);
        $adminRole->users()->attach($admin->id);
        $bill = app(CreateFinanceBill::class)($admin, [
            'student_id' => $student->id,
            'bill_type_id' => $billType->id,
            'title' => 'Iuran Bulanan',
        ]);
    } else {
        $bill = FinanceBill::factory()->create([
            'tenant_id' => $tenant->id,
            'student_id' => $student->id,
            'bill_type_id' => $billType->id,
            'title' => ['id' => 'Iuran Bulanan', 'en' => 'Monthly Fee'],
            'amount_due' => 1200.5,
            'original_amount' => 1200.5,
            'status' => 'issued',
        ]);
    }
    PaymentMethod::query()->updateOrCreate(
        ['tenant_id' => $tenant->id, 'code' => 'va'],
        ['is_active' => true],
    );

    return [$tenant, $user, $student, $bill];
}

function recordTrustedStudentFinanceInquiry(BtnVirtualAccount $account, string $inquiryRequestId): BtnVaInquiry
{
    return BtnVaInquiry::query()->create([
        'merchant_owner_type' => $account->merchant_owner_type,
        'merchant_owner_key' => $account->merchant_owner_key,
        'deployment_mode' => $account->deployment_mode,
        'deployment_mode_version' => $account->deployment_mode_version,
        'tenant_id' => $account->tenant_id,
        'btn_va_lifecycle_account_id' => $account->getKey(),
        'finance_bill_id' => $account->finance_bill_id,
        'finance_payment_attempt_id' => $account->finance_payment_attempt_id,
        'partner_service_id' => $account->partner_service_id,
        'customer_no' => $account->customer_no,
        'virtual_account_no' => $account->virtual_account_no,
        'trx_id' => $account->trx_id,
        'inquiry_request_id' => $inquiryRequestId,
        'request_fingerprint' => hash('sha256', $inquiryRequestId . $account->getKey()),
    ]);
}
