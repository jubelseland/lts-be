<?php

use App\DTOs\BtnCredentialMetadata;
use App\Enums\BtnVaOperationStatus;
use App\Enums\BtnVirtualAccountStatus;
use App\Enums\CanonicalIdentityKind;
use App\Enums\DeploymentMode;
use App\Exceptions\BtnSnapException;
use App\Exceptions\BtnStatusInquiryIdentifierUnavailable;
use App\Models\BillType;
use App\Models\BtnCredentialOwnershipConfirmation;
use App\Models\BtnVaInquiry;
use App\Models\BtnVirtualAccount;
use App\Models\CanonicalIdentity;
use App\Models\FinanceBill;
use App\Models\FinancePaymentAttempt;
use App\Models\IdentityPhone;
use App\Models\PaymentMethod;
use App\Models\PlatformSetting;
use App\Models\Student;
use App\Models\Tenant;
use App\Models\TenantBtnGiroDestination;
use App\Services\BtnCredentialFingerprint;
use App\Services\BtnPaymentReadiness;
use App\Services\BtnPaymentReconciliationService;
use App\Services\BtnSnapTransactionClient;
use App\Services\BtnVirtualAccountLifecycle;
use App\Services\ModeSwitchPreflight;
use App\Services\PhoneClaimService;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

beforeEach(function (): void {
    config([
        'phone_registry.writes_enabled' => false,
        'btn.base_url' => 'https://devapi.btn.co.id',
        'btn.institution_code' => '9333',
        'btn.oauth_id' => 'test-oauth-id',
        'btn.api_key' => 'test-partner-id',
        'btn.api_secret' => 'test-api-secret',
        'btn.private_key_path' => null,
        'btn.origin' => 'https://ssb.example.test',
        'btn.channel_id' => '00001',
        'btn.partner_service_id' => '93333',
        'btn.timeout' => 8,
        'btn.connect_timeout' => 2,
        'btn.token_cache_safety_margin' => 30,
    ]);

    $keyOptions = ['private_key_bits' => 2048, 'private_key_type' => OPENSSL_KEYTYPE_RSA];
    $herdOpenSslConfig = 'C:\\Program Files\\Herd\\resources\\app.asar.unpacked\\resources\\bin\\openssl.cnf';
    $exportOptions = [];
    if (is_file($herdOpenSslConfig)) {
        $keyOptions['config'] = $herdOpenSslConfig;
        $exportOptions['config'] = $herdOpenSslConfig;
    }
    $key = openssl_pkey_new($keyOptions);
    if (! $key instanceof OpenSSLAsymmetricKey || ! openssl_pkey_export($key, $privateKey, null, $exportOptions)) {
        throw new RuntimeException('Unable to create a mock BTN signing key for tests: ' . (is_file($herdOpenSslConfig) ? 'configuration file exists; ' : 'configuration file is missing; ') . (openssl_error_string() ?: 'no OpenSSL diagnostic'));
    }
    $this->btnKeyPath = tempnam(sys_get_temp_dir(), 'btn-lifecycle-');
    file_put_contents($this->btnKeyPath, $privateKey);
    $this->btnPublicKeyPath = tempnam(sys_get_temp_dir(), 'btn-public-');
    file_put_contents($this->btnPublicKeyPath, openssl_pkey_get_details($key)['key']);
    config(['btn.private_key_path' => $this->btnKeyPath]);
    config(['btn.public_key_path' => $this->btnPublicKeyPath]);

    $credentialFingerprint = app(BtnCredentialFingerprint::class)->current();
    foreach (DeploymentMode::cases() as $mode) {
        BtnCredentialOwnershipConfirmation::query()->create([
            'deployment_mode' => $mode->value,
            'credential_fingerprint' => $credentialFingerprint,
            'confirmed_by_platform_user_id' => null,
            'confirmed_at' => now(),
        ]);
    }
    PlatformSetting::query()->whereKey(1)->update(['btn_provider_enabled' => true]);

    $this->responseHandler = fn (Request $request): mixed => btnLifecycleResponseFor($request);
    Http::fake(fn (Request $request): mixed => ($this->responseHandler)($request));
});

afterEach(function (): void {
    if (isset($this->btnKeyPath) && is_file($this->btnKeyPath)) {
        unlink($this->btnKeyPath);
    }
    if (isset($this->btnPublicKeyPath) && is_file($this->btnPublicKeyPath)) {
        unlink($this->btnPublicKeyPath);
    }
});

it('creates an exact mock BTN VA once and keeps Finance unpaid', function (): void {
    [$tenant, $bill] = btnLifecycleBill();
    PlatformSetting::query()->whereKey(1)->update(['deployment_mode' => DeploymentMode::DedicatedTenant->value, 'version' => 1]);
    expect(app(BtnPaymentReadiness::class)->evaluate(DeploymentMode::DedicatedTenant)->blockers)->toBeEmpty();

    $this->responseHandler = function (Request $request): mixed {
        if (! str_ends_with($request->url(), '/transfer-va/create-va')) {
            return btnLifecycleResponseFor($request);
        }

        $payload = json_decode($request->body(), true);
        $payload = is_array($payload) ? $payload : [];
        $data = btnLifecycleResponseData($payload);
        if (is_array($data['additionalInfo'] ?? null)) {
            $data['additionalInfo']['paymentCode'] = '330088';
        }

        return btnLifecycleHttpResponse([
            'responseCode' => '2002700',
            'responseMessage' => 'Request has been processed successfully',
            'virtualAccountData' => $data,
        ]);
    };

    $account = app(BtnVirtualAccountLifecycle::class)->createStudentBill($bill, 'checkout:invoice-1');
    $operation = $account->operations()->firstOrFail();

    expect($account->status)->toBe(BtnVirtualAccountStatus::Active)
        ->and(strlen($account->virtual_account_no))->toBe(17)
        ->and($account->virtual_account_no)->toMatch('/^93333[0-9]{12}$/')
        ->and(strlen($account->customer_no))->toBe(12)
        ->and($account->customer_no)->toBe('081234567890')
        ->and($account->customer_no)->toBe(substr($account->virtual_account_no, -12))
        ->and($account->customer_no)->not->toBe($account->virtual_account_no)
        ->and($account->current_account_no_encrypted)->toBe('')
        ->and($operation->status)->toBe(BtnVaOperationStatus::Succeeded)
        ->and($operation->request_payload_encrypted['partnerServiceId'])->toBe('93333')
        ->and($operation->request_payload_encrypted['virtualAccountNo'])->toBe($account->virtual_account_no)
        ->and(strlen($operation->request_payload_encrypted['virtualAccountNo']))->toBe(17)
        ->and($operation->request_payload_encrypted['virtualAccountNo'])->toMatch('/^93333[0-9]{12}$/')
        ->and($account->wire_virtual_account_no)->toBe($account->virtual_account_no)
        ->and($account->partner_service_id)->toBe('   93333')
        ->and($operation->request_payload_encrypted['additionalInfo']['paymentCode'])->toBe('')
        ->and($operation->response_payload_encrypted['responseCode'])->toBe('2002700')
        ->and($operation->response_payload_encrypted['responseMessage'])->toBe('Request has been processed successfully')
        ->and($operation->response_payload_encrypted['virtualAccountData']['additionalInfo']['paymentCode'])->toBe('330088')
        ->and(FinanceBill::query()->findOrFail($bill->id)->status)->toBe('issued')
        ->and($bill->payments()->count())->toBe(0)
        ->and($bill->paymentAttempts()->count())->toBe(0)
        ->and(app(ModeSwitchPreflight::class)->evaluate(DeploymentMode::SaaSMultiTenant)->allowed)->toBeFalse();

    $expectedBody = json_encode($operation->request_payload_encrypted, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
    Http::assertSent(function (Request $request) use ($operation, $expectedBody): bool {
        $headers = $request->headers();
        $timestamp = $headers['X-TIMESTAMP'][0] ?? '';
        $accessToken = str_replace('Bearer ', '', $headers['Authorization'][0] ?? '');
        $canonical = 'POST:/snap/v1/transfer-va/create-va:' . $accessToken . ':' . hash('sha256', $expectedBody) . ':' . $timestamp;

        return str_ends_with($request->url(), '/snap/v1/transfer-va/create-va')
            && $request->body() === $expectedBody
            && ($headers['X-EXTERNAL-ID'][0] ?? null) === $operation->external_id
            && ($headers['CHANNEL-ID'][0] ?? null) === '00001'
            && ($headers['Origin'][0] ?? null) === 'https://ssb.example.test'
            && ($headers['X-SIGNATURE'][0] ?? null) === base64_encode(hash_hmac('sha512', $canonical, 'test-api-secret', true));
    });

    app(BtnVirtualAccountLifecycle::class)->createStudentBill($bill, 'checkout:invoice-1-refresh');
    app(BtnVirtualAccountLifecycle::class)->createStudentBill($bill, 'checkout:invoice-1');
    expect(collect(Http::recorded())->map(fn (array $pair): string => $pair[0]->url())->all())->toBe([
        'https://devapi.btn.co.id/snap/v1/access-token/b2b',
        'https://devapi.btn.co.id/snap/v1/transfer-va/create-va',
    ]);
});

it('retains a new VA generation when the same canonical Student identity changes phone', function (): void {
    [$tenant, $bill] = btnLifecycleBill();
    PlatformSetting::query()->whereKey(1)->update(['deployment_mode' => DeploymentMode::DedicatedTenant->value, 'version' => 1]);
    $service = app(BtnVirtualAccountLifecycle::class);
    $firstAccount = $service->createStudentBill($bill, 'checkout:old-phone');
    $student = $bill->student()->firstOrFail();
    $identity = $student->canonicalIdentity()->firstOrFail();

    app(PhoneClaimService::class)->changePrimary($identity, '+6281234567891');
    $student->forceFill(['phone' => '+6281234567891'])->saveQuietly();
    $nextBill = FinanceBill::factory()->create([
        'tenant_id' => $tenant->id,
        'student_id' => $student->id,
        'bill_type_id' => $bill->bill_type_id,
        'title' => ['id' => 'Iuran Lanjutan', 'en' => 'Next Training Fee'],
        'original_amount' => 1200.5,
        'amount_due' => 1200.5,
        'status' => 'issued',
    ]);
    $secondAccount = $service->createStudentBill($nextBill, 'checkout:new-phone');

    expect($secondAccount->generation)->toBe(2)
        ->and($secondAccount->btn_payer_identity_id)->toBe($firstAccount->btn_payer_identity_id)
        ->and($secondAccount->customer_no)->toBe('081234567891')
        ->and($secondAccount->customer_no)->not->toBe($firstAccount->customer_no)
        ->and($firstAccount->customer_no)->toBe('081234567890')
        ->and($secondAccount->virtual_account_no)->not->toBe($firstAccount->virtual_account_no)
        ->and($firstAccount->refresh()->status)->toBe(BtnVirtualAccountStatus::Active)
        ->and($firstAccount->phone_e164)->toBe('+6281234567890');
});

it('keeps timeout outcomes unknown and refuses blind retries', function (): void {
    [$tenant, $bill] = btnLifecycleBill();
    PlatformSetting::query()->whereKey(1)->update(['deployment_mode' => DeploymentMode::DedicatedTenant->value, 'version' => 1]);
    $this->transactionRequestCount = 0;
    $this->responseHandler = function (Request $request): mixed {
        if (str_ends_with($request->url(), '/access-token/b2b')) {
            return btnLifecycleHttpResponse(['responseCode' => '2007300', 'responseMessage' => 'Successful', 'accessToken' => 'test-token', 'tokenType' => 'Bearer', 'expiresIn' => '900']);
        }

        $this->transactionRequestCount++;

        throw new ConnectionException('transport failed');
    };

    $account = app(BtnVirtualAccountLifecycle::class)->createStudentBill($bill, 'checkout:timeout-1');

    expect($account->status)->toBe(BtnVirtualAccountStatus::Prepared)
        ->and($account->operations()->firstOrFail()->status)->toBe(BtnVaOperationStatus::Unknown)
        ->and(app(ModeSwitchPreflight::class)->evaluate(DeploymentMode::SaaSMultiTenant)->allowed)->toBeFalse()
        ->and(fn () => app(BtnVirtualAccountLifecycle::class)->createStudentBill($bill, 'checkout:timeout-1'))
        ->toThrow(BtnSnapException::class, 'Previous BTN Create VA operation requires reconciliation or review.');

    expect($this->transactionRequestCount)->toBe(1);
});

it('rejects a Create VA when token transport fails and allows a safe retry with a new idempotency key', function (): void {
    [$tenant, $bill] = btnLifecycleBill();
    PlatformSetting::query()->whereKey(1)->update(['deployment_mode' => DeploymentMode::DedicatedTenant->value, 'version' => 1]);
    $this->responseHandler = function (Request $request): mixed {
        if (str_ends_with($request->url(), '/access-token/b2b')) {
            throw new ConnectionException('token transport failed');
        }

        throw new RuntimeException('Create VA must not be sent when token retrieval fails.');
    };

    expect(fn () => app(BtnVirtualAccountLifecycle::class)->createStudentBill($bill, 'checkout:token-transport-failed'))
        ->toThrow(BtnSnapException::class, 'BTN token request could not be completed.');

    $account = BtnVirtualAccount::query()->where('finance_bill_id', $bill->getKey())->firstOrFail();
    $failedOperation = $account->operations()->firstOrFail();
    expect($account->status)->toBe(BtnVirtualAccountStatus::Rejected)
        ->and($failedOperation->status)->toBe(BtnVaOperationStatus::Rejected)
        ->and($failedOperation->response_message)->toBe('Autentikasi ke BTN belum berhasil; transaksi VA belum dikirim.')
        ->and($failedOperation->completed_at)->not->toBeNull()
        ->and(collect(Http::recorded())->map(fn (array $pair): Request => $pair[0])->filter(fn (Request $request): bool => str_ends_with($request->url(), '/create-va')))->toHaveCount(0);

    $this->responseHandler = fn (Request $request): mixed => btnLifecycleResponseFor($request);
    $retriedAccount = app(BtnVirtualAccountLifecycle::class)->createStudentBill($bill, 'checkout:token-transport-retry');

    expect($retriedAccount->getKey())->toBe($account->getKey())
        ->and($retriedAccount->status)->toBe(BtnVirtualAccountStatus::Active)
        ->and($retriedAccount->operations()->count())->toBe(2)
        ->and($failedOperation->refresh()->status)->toBe(BtnVaOperationStatus::Rejected);
});

it('reconciles an unknown Create result through Inquiry without interpreting paidBill', function (): void {
    [$tenant, $bill] = btnLifecycleBill();
    PlatformSetting::query()->whereKey(1)->update(['deployment_mode' => DeploymentMode::DedicatedTenant->value, 'version' => 1]);
    $this->responseHandler = function (Request $request): mixed {
        if (str_ends_with($request->url(), '/access-token/b2b')) {
            return btnLifecycleHttpResponse(['responseCode' => '2007300', 'responseMessage' => 'Successful', 'accessToken' => 'test-token', 'tokenType' => 'Bearer', 'expiresIn' => '900']);
        }

        throw new ConnectionException('transport failed');
    };

    $account = app(BtnVirtualAccountLifecycle::class)->createStudentBill($bill, 'checkout:unknown-create');
    expect($account->status)->toBe(BtnVirtualAccountStatus::Prepared);

    $this->responseHandler = fn (Request $request): mixed => btnLifecycleResponseFor($request);
    $inquiry = app(BtnVirtualAccountLifecycle::class)->inquire($account, 'reconcile:create-timeout');
    $account->refresh();
    $originalCreate = $account->operations()->where('operation', 'create')->firstOrFail();

    expect($inquiry->status)->toBe(BtnVaOperationStatus::Succeeded)
        ->and($originalCreate->status)->toBe(BtnVaOperationStatus::Reconciled)
        ->and($account->status)->toBe(BtnVirtualAccountStatus::Active)
        ->and($inquiry->response_payload_encrypted['virtualAccountData']['additionalInfo']['paidBill'])->toBe('0')
        ->and($bill->refresh()->status)->toBe('issued')
        ->and($bill->payments()->count())->toBe(0);
});

it('does not retry a Create VA after the documented access-token rejection', function (): void {
    [$tenant, $bill] = btnLifecycleBill();
    PlatformSetting::query()->whereKey(1)->update(['deployment_mode' => DeploymentMode::DedicatedTenant->value, 'version' => 1]);
    $createCalls = 0;
    $tokenCalls = 0;
    $this->responseHandler = function (Request $request) use (&$createCalls, &$tokenCalls): mixed {
        if (str_ends_with($request->url(), '/access-token/b2b')) {
            $tokenCalls++;

            return btnLifecycleHttpResponse([
                'responseCode' => '2007300',
                'responseMessage' => 'Successful',
                'accessToken' => 'token-' . $tokenCalls,
                'tokenType' => 'Bearer',
                'expiresIn' => '900',
            ]);
        }

        $createCalls++;
        if ($createCalls === 1) {
            return btnLifecycleHttpResponse(['responseCode' => '4012701', 'responseMessage' => 'Access Token Invalid'], 401);
        }

        return btnLifecycleHttpResponse(['responseCode' => '2002700', 'responseMessage' => 'Request has been processed successfully'], 200);
    };

    $account = app(BtnVirtualAccountLifecycle::class)->createStudentBill($bill, 'checkout:refresh-token');
    $createRequests = collect(Http::recorded())
        ->map(fn (array $pair): Request => $pair[0])
        ->filter(fn (Request $request): bool => str_ends_with($request->url(), '/create-va'))
        ->values();

    $operation = $account->operations()->firstOrFail();

    expect($account->status)->toBe(BtnVirtualAccountStatus::Rejected)
        ->and($operation->status)->toBe(BtnVaOperationStatus::Rejected)
        ->and($operation->response_code)->toBe('4012701')
        ->and($createCalls)->toBe(1)
        ->and($tokenCalls)->toBe(1)
        ->and($createRequests)->toHaveCount(1)
        ->and($operation->provider_request_ids)->toBe([$createRequests[0]->header('X-EXTERNAL-ID')[0]])
        ->and($bill->refresh()->status)->toBe('issued')
        ->and($bill->payments()->count())->toBe(0);
});

it('records BTN 4002702 as rejected without automatic retry and preserves the rejected operation', function (): void {
    [$tenant, $bill] = btnLifecycleBill();
    PlatformSetting::query()->whereKey(1)->update(['deployment_mode' => DeploymentMode::DedicatedTenant->value, 'version' => 1]);
    $createCalls = 0;
    $this->responseHandler = function (Request $request) use (&$createCalls): mixed {
        if (str_ends_with($request->url(), '/access-token/b2b')) {
            return btnLifecycleHttpResponse([
                'responseCode' => '2007300',
                'responseMessage' => 'Successful',
                'accessToken' => 'payment-code-optional-test-token',
                'tokenType' => 'Bearer',
                'expiresIn' => '900',
            ]);
        }

        $createCalls++;

        return btnLifecycleHttpResponse([
            'responseCode' => '4002702',
            'responseMessage' => 'Invalid Mandatory Field additionalInfo paymentCode',
        ], 400);
    };

    $account = app(BtnVirtualAccountLifecycle::class)->createStudentBill($bill, 'checkout:payment-code-optional');
    $operation = $account->operations()->where('operation', 'create')->firstOrFail();
    $payload = $operation->request_payload_encrypted;

    expect($account->status)->toBe(BtnVirtualAccountStatus::Rejected)
        ->and($operation->status)->toBe(BtnVaOperationStatus::Rejected)
        ->and($operation->response_code)->toBe('4002702')
        ->and(strlen($operation->response_message))->toBeLessThanOrEqual(120)
        ->and($operation->response_payload_encrypted['responseMessage'])->toBe('Invalid Mandatory Field additionalInfo paymentCode')
        ->and(array_key_exists('paymentCode', $payload['additionalInfo']))->toBeTrue()
        ->and($payload['additionalInfo']['paymentCode'])->toBe('')
        ->and($createCalls)->toBe(1)
        ->and($bill->refresh()->status)->toBe('issued')
        ->and($bill->payments()->count())->toBe(0);

    expect(fn () => app(BtnVirtualAccountLifecycle::class)->createStudentBill($bill, 'checkout:payment-code-optional'))
        ->toThrow(BtnSnapException::class, 'Previous BTN Create VA operation requires reconciliation or review.');

    expect($createCalls)->toBe(1)
        ->and($operation->refresh()->status)->toBe(BtnVaOperationStatus::Rejected)
        ->and($operation->response_code)->toBe('4002702');
});

it('preserves a rejected Create VA and permits a distinct explicit retry without duplicating the VA account', function (): void {
    [$tenant, $bill] = btnLifecycleBill();
    PlatformSetting::query()->whereKey(1)->update(['deployment_mode' => DeploymentMode::DedicatedTenant->value, 'version' => 1]);
    $createCalls = 0;
    $this->responseHandler = function (Request $request) use (&$createCalls): mixed {
        if (str_ends_with($request->url(), '/access-token/b2b')) {
            return btnLifecycleHttpResponse([
                'responseCode' => '2007300',
                'responseMessage' => 'Successful',
                'accessToken' => 'retry-test-token',
                'tokenType' => 'Bearer',
                'expiresIn' => '900',
            ]);
        }

        $createCalls++;

        return btnLifecycleHttpResponse([
            'responseCode' => '4002702',
            'responseMessage' => 'Invalid Mandatory Field additionalInfo paymentCode',
        ], 400);
    };

    $lifecycle = app(BtnVirtualAccountLifecycle::class);
    $firstAccount = $lifecycle->createStudentBill($bill, 'checkout:payment-code-first');
    $firstOperation = $firstAccount->operations()->where('operation', 'create')->firstOrFail();
    $secondAccount = $lifecycle->createStudentBill($bill, 'checkout:payment-code-corrected');
    $secondOperation = $secondAccount->operations()
        ->where('operation', 'create')
        ->where('trx_id', $secondAccount->trx_id)
        ->firstOrFail();

    expect($secondAccount->is($firstAccount))
        ->and(BtnVirtualAccount::query()->where('finance_bill_id', $bill->getKey())->count())->toBe(1)
        ->and($firstAccount->operations()->where('operation', 'create')->count())->toBe(2)
        ->and($firstOperation->refresh()->status)->toBe(BtnVaOperationStatus::Rejected)
        ->and($firstOperation->response_code)->toBe('4002702')
        ->and($firstOperation->response_payload_encrypted['responseMessage'])->toBe('Invalid Mandatory Field additionalInfo paymentCode')
        ->and($secondOperation->status)->toBe(BtnVaOperationStatus::Rejected)
        ->and($secondOperation->response_code)->toBe('4002702')
        ->and($secondOperation->idempotency_key)->not->toBe($firstOperation->idempotency_key)
        ->and($secondOperation->trx_id)->not->toBe($firstOperation->trx_id)
        ->and($secondOperation->external_id)->not->toBe($firstOperation->external_id)
        ->and($createCalls)->toBe(2)
        ->and($bill->refresh()->status)->toBe('issued')
        ->and($bill->payments()->count())->toBe(0)
        ->and($bill->paymentAttempts()->count())->toBe(0);

    expect(fn () => $lifecycle->createStudentBill($bill, 'checkout:payment-code-first'))
        ->toThrow(BtnSnapException::class, 'Previous BTN Create VA operation requires reconciliation or review.');

    expect($createCalls)->toBe(2);
});

it('serializes an explicitly supplied paymentCode and does not resend after BTN 4002702', function (): void {
    $createCalls = 0;
    $this->responseHandler = function (Request $request) use (&$createCalls): mixed {
        if (str_ends_with($request->url(), '/access-token/b2b')) {
            return btnLifecycleHttpResponse([
                'responseCode' => '2007300',
                'responseMessage' => 'Successful',
                'accessToken' => 'payment-code-test-token',
                'tokenType' => 'Bearer',
                'expiresIn' => '900',
            ]);
        }

        $createCalls++;

        return btnLifecycleHttpResponse([
            'responseCode' => '4002702',
            'responseMessage' => 'Invalid Mandatory Field additionalInfo paymentCode',
        ], 400);
    };
    $payload = [
        'partnerServiceId' => ' 12345',
        'customerNo' => '081234567890',
        'virtualAccountNo' => '  12345081234567890',
        'virtualAccountName' => 'TEST PAYER',
        'trxId' => '1234567890123456789',
        'totalAmount' => ['value' => '1000.00', 'currency' => 'IDR'],
        'virtualAccountTrxType' => 'F',
        'expiredDate' => '',
        'additionalInfo' => [
            'paymentCode' => 'TEST001',
            'currentAccountNo' => '',
        ],
    ];

    $response = app(BtnSnapTransactionClient::class)->sendOnce(
        '/snap/v1/transfer-va/create-va',
        $payload,
        'MOCKTEST00000001',
    );
    $createRequests = collect(Http::recorded())
        ->map(fn (array $pair): Request => $pair[0])
        ->filter(fn (Request $request): bool => str_ends_with($request->url(), '/transfer-va/create-va'))
        ->values();

    expect($response->httpStatus)->toBe(400)
        ->and($response->responseCode)->toBe('4002702')
        ->and($response->responseMessage)->toBe('Invalid Mandatory Field additionalInfo paymentCode')
        ->and($createCalls)->toBe(1)
        ->and($createRequests)->toHaveCount(1)
        ->and($createRequests[0]->data()['additionalInfo']['paymentCode'])->toBe('TEST001');
});

it('parses the nine sanitized outbound lifecycle contract fixtures as JSON', function (): void {
    $fixtureDirectory = base_path('tests/Fixtures/BtnSnap');
    $fixturePaths = glob($fixtureDirectory . '/*.json');

    expect($fixturePaths)->toHaveCount(9);
    foreach ($fixturePaths as $fixturePath) {
        expect(json_decode(file_get_contents($fixturePath), true, flags: JSON_THROW_ON_ERROR))->toBeArray();
    }
});

it('stores Inquiry VA paidBill without interpreting it or settling the invoice', function (): void {
    [$tenant, $bill] = btnLifecycleBill();
    PlatformSetting::query()->whereKey(1)->update(['deployment_mode' => DeploymentMode::DedicatedTenant->value, 'version' => 1]);
    $account = app(BtnVirtualAccountLifecycle::class)->createStudentBill($bill, 'checkout:inquiry-setup');

    $inquiry = app(BtnVirtualAccountLifecycle::class)->inquire($account, 'inquiry:one');

    expect($inquiry->status)->toBe(BtnVaOperationStatus::Succeeded)
        ->and($inquiry->response_payload_encrypted['virtualAccountData']['additionalInfo']['paidBill'])->toBe('0')
        ->and($account->refresh()->status)->toBe(BtnVirtualAccountStatus::Active)
        ->and($bill->refresh()->status)->toBe('issued')
        ->and($bill->payments()->count())->toBe(0);
});

it('runs scheduled Inquiry for active pending BTN attempts', function (): void {
    [$tenant, $bill] = btnLifecycleBill();
    PlatformSetting::query()->whereKey(1)->update(['deployment_mode' => DeploymentMode::DedicatedTenant->value, 'version' => 1]);
    $method = PaymentMethod::factory()->create(['tenant_id' => $tenant->id]);
    $attempt = createBtnLifecycleAttempt([
        'tenant_id' => $tenant->id,
        'finance_bill_id' => $bill->id,
        'payment_method_id' => $method->id,
        'provider' => 'btn_snap',
        'amount' => '1200.50',
        'status' => 'pending',
    ]);
    $account = app(BtnVirtualAccountLifecycle::class)->createStudentBill($bill, 'checkout:scheduled-inquiry', $attempt);

    $exitCode = Artisan::call('btn:payments:reconcile-pending');

    expect($exitCode)->toBe(0)
        ->and(Artisan::output())->toContain('scanned=1')
        ->and($account->operations()->where('operation', 'inquiry')->count())->toBe(1);
    Http::assertSent(fn (Request $request): bool => str_ends_with($request->url(), '/inquiry-va'));
});

it('skips scheduled Inquiry for inactive BTN VAs', function (): void {
    [$tenant, $bill] = btnLifecycleBill();
    PlatformSetting::query()->whereKey(1)->update(['deployment_mode' => DeploymentMode::DedicatedTenant->value, 'version' => 1]);
    $method = PaymentMethod::factory()->create(['tenant_id' => $tenant->id]);
    $attempt = createBtnLifecycleAttempt([
        'tenant_id' => $tenant->id,
        'finance_bill_id' => $bill->id,
        'payment_method_id' => $method->id,
        'provider' => 'btn_snap',
        'amount' => '1200.50',
        'status' => 'pending',
    ]);
    $account = app(BtnVirtualAccountLifecycle::class)->createStudentBill($bill, 'checkout:inactive-scheduled-inquiry', $attempt);
    $account->forceFill(['status' => BtnVirtualAccountStatus::Inactive])->save();

    $exitCode = Artisan::call('btn:payments:reconcile-pending');

    expect($exitCode)->toBe(0)
        ->and(Artisan::output())->toContain('scanned=0')
        ->and($account->operations()->where('operation', 'inquiry')->count())->toBe(0);
    Http::assertSentCount(2);
});

it('prioritizes VAs without a recent Inquiry to avoid repeatedly selecting the oldest VA', function (): void {
    $createPendingAccount = function (string $key): BtnVirtualAccount {
        [$tenant, $bill] = btnLifecycleBill(phone: '+6281234' . random_int(100000, 999999));
        $method = PaymentMethod::factory()->create(['tenant_id' => $tenant->id]);
        $attempt = createBtnLifecycleAttempt([
            'tenant_id' => $tenant->id,
            'finance_bill_id' => $bill->id,
            'payment_method_id' => $method->id,
            'provider' => 'btn_snap',
            'amount' => '1200.50',
            'status' => 'pending',
        ]);

        return app(BtnVirtualAccountLifecycle::class)->createStudentBill($bill, 'checkout:' . $key, $attempt);
    };

    PlatformSetting::query()->whereKey(1)->update(['deployment_mode' => DeploymentMode::DedicatedTenant->value, 'version' => 1]);
    $oldestAccount = $createPendingAccount('round-robin-oldest');
    $oldInquiry = $oldestAccount->operations()->where('operation', 'create')->firstOrFail()->replicate();
    $oldInquiry->forceFill([
        'operation' => 'inquiry',
        'idempotency_key' => 'old-inquiry:' . $oldestAccount->getKey(),
        'external_id' => 'OLD' . strtoupper(bin2hex(random_bytes(12))),
        'status' => BtnVaOperationStatus::Succeeded,
        'response_code' => '2003000',
        'response_message' => 'Successful',
        'sent_at' => now()->subMinute(),
        'completed_at' => now()->subMinute(),
        'created_at' => now()->subMinute(),
        'updated_at' => now()->subMinute(),
    ])->save();
    $neverInquiredAccount = $createPendingAccount('round-robin-never-inquired');

    $exitCode = Artisan::call('btn:payments:reconcile-pending', ['--limit' => 1]);

    expect($exitCode)->toBe(0)
        ->and($oldestAccount->operations()->where('operation', 'inquiry')->count())->toBe(1)
        ->and($neverInquiredAccount->operations()->where('operation', 'inquiry')->count())->toBe(1);
});

it('keeps a mismatched Inquiry VA observation unknown and leaves the registered amount unchanged', function (): void {
    [$tenant, $bill] = btnLifecycleBill();
    PlatformSetting::query()->whereKey(1)->update(['deployment_mode' => DeploymentMode::DedicatedTenant->value, 'version' => 1]);
    $account = app(BtnVirtualAccountLifecycle::class)->createStudentBill($bill, 'checkout:inquiry-mismatch');
    $this->responseHandler = function (Request $request): mixed {
        if (str_ends_with($request->url(), '/inquiry-va')) {
            $payload = json_decode($request->body(), true, flags: JSON_THROW_ON_ERROR);
            $data = btnLifecycleResponseData($payload);
            $data['totalAmount']['value'] = '1200.51';

            return btnLifecycleHttpResponse([
                'responseCode' => '2003000',
                'responseMessage' => 'Successful',
                'virtualAccountData' => $data,
            ]);
        }

        return btnLifecycleResponseFor($request);
    };

    $operation = app(BtnVirtualAccountLifecycle::class)->inquire($account, 'inquiry:mismatched-amount');

    expect($operation->status)->toBe(BtnVaOperationStatus::Unknown)
        ->and($account->refresh()->total_amount)->toBe('1200.50')
        ->and($account->status)->toBe(BtnVirtualAccountStatus::Active)
        ->and($bill->refresh()->payments()->count())->toBe(0);
});

it('updates only amount and expiry for an unpaid invoice and preserves its route snapshot', function (): void {
    [$tenant, $bill] = btnLifecycleBill();
    PlatformSetting::query()->whereKey(1)->update(['deployment_mode' => DeploymentMode::DedicatedTenant->value, 'version' => 1]);
    $account = app(BtnVirtualAccountLifecycle::class)->createStudentBill($bill, 'checkout:update-setup');

    $operation = app(BtnVirtualAccountLifecycle::class)->updateAmountAndExpiry($account, '1200.50', '', 'update:one');
    $account->refresh();

    expect($operation->status)->toBe(BtnVaOperationStatus::Succeeded)
        ->and($account->total_amount)->toBe('1200.50')
        ->and($operation->previous_state_encrypted['totalAmount'])->toBe('1200.50')
        ->and($operation->previous_state_encrypted['expiredDate'])->toBe('')
        ->and($account->current_account_no_encrypted)->toBe('')
        ->and($bill->payments()->count())->toBe(0);
});

it('stores a successful Status response as an observation without settling Finance', function (): void {
    [$tenant, $bill] = btnLifecycleBill();
    PlatformSetting::query()->whereKey(1)->update(['deployment_mode' => DeploymentMode::DedicatedTenant->value, 'version' => 1]);
    $account = app(BtnVirtualAccountLifecycle::class)->createStudentBill($bill, 'checkout:status-setup');
    recordTrustedBtnLifecycleInquiry($account, 'bank-inquiry-status-01');
    $operation = app(BtnVirtualAccountLifecycle::class)->checkPaymentStatus($account, 'status:incomplete-observation');

    expect($operation->status)->toBe(BtnVaOperationStatus::Succeeded)
        ->and($operation->request_payload_encrypted)->toMatchArray([
            'partnerServiceId' => '   93333',
            'customerNo' => $account->customer_no,
            'virtualAccountNo' => str_pad($account->wire_virtual_account_no, 20, ' ', STR_PAD_LEFT),
            'inquiryRequestId' => 'bank-inquiry-status-01',
            'additionalInfo' => [],
        ])
        ->and(array_key_exists('paymentRequestId', $operation->request_payload_encrypted))->toBeFalse()
        ->and($operation->response_payload_encrypted['virtualAccountData']['paymentFlagStatus'])->toBe('01')
        ->and($account->refresh()->status)->toBe(BtnVirtualAccountStatus::Active)
        ->and($bill->refresh()->status)->toBe('issued')
        ->and($bill->payments()->count())->toBe(0);
});

it('does not settle Finance when Status returns the documented paid-like flag', function (): void {
    [$tenant, $bill] = btnLifecycleBill();
    PlatformSetting::query()->whereKey(1)->update(['deployment_mode' => DeploymentMode::DedicatedTenant->value, 'version' => 1]);
    $account = app(BtnVirtualAccountLifecycle::class)->createStudentBill($bill, 'checkout:status-paid-flag');
    recordTrustedBtnLifecycleInquiry($account, 'bank-inquiry-status-02');
    $this->responseHandler = function (Request $request): mixed {
        if (str_ends_with($request->url(), '/status')) {
            $payload = json_decode($request->body(), true, flags: JSON_THROW_ON_ERROR);
            $data = [
                'partnerServiceId' => $payload['partnerServiceId'],
                'customerNo' => $payload['customerNo'],
                'virtualAccountNo' => $payload['virtualAccountNo'],
                'inquiryRequestId' => $payload['inquiryRequestId'],
                'paidAmount' => ['value' => '1200.50', 'currency' => 'IDR'],
                'totalAmount' => ['value' => '1200.50', 'currency' => 'IDR'],
                'paymentFlagStatus' => '00',
            ];
            if (isset($payload['paymentRequestId'])) {
                $data['paymentRequestId'] = $payload['paymentRequestId'];
            }

            return btnLifecycleHttpResponse([
                'responseCode' => '2002600',
                'responseMessage' => 'Successful',
                'virtualAccountData' => $data,
            ]);
        }

        return btnLifecycleResponseFor($request);
    };

    $operation = app(BtnVirtualAccountLifecycle::class)->checkPaymentStatus($account, 'status:paid-observation');

    expect($operation->status)->toBe(BtnVaOperationStatus::Succeeded)
        ->and($bill->refresh()->status)->toBe('issued')
        ->and($bill->payments()->count())->toBe(0)
        ->and(app(BtnPaymentReconciliationService::class)->scan()['unmapped_bank_status_flags'])->toBe(1)
        ->and(app(BtnPaymentReconciliationService::class)->scan()['bank_status_finance_observation_mismatches'])->toBe(0);
});

it('blocks Update VA after an invoice is paid without contacting BTN', function (): void {
    [$tenant, $bill] = btnLifecycleBill();
    PlatformSetting::query()->whereKey(1)->update(['deployment_mode' => DeploymentMode::DedicatedTenant->value, 'version' => 1]);
    $account = app(BtnVirtualAccountLifecycle::class)->createStudentBill($bill, 'checkout:update-paid-guard');
    $bill->update(['status' => 'paid']);

    expect(fn () => app(BtnVirtualAccountLifecycle::class)->updateAmountAndExpiry(
        $account,
        '1200.50',
        '',
        'update:paid-invoice',
    ))->toThrow(BtnSnapException::class, 'related invoice has payment history or is not payable.');

    expect($account->operations()->where('operation', 'update')->count())->toBe(0);
    Http::assertSentCount(2);
});

it('does not send Status without a recorded trusted Inquiry identifier', function (): void {
    [$tenant, $bill] = btnLifecycleBill();
    PlatformSetting::query()->whereKey(1)->update(['deployment_mode' => DeploymentMode::DedicatedTenant->value, 'version' => 1]);
    $account = app(BtnVirtualAccountLifecycle::class)->createStudentBill($bill, 'checkout:status-invalid-id');
    expect(fn () => app(BtnVirtualAccountLifecycle::class)->checkPaymentStatus($account, 'status:no-inquiry'))
        ->toThrow(BtnStatusInquiryIdentifierUnavailable::class);

    Http::assertSentCount(2);
    expect($account->operations()->where('operation', 'status')->count())->toBe(0);
});

it('reports reconciliation cases without mutating VA operations or Finance records', function (): void {
    [$tenant, $bill] = btnLifecycleBill();
    PlatformSetting::query()->whereKey(1)->update(['deployment_mode' => DeploymentMode::DedicatedTenant->value, 'version' => 1]);
    $account = app(BtnVirtualAccountLifecycle::class)->createStudentBill($bill, 'checkout:reconciliation-report');
    $account->operations()->where('operation', 'create')->update(['status' => BtnVaOperationStatus::Unknown->value]);
    $beforeOperations = $account->operations()->count();
    $beforePayments = $bill->payments()->count();

    $report = app(BtnPaymentReconciliationService::class)->scan();

    expect($report['unknown_create_operations'])->toBe(1)
        ->and($account->operations()->count())->toBe($beforeOperations)
        ->and($bill->payments()->count())->toBe($beforePayments)
        ->and($bill->refresh()->status)->toBe('issued');
});

it('refuses follow-up requests for a legacy VA snapshot without a stable merchant key', function (): void {
    [$tenant, $bill] = btnLifecycleBill();
    PlatformSetting::query()->whereKey(1)->update(['deployment_mode' => DeploymentMode::DedicatedTenant->value, 'version' => 1]);
    $lifecycle = app(BtnVirtualAccountLifecycle::class);
    $account = $lifecycle->createStudentBill($bill, 'merchant-snapshot:create');
    $account->forceFill(['merchant_owner_key' => null])->saveQuietly();
    $operationCount = $account->operations()->count();

    expect(fn () => $lifecycle->inquire($account, 'merchant-snapshot:inquiry'))
        ->toThrow(BtnSnapException::class, 'VA merchant identity snapshot does not match');

    expect($account->operations()->count())->toBe($operationCount);
    Http::assertSentCount(2);
});

it('keeps the documented Inquiry and Update access-token errors distinct from Giro validation', function (): void {
    [$tenant, $bill] = btnLifecycleBill();
    PlatformSetting::query()->whereKey(1)->update(['deployment_mode' => DeploymentMode::DedicatedTenant->value, 'version' => 1]);
    $account = app(BtnVirtualAccountLifecycle::class)->createStudentBill($bill, 'checkout:provider-errors');

    $this->responseHandler = function (Request $request): mixed {
        if (str_ends_with($request->url(), '/access-token/b2b')) {
            return btnLifecycleHttpResponse(['responseCode' => '2007300', 'responseMessage' => 'Successful', 'accessToken' => 'refreshed-token', 'tokenType' => 'Bearer', 'expiresIn' => '900']);
        }

        return btnLifecycleHttpResponse(['responseCode' => '4013001', 'responseMessage' => 'Access Token Invalid'], 401);
    };
    $inquiry = app(BtnVirtualAccountLifecycle::class)->inquire($account, 'inquiry:provider-error');

    $this->responseHandler = function (Request $request): mixed {
        if (str_ends_with($request->url(), '/access-token/b2b')) {
            return btnLifecycleHttpResponse(['responseCode' => '2007300', 'responseMessage' => 'Successful', 'accessToken' => 'refreshed-token', 'tokenType' => 'Bearer', 'expiresIn' => '900']);
        }

        return btnLifecycleHttpResponse(['responseCode' => '4012801', 'responseMessage' => 'Access Token Invalid'], 401);
    };
    $update = app(BtnVirtualAccountLifecycle::class)->updateAmountAndExpiry($account, '1200.50', '', 'update:provider-error');

    expect($inquiry->response_code)->toBe('4013001')
        ->and($inquiry->response_message)->toBe('BTN access token was rejected.')
        ->and($inquiry->status)->toBe(BtnVaOperationStatus::Rejected)
        ->and($update->response_code)->toBe('4012801')
        ->and($update->response_message)->toBe('BTN access token was rejected.')
        ->and($update->status)->toBe(BtnVaOperationStatus::Rejected)
        ->and($account->refresh()->status)->toBe(BtnVirtualAccountStatus::Active)
        ->and($bill->payments()->count())->toBe(0);
});

it('sends the configured partner id and numeric 17 digit VA, and records a field format rejection without retrying', function (): void {
    [, $bill] = btnLifecycleBill();
    PlatformSetting::query()->whereKey(1)->update(['deployment_mode' => DeploymentMode::DedicatedTenant->value, 'version' => 1]);
    $createRequests = 0;
    $this->responseHandler = function (Request $request) use (&$createRequests): mixed {
        if (str_ends_with($request->url(), '/access-token/b2b')) {
            return btnLifecycleHttpResponse(['responseCode' => '2007300', 'responseMessage' => 'Successful', 'accessToken' => 'test-token', 'tokenType' => 'Bearer', 'expiresIn' => '900']);
        }

        if (str_ends_with($request->url(), '/transfer-va/create-va')) {
            $createRequests++;
            expect($request->data()['partnerServiceId'])->toBe('93333');
            expect($request->data()['virtualAccountNo'])->toMatch('/^93333[0-9]{12}$/');
            expect(strlen($request->data()['virtualAccountNo']))->toBe(17);

            return btnLifecycleHttpResponse([
                'responseCode' => '4002701',
                'responseMessage' => 'Invalid Field Format virtualAccountNo',
            ], 400);
        }

        return btnLifecycleResponseFor($request);
    };

    $account = app(BtnVirtualAccountLifecycle::class)->createStudentBill($bill, 'checkout:partner-id-format');
    $operation = $account->operations()->firstOrFail();

    expect($operation->status)->toBe(BtnVaOperationStatus::Rejected)
        ->and($operation->response_code)->toBe('4002701')
        ->and($operation->response_message)->toBe('Invalid Field Format virtualAccountNo')
        ->and($operation->request_payload_encrypted['partnerServiceId'])->toBe('93333')
        ->and($operation->request_payload_encrypted['virtualAccountNo'])->toBe($account->virtual_account_no)
        ->and($account->partner_service_id)->toBe('   93333')
        ->and($createRequests)->toBe(1);

    expect(fn () => app(BtnVirtualAccountLifecycle::class)->createStudentBill($bill, 'checkout:partner-id-format'))
        ->toThrow(BtnSnapException::class, 'Previous BTN Create VA operation requires reconciliation or review.');

    expect($createRequests)->toBe(1);
});

it('blocks existing VA requests if the configured partner service id no longer matches its merchant snapshot', function (): void {
    [, $bill] = btnLifecycleBill();
    PlatformSetting::query()->whereKey(1)->update(['deployment_mode' => DeploymentMode::DedicatedTenant->value, 'version' => 1]);
    $lifecycle = app(BtnVirtualAccountLifecycle::class);
    $account = $lifecycle->createStudentBill($bill, 'checkout:partner-snapshot');
    $operationCount = $account->operations()->count();
    $account->forceFill(['partner_service_id' => '   12345'])->saveQuietly();

    expect(fn () => $lifecycle->inquire($account, 'inquiry:partner-snapshot'))
        ->toThrow(BtnSnapException::class, 'Configured BTN_PARTNER_SERVICE_ID does not match the VA merchant snapshot.');

    expect($account->operations()->count())->toBe($operationCount);
    Http::assertSentCount(2);
});

it('refuses international payer phones and invalid partner prefixes before any BTN request', function (): void {
    [$tenant, $internationalBill] = btnLifecycleBill(null, '+442070313000');
    PlatformSetting::query()->whereKey(1)->update(['deployment_mode' => DeploymentMode::DedicatedTenant->value, 'version' => 1]);

    expect(fn () => app(BtnVirtualAccountLifecycle::class)->createStudentBill($internationalBill, 'checkout:international'))
        ->toThrow(BtnSnapException::class, 'not eligible for the BTN VA format.');

    [, $localBill] = btnLifecycleBill(Tenant::factory()->create(), '+6281234567891');
    config(['btn.partner_service_id' => '9333']);
    expect(fn () => app(BtnVirtualAccountLifecycle::class)->createStudentBill($localBill, 'checkout:bad-prefix'))
        ->toThrow(BtnSnapException::class, 'BTN payment operations are not ready.');
    expect(collect(app(BtnPaymentReadiness::class)->evaluate(DeploymentMode::DedicatedTenant)->blockers)->join(' '))
        ->toContain('Partner service prefix');
    Http::assertNothingSent();
});

it('links only a matching pre-existing BTN attempt and never creates or settles Finance records', function (): void {
    [$tenant, $bill] = btnLifecycleBill();
    PlatformSetting::query()->whereKey(1)->update(['deployment_mode' => DeploymentMode::DedicatedTenant->value, 'version' => 1]);
    $paymentMethod = PaymentMethod::query()->where('tenant_id', $tenant->id)->firstOrFail();
    $attempt = createBtnLifecycleAttempt([
        'tenant_id' => $tenant->id,
        'finance_bill_id' => $bill->id,
        'payment_method_id' => $paymentMethod->id,
        'provider' => 'btn_snap',
        'amount' => 1200.5,
        'status' => 'pending',
    ]);

    $account = app(BtnVirtualAccountLifecycle::class)->createStudentBill($bill, 'checkout:attached-attempt', $attempt);
    $attempt->refresh();

    expect($account->finance_payment_attempt_id)->toBe($attempt->id)
        ->and($attempt->status)->toBe('pending')
        ->and($bill->payments()->count())->toBe(0)
        ->and($bill->refresh()->status)->toBe('issued');
});

it('refuses a partial Finance attempt while BTN partial-payment behavior is unconfirmed', function (): void {
    [$tenant, $bill] = btnLifecycleBill();
    PlatformSetting::query()->whereKey(1)->update(['deployment_mode' => DeploymentMode::DedicatedTenant->value, 'version' => 1]);
    $paymentMethod = PaymentMethod::query()->where('tenant_id', $tenant->id)->firstOrFail();
    $attempt = createBtnLifecycleAttempt([
        'tenant_id' => $tenant->id,
        'finance_bill_id' => $bill->id,
        'payment_method_id' => $paymentMethod->id,
        'provider' => 'btn_snap',
        'amount' => 600.25,
        'status' => 'pending',
    ]);

    expect(fn () => app(BtnVirtualAccountLifecycle::class)->createStudentBill($bill, 'checkout:partial-attempt', $attempt))
        ->toThrow(BtnSnapException::class, 'Partial BTN VA payments are not supported');

    expect($attempt->refresh()->status)->toBe('pending')
        ->and($bill->payments()->count())->toBe(0)
        ->and($bill->refresh()->status)->toBe('issued');
    Http::assertNothingSent();
});

it('keeps a Create operation unknown on provider Conflict to prevent a blind duplicate VA', function (): void {
    [$tenant, $bill] = btnLifecycleBill();
    PlatformSetting::query()->whereKey(1)->update(['deployment_mode' => DeploymentMode::DedicatedTenant->value, 'version' => 1]);
    $transactionCalls = 0;
    $this->responseHandler = function (Request $request) use (&$transactionCalls): mixed {
        if (str_ends_with($request->url(), '/access-token/b2b')) {
            return btnLifecycleHttpResponse(['responseCode' => '2007300', 'responseMessage' => 'Successful', 'accessToken' => 'test-token', 'tokenType' => 'Bearer', 'expiresIn' => '900']);
        }

        $transactionCalls++;

        return btnLifecycleHttpResponse(['responseCode' => '4092700', 'responseMessage' => 'Conflict'], 409);
    };

    $account = app(BtnVirtualAccountLifecycle::class)->createStudentBill($bill, 'checkout:conflict');
    $operation = $account->operations()->firstOrFail();

    expect($account->status)->toBe(BtnVirtualAccountStatus::Prepared)
        ->and($operation->status)->toBe(BtnVaOperationStatus::Unknown)
        ->and(fn () => app(BtnVirtualAccountLifecycle::class)->createStudentBill($bill, 'checkout:conflict'))
        ->toThrow(BtnSnapException::class, 'requires reconciliation or review');
    expect($transactionCalls)->toBe(1)
        ->and($bill->refresh()->status)->toBe('issued')
        ->and($bill->payments()->count())->toBe(0);
});

it('does not accept a successful Create response for a different merchant prefix', function (): void {
    [$tenant, $bill] = btnLifecycleBill();
    PlatformSetting::query()->whereKey(1)->update(['deployment_mode' => DeploymentMode::DedicatedTenant->value, 'version' => 1]);
    $this->responseHandler = function (Request $request): mixed {
        if (str_ends_with($request->url(), '/access-token/b2b')) {
            return btnLifecycleHttpResponse(['responseCode' => '2007300', 'responseMessage' => 'Successful', 'accessToken' => 'test-token', 'tokenType' => 'Bearer', 'expiresIn' => '900']);
        }

        $payload = json_decode($request->body(), true);
        $data = btnLifecycleResponseData(is_array($payload) ? $payload : []);
        $data['partnerServiceId'] = '    88888';

        return btnLifecycleHttpResponse([
            'responseCode' => '2002700',
            'responseMessage' => 'Request has been processed successfully',
            'virtualAccountData' => $data,
        ]);
    };

    $account = app(BtnVirtualAccountLifecycle::class)->createStudentBill($bill, 'checkout:wrong-merchant');

    expect($account->status)->toBe(BtnVirtualAccountStatus::Prepared)
        ->and($account->operations()->firstOrFail()->status)->toBe(BtnVaOperationStatus::Unknown)
        ->and($bill->refresh()->status)->toBe('issued')
        ->and($bill->payments()->count())->toBe(0);
});

it('refuses an existing offline Finance attempt without modifying it or sending BTN traffic', function (): void {
    [$tenant, $bill] = btnLifecycleBill();
    PlatformSetting::query()->whereKey(1)->update(['deployment_mode' => DeploymentMode::DedicatedTenant->value, 'version' => 1]);
    $offlineAttempt = createBtnLifecycleAttempt([
        'tenant_id' => $tenant->id,
        'finance_bill_id' => $bill->id,
        'status' => 'pending',
        'provider' => 'offline',
    ]);

    expect(fn () => app(BtnVirtualAccountLifecycle::class)->createStudentBill($bill, 'checkout:offline-attempt'))
        ->toThrow(BtnSnapException::class, 'not available for a BTN VA checkout.');

    expect($offlineAttempt->refresh()->status)->toBe('pending')
        ->and($offlineAttempt->provider)->toBe('offline')
        ->and($bill->payments()->count())->toBe(0);
    Http::assertNothingSent();
});

it('routes LTS Student VA only to its own saved Giro and blocks a missing Giro before HTTP', function (): void {
    [$tenant, $bill] = btnLifecycleBill();
    config([
    ]);
    PlatformSetting::query()->whereKey(1)->update(['deployment_mode' => DeploymentMode::SaaSMultiTenant->value, 'version' => 1]);
    $destination = TenantBtnGiroDestination::query()->create([
        'tenant_id' => $tenant->id,
        'bank_identifier' => 'BTN',
        'account_number_encrypted' => '32155588101',
        'account_number_last4' => '8101',
        'account_name_encrypted' => 'Tenant Giro',
        'version' => 1,
    ]);

    $account = app(BtnVirtualAccountLifecycle::class)->createStudentBill($bill, 'lts:with-giro');
    expect($account->current_account_no_encrypted)->toBe('32155588101')
        ->and($account->recipient_route)->toBe('tenant_giro')
        ->and($account->destination_version)->toBe(1);

    $destination->forceFill([
        'account_number_encrypted' => '32155588999',
        'account_number_last4' => '8999',
        'version' => 2,
    ])->save();
    $update = app(BtnVirtualAccountLifecycle::class)->updateAmountAndExpiry($account, '1200.50', '', 'lts:update-old-route');
    expect($update->current_account_no_encrypted)->toBe('32155588101')
        ->and($update->request_payload_encrypted['additionalInfo']['currentAccountNo'])->toBe('32155588101')
        ->and($account->refresh()->current_account_no_encrypted)->toBe('32155588101');

    $secondTenant = Tenant::factory()->create();
    [$otherTenant, $otherBill] = btnLifecycleBill($secondTenant, '+6281234567891');
    expect(fn () => app(BtnVirtualAccountLifecycle::class)->createStudentBill($otherBill, 'lts:no-giro'))
        ->toThrow(BtnSnapException::class);

    Http::assertSent(fn (Request $request): bool => str_ends_with($request->url(), '/create-va')
        && ($request->data()['additionalInfo']['currentAccountNo'] ?? null) === '32155588101');
});

it('allows multiple dedicated Tenants to share merchant routing without mixing tenant invoice ownership', function (): void {
    $merchantTenant = Tenant::factory()->create();
    PlatformSetting::query()->whereKey(1)->update(['deployment_mode' => DeploymentMode::DedicatedTenant->value, 'version' => 1]);
    [$firstTenant, $firstBill] = btnLifecycleBill($merchantTenant);
    $secondTenant = Tenant::factory()->create();
    [, $secondBill] = btnLifecycleBill($secondTenant, '+6281234567891');

    $first = app(BtnVirtualAccountLifecycle::class)->createStudentBill($firstBill, 'dedicated:first');
    $second = app(BtnVirtualAccountLifecycle::class)->createStudentBill($secondBill, 'dedicated:second');

    expect($first->tenant_id)->toBe($firstTenant->id)
        ->and($second->tenant_id)->toBe($secondTenant->id)
        ->and($first->merchant_owner_tenant_id)->toBeNull()
        ->and($second->merchant_owner_tenant_id)->toBeNull()
        ->and($first->merchant_owner_type)->toBe('dedicated_merchant')
        ->and($second->merchant_owner_key)->toBe('BINNA_BANUA')
        ->and($first->operations()->firstOrFail()->merchant_owner_key)->toBe('BINNA_BANUA')
        ->and($first->current_account_no_encrypted)->toBe('')
        ->and($second->current_account_no_encrypted)->toBe('');
});

it('keeps sanitized provider diagnostics and request payloads out of logs', function (): void {
    [$tenant, $bill] = btnLifecycleBill();
    PlatformSetting::query()->whereKey(1)->update(['deployment_mode' => DeploymentMode::DedicatedTenant->value, 'version' => 1]);
    Log::spy();

    app(BtnVirtualAccountLifecycle::class)->createStudentBill($bill, 'logging:test');

    Log::shouldHaveReceived('info')->with('BTN SNAP transaction response received.', Mockery::on(fn (array $context): bool => ($context['path'] ?? null) === '/snap/v1/transfer-va/create-va'
        && ($context['http_status'] ?? null) === 200
        && ($context['response_code'] ?? null) === '2002700'
        && is_string($context['external_id'] ?? null)));
});

/** @return array{Tenant, FinanceBill} */
function btnLifecycleBill(?Tenant $tenant = null, string $phone = '+6281234567890'): array
{
    $tenant ??= Tenant::factory()->create();
    $identity = CanonicalIdentity::query()->create(['identity_kind' => CanonicalIdentityKind::Person]);
    IdentityPhone::query()->create([
        'canonical_identity_id' => $identity->id,
        'phone_e164' => $phone,
        'original_input' => $phone,
        'region' => null,
        'claim_status' => 'active',
        'is_primary' => true,
    ]);
    $student = Student::factory()->create(['tenant_id' => $tenant->id, 'phone' => $phone, 'name' => 'Test Payer']);
    $student->forceFill(['canonical_identity_id' => $identity->id])->saveQuietly();
    $billType = BillType::factory()->create(['tenant_id' => $tenant->id]);
    $bill = FinanceBill::factory()->create([
        'tenant_id' => $tenant->id,
        'student_id' => $student->id,
        'bill_type_id' => $billType->id,
        'title' => ['id' => 'Iuran Latihan', 'en' => 'Training Fee'],
        'original_amount' => 1200.5,
        'amount_due' => 1200.5,
        'status' => 'issued',
    ]);

    return [$tenant, $bill];
}

/** @param array<string, mixed> $attributes */
function createBtnLifecycleAttempt(array $attributes): FinancePaymentAttempt
{
    $setting = PlatformSetting::query()->findOrFail(1);
    $mode = $setting->deployment_mode instanceof DeploymentMode
        ? $setting->deployment_mode
        : DeploymentMode::from((string) $setting->deployment_mode);
    $merchant = BtnCredentialMetadata::forMode($mode);

    return FinancePaymentAttempt::factory()->create([
        'deployment_mode' => $mode->value,
        'deployment_mode_version' => (int) $setting->version,
        'merchant_owner_type' => $merchant->ownerType->value,
        'merchant_owner_tenant_id' => $merchant->tenantId,
        'merchant_owner_key' => $merchant->ownerKey,
        ...$attributes,
    ]);
}

function recordTrustedBtnLifecycleInquiry(BtnVirtualAccount $account, string $inquiryRequestId): BtnVaInquiry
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

function btnLifecycleResponseFor(Request $request): mixed
{
    if (str_ends_with($request->url(), '/access-token/b2b')) {
        return btnLifecycleHttpResponse([
            'responseCode' => '2007300',
            'responseMessage' => 'Successful',
            'accessToken' => 'mock-access-token',
            'tokenType' => 'Bearer',
            'expiresIn' => '900',
        ]);
    }

    $payload = json_decode($request->body(), true);
    $payload = is_array($payload) ? $payload : [];
    $path = parse_url($request->url(), PHP_URL_PATH);
    $code = match ($path) {
        '/snap/v1/transfer-va/create-va' => '2002700',
        '/snap/v1/transfer-va/inquiry-va' => '2003000',
        '/snap/v1/transfer-va/update-va' => '2002800',
        '/snap/v1/transfer-va/delete-va' => '2003100',
        '/snap/v1/transfer-va/status' => '2002600',
        default => '5000000',
    };

    $data = btnLifecycleResponseData($payload);
    if ($code === '2003000') {
        $data['additionalInfo'] = ['paidBill' => '0', 'paymentDate' => ''];
    }
    if ($code === '2002600') {
        $data = [
            'partnerServiceId' => $payload['partnerServiceId'] ?? '',
            'customerNo' => $payload['customerNo'] ?? '',
            'virtualAccountNo' => $payload['virtualAccountNo'] ?? '',
            'inquiryRequestId' => $payload['inquiryRequestId'] ?? '',
            'paidAmount' => ['value' => '0.00', 'currency' => 'IDR'],
            'totalAmount' => ['value' => '1200.50', 'currency' => 'IDR'],
            'paymentFlagStatus' => '01',
            'paymentFlagReason' => ['english' => 'Transaction Incomplete', 'indonesia' => 'Transaksi Belum Selesai'],
        ];
        if (isset($payload['paymentRequestId'])) {
            $data['paymentRequestId'] = $payload['paymentRequestId'];
        }
    }

    return btnLifecycleHttpResponse([
        'responseCode' => $code,
        'responseMessage' => 'Request has been processed successfully',
        'virtualAccountData' => $data,
    ]);
}

/** @param array<string, mixed> $payload
 * @return array<string, mixed>
 */
function btnLifecycleResponseData(array $payload): array
{
    $data = [
        'partnerServiceId' => $payload['partnerServiceId'] ?? '',
        'customerNo' => $payload['customerNo'] ?? '',
        'virtualAccountNo' => $payload['virtualAccountNo'] ?? '',
        'trxId' => $payload['trxId'] ?? '',
        'virtualAccountName' => $payload['virtualAccountName'] ?? 'Test Payer',
        'totalAmount' => $payload['totalAmount'] ?? ['value' => '1200.50', 'currency' => 'IDR'],
        'virtualAccountTrxType' => $payload['virtualAccountTrxType'] ?? 'F',
        'expiredDate' => $payload['expiredDate'] ?? '',
        'additionalInfo' => $payload['additionalInfo'] ?? ['currentAccountNo' => ''],
    ];

    return $data;
}

/** @param array<string, mixed> $payload */
function btnLifecycleHttpResponse(array $payload, int $status = 200): mixed
{
    return Http::response($payload, $status);
}
