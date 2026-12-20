<?php

use App\Actions\Finance\SettleFinancePayment;
use App\Contracts\BtnInboundInquiryAuthenticator;
use App\Contracts\BtnInboundPaymentAuthenticator;
use App\DTOs\VerifiedBtnInboundMerchant;
use App\DTOs\VerifiedBtnPaymentNotification;
use App\Enums\BtnPaymentEventProcessingStatus;
use App\Enums\BtnVaOperationStatus;
use App\Enums\BtnVirtualAccountStatus;
use App\Enums\CanonicalIdentityKind;
use App\Exceptions\ApiException;
use App\Http\Middleware\EnsureApiAccess;
use App\Http\Middleware\EnsureRole;
use App\Http\Middleware\EnsureTenant;
use App\Models\BillType;
use App\Models\BtnPayerIdentity;
use App\Models\BtnPaymentEvent;
use App\Models\BtnVaInquiry;
use App\Models\BtnVaOperation;
use App\Models\BtnVirtualAccount;
use App\Models\CanonicalIdentity;
use App\Models\FinanceBill;
use App\Models\FinancePayment;
use App\Models\FinancePaymentAttempt;
use App\Models\Notification;
use App\Models\PaymentMethod;
use App\Models\PlatformDatabaseNotification;
use App\Models\PlatformSetting;
use App\Models\PlatformUser;
use App\Models\Role;
use App\Models\Student;
use App\Models\Tenant;
use App\Models\User;
use App\Services\BtnPaymentEventProcessor;
use App\Services\StudentBillPaymentStatus;
use Illuminate\Auth\Middleware\Authenticate;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Http\Request;
use Illuminate\Routing\Router;
use Illuminate\Session\Middleware\StartSession;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Route;

beforeEach(function (): void {
    config(['phone_registry.writes_enabled' => false]);
});

it('posts one full verified payment through the Finance ledger and exposes the new PWA status', function (): void {
    $fixture = btnPaymentEventFixture();
    expect($fixture['payer']->customer_no === $fixture['account']->customer_no)->toBeTrue();

    $event = app(BtnPaymentEventProcessor::class)->process($fixture['notification']);

    expect($event->error_code)->toBeNull()
        ->and($event->processing_status)->toBe(BtnPaymentEventProcessingStatus::Processed->value)
        ->and($event->verification_status)->toBe('verified')
        ->and($event->finance_bill_id)->toBe($fixture['bill']->id)
        ->and($event->finance_payment_id)->not->toBeNull()
        ->and(FinancePayment::query()->where('payment_attempt_id', $fixture['attempt']->id)->count())->toBe(1)
        ->and($fixture['attempt']->refresh()->status)->toBe('paid')
        ->and($fixture['bill']->refresh()->status)->toBe('paid')
        ->and($fixture['account']->refresh()->status)->toBe(BtnVirtualAccountStatus::Inactive)
        ->and(FinancePayment::query()->whereKey($event->finance_payment_id)->value('settled_at'))->toBeNull()
        ->and(app(StudentBillPaymentStatus::class)->statusFor($fixture['bill']->refresh())['payment_status'])->toBe('paid');

    $token = $fixture['user']->createToken('btn-payment-status')->plainTextToken;
    $this->withToken($token)
        ->getJson('/api/v1/pwa/student/bills/' . $fixture['bill']->id . '/payment-status')
        ->assertOk()
        ->assertJsonPath('data.invoice_status', 'paid')
        ->assertJsonPath('data.payment_status', 'paid')
        ->assertJsonPath('data.outstanding_amount', '0.00');
});

it('settles a failed attempt from a verified callback when its active VA registration is confirmed', function (): void {
    $fixture = btnPaymentEventFixture();
    $fixture['attempt']->update(['status' => 'failed']);

    $event = app(BtnPaymentEventProcessor::class)->process($fixture['notification']);

    expect($event->processing_status)->toBe(BtnPaymentEventProcessingStatus::Processed->value)
        ->and($fixture['attempt']->refresh()->status)->toBe('paid')
        ->and($fixture['bill']->refresh()->status)->toBe('paid')
        ->and(FinancePayment::query()->where('payment_attempt_id', $fixture['attempt']->id)->count())->toBe(1)
        ->and($fixture['account']->refresh()->status)->toBe(BtnVirtualAccountStatus::Inactive);
});

it('does not persist a BTN payment date that predates its payment attempt', function (): void {
    $fixture = btnPaymentEventFixture();
    $notification = btnPaymentEventNotification($fixture, [
        'trxDateTime' => '2019-04-29T03:10:26Z',
    ]);

    app(BtnPaymentEventProcessor::class)->process($notification);

    $payment = FinancePayment::query()
        ->where('payment_attempt_id', $fixture['attempt']->getKey())
        ->firstOrFail();

    expect($payment->paid_at->greaterThanOrEqualTo($fixture['attempt']->created_at))->toBeTrue();
});

it('keeps an event for reconciliation when the invoice transaction identifier does not match', function (): void {
    $fixture = btnPaymentEventFixture();
    $notification = btnPaymentEventNotification($fixture, ['trxId' => '9999999999999999999']);

    $event = app(BtnPaymentEventProcessor::class)->process($notification);

    expect($event->processing_status)->toBe(BtnPaymentEventProcessingStatus::ReconciliationRequired->value)
        ->and($event->error_code)->toBe('trx_id_mismatch')
        ->and($fixture['bill']->refresh()->status)->toBe('issued')
        ->and(FinancePayment::query()->count())->toBe(0);
});

it('rejects a different merchant, VA, and customer identity without posting Finance', function (): void {
    foreach (['merchant', 'va', 'customer'] as $mismatch) {
        $fixture = btnPaymentEventFixture();
        $customerNo = (string) $fixture['account']->customer_no;
        $lastDigit = (int) substr($customerNo, -1);
        $overrides = match ($mismatch) {
            'merchant' => ['merchantOwnerKey' => 'OTHER_MERCHANT'],
            'va' => ['virtualAccountNo' => substr((string) $fixture['account']->virtual_account_no, 0, -1) . (($lastDigit + 1) % 10)],
            default => ['customerNo' => substr($customerNo, 0, -1) . (($lastDigit + 1) % 10)],
        };
        $event = app(BtnPaymentEventProcessor::class)->process(btnPaymentEventNotification($fixture, $overrides));

        expect($event->processing_status)->toBe(BtnPaymentEventProcessingStatus::ReconciliationRequired->value)
            ->and($fixture['bill']->refresh()->status)->toBe('issued')
            ->and(FinancePayment::query()->count())->toBe(0);
    }
});

it('rejects wrong currency, partial payment, and overpayment using exact cents', function (): void {
    foreach ([
        ['paidCurrency' => 'USD'],
        ['paidAmount' => '999.99'],
        ['paidAmount' => '1000.01'],
        ['paidAmount' => '1,000.00'],
    ] as $overrides) {
        $fixture = btnPaymentEventFixture();
        $event = app(BtnPaymentEventProcessor::class)->process(btnPaymentEventNotification($fixture, $overrides));

        expect($event->processing_status)->toBe(BtnPaymentEventProcessingStatus::ReconciliationRequired->value)
            ->and($event->error_code)->toBe('amount_or_currency_mismatch')
            ->and($fixture['bill']->refresh()->status)->toBe('issued')
            ->and(FinancePayment::query()->count())->toBe(0);
    }
});

it('does not post a BTN event when the bill already has a partial manual Finance payment', function (): void {
    $fixture = btnPaymentEventFixture();
    $manualMethod = PaymentMethod::factory()->create(['tenant_id' => $fixture['tenant']->id]);
    $manualAttempt = FinancePaymentAttempt::factory()->create([
        'tenant_id' => $fixture['tenant']->id,
        'finance_bill_id' => $fixture['bill']->id,
        'payment_method_id' => $manualMethod->id,
        'provider' => 'offline',
        'amount' => '250.00',
        'status' => 'paid',
    ]);
    FinancePayment::query()->create([
        'tenant_id' => $fixture['tenant']->id,
        'finance_bill_id' => $fixture['bill']->id,
        'payment_attempt_id' => $manualAttempt->id,
        'amount_paid' => '250.00',
        'fee_amount' => '0.00',
        'paid_at' => now(),
        'settled_at' => now(),
    ]);
    $fixture['bill']->forceFill(['status' => 'partially_paid'])->save();

    $event = app(BtnPaymentEventProcessor::class)->process($fixture['notification']);

    expect($event->processing_status)->toBe(BtnPaymentEventProcessingStatus::ReconciliationRequired->value)
        ->and($event->error_code)->toBe('invoice_has_conflicting_payment_state')
        ->and($fixture['bill']->refresh()->status)->toBe('partially_paid')
        ->and(FinancePayment::query()->where('finance_bill_id', $fixture['bill']->id)->count())->toBe(1)
        ->and(FinancePayment::query()->where('payment_attempt_id', $fixture['attempt']->id)->exists())->toBeFalse();
});

it('prevents the existing manual Finance approval action from settling a BTN attempt', function (): void {
    $fixture = btnPaymentEventFixture();
    $adminRole = Role::factory()->create(['tenant_id' => $fixture['tenant']->id, 'code' => 'admin']);
    $fixture['user']->roles()->attach($adminRole->id);

    expect(fn () => app(SettleFinancePayment::class)($fixture['user'], (string) $fixture['attempt']->getKey()))
        ->toThrow(ApiException::class, 'Status tagihan BTN akan berubah menjadi lunas otomatis setelah pembayaran dikonfirmasi oleh bank.');

    expect($fixture['attempt']->refresh()->status)->toBe('pending')
        ->and($fixture['bill']->refresh()->status)->toBe('issued')
        ->and(FinancePayment::query()->where('finance_bill_id', $fixture['bill']->id)->count())->toBe(0);
});

it('does not post BTN settlement for mismatched total amount or a cancelled bill', function (): void {
    $feeMismatchFixture = btnPaymentEventFixture();
    $feeMismatch = app(BtnPaymentEventProcessor::class)->process(btnPaymentEventNotification(
        $feeMismatchFixture,
        ['totalAmount' => '1005.00'],
    ));

    expect($feeMismatch->error_code)->toBe('amount_or_currency_mismatch')
        ->and($feeMismatchFixture['bill']->refresh()->status)->toBe('issued')
        ->and(FinancePayment::query()->count())->toBe(0);

    $cancelledFixture = btnPaymentEventFixture();
    $cancelledFixture['bill']->forceFill(['status' => 'cancelled'])->save();
    $cancelled = app(BtnPaymentEventProcessor::class)->process($cancelledFixture['notification']);

    expect($cancelled->error_code)->toBe('invoice_has_conflicting_payment_state')
        ->and($cancelledFixture['bill']->refresh()->status)->toBe('cancelled')
        ->and(FinancePayment::query()->count())->toBe(0);
});

it('does not settle a bill when the VA or Create operation is unknown or sending', function (): void {
    $fixture = btnPaymentEventFixture();
    $fixture['account']->forceFill(['status' => BtnVirtualAccountStatus::Prepared])->save();
    $fixture['operation']->forceFill(['status' => BtnVaOperationStatus::Sending])->save();

    $event = app(BtnPaymentEventProcessor::class)->process($fixture['notification']);

    expect($event->processing_status)->toBe(BtnPaymentEventProcessingStatus::ReconciliationRequired->value)
        ->and($event->error_code)->toBe('virtual_account_not_confirmed_active')
        ->and($fixture['bill']->refresh()->status)->toBe('issued')
        ->and(FinancePayment::query()->count())->toBe(0);
});

it('does not confuse invoices that share a Student and visible VA across billing periods', function (): void {
    $fixture = btnPaymentEventFixture();
    $nextBill = FinanceBill::factory()->create([
        'tenant_id' => $fixture['tenant']->id,
        'student_id' => $fixture['student']->id,
        'bill_type_id' => $fixture['bill']->bill_type_id,
        'amount_due' => '1100.00',
        'original_amount' => '1100.00',
        'status' => 'issued',
    ]);

    $event = app(BtnPaymentEventProcessor::class)->process($fixture['notification']);

    expect($event->finance_bill_id)->toBe($fixture['bill']->id)
        ->and($fixture['bill']->refresh()->status)->toBe('paid')
        ->and($nextBill->refresh()->status)->toBe('issued')
        ->and(FinancePayment::query()->where('finance_bill_id', $nextBill->id)->count())->toBe(0);

    $otherPeriodNotice = btnPaymentEventNotification($fixture, [
        'trxId' => '9999999999999999999',
    ]);
    $otherPeriodEvent = app(BtnPaymentEventProcessor::class)->process($otherPeriodNotice);
    expect($otherPeriodEvent->error_code)->toBe('trx_id_mismatch')
        ->and($nextBill->refresh()->status)->toBe('issued')
        ->and(FinancePayment::query()->where('finance_bill_id', $nextBill->id)->count())->toBe(0);
});

it('does not choose another Student invoice if the matched VA snapshot points at the wrong invoice', function (): void {
    $fixture = btnPaymentEventFixture();
    $otherStudent = Student::factory()->create(['tenant_id' => $fixture['tenant']->id, 'phone' => null]);
    $otherBill = FinanceBill::factory()->create([
        'tenant_id' => $fixture['tenant']->id,
        'student_id' => $otherStudent->id,
        'bill_type_id' => $fixture['bill']->bill_type_id,
        'status' => 'issued',
    ]);
    $fixture['account']->forceFill(['finance_bill_id' => $otherBill->id])->save();

    $event = app(BtnPaymentEventProcessor::class)->process($fixture['notification']);

    expect($event->processing_status)->toBe(BtnPaymentEventProcessingStatus::ReconciliationRequired->value)
        ->and($fixture['bill']->refresh()->status)->toBe('issued')
        ->and($otherBill->refresh()->status)->toBe('issued')
        ->and(FinancePayment::query()->count())->toBe(0);
});

it('does not settle across Tenant boundaries when the VA snapshot is inconsistent', function (): void {
    $fixture = btnPaymentEventFixture();
    $otherTenant = Tenant::factory()->create();
    $fixture['account']->forceFill(['tenant_id' => $otherTenant->id])->save();

    $event = app(BtnPaymentEventProcessor::class)->process($fixture['notification']);

    expect($event->processing_status)->toBe(BtnPaymentEventProcessingStatus::ReconciliationRequired->value)
        ->and($fixture['bill']->refresh()->status)->toBe('issued')
        ->and(FinancePayment::query()->count())->toBe(0);
});

it('does not settle when the succeeded Create operation recipient snapshot differs from its VA', function (): void {
    $fixture = btnPaymentEventFixture();
    $fixture['operation']->forceFill(['recipient_route' => 'tenant_giro'])->save();

    $event = app(BtnPaymentEventProcessor::class)->process($fixture['notification']);

    expect($event->processing_status)->toBe(BtnPaymentEventProcessingStatus::ReconciliationRequired->value)
        ->and($event->error_code)->toBe('create_operation_unconfirmed_or_snapshot_mismatch')
        ->and($fixture['bill']->refresh()->status)->toBe('issued')
        ->and(FinancePayment::query()->count())->toBe(0);
});

it('is idempotent for duplicate notifications and flags conflicting duplicate content', function (): void {
    $fixture = btnPaymentEventFixture();
    $processor = app(BtnPaymentEventProcessor::class);
    $first = $processor->process($fixture['notification']);
    $duplicate = $processor->process($fixture['notification']);

    expect($duplicate->getKey())->toBe($first->getKey())
        ->and($duplicate->safe_callback_metadata['duplicate_notification_count'])->toBe(1)
        ->and(FinancePayment::query()->where('payment_attempt_id', $fixture['attempt']->id)->count())->toBe(1);

    $conflict = $processor->process(btnPaymentEventNotification($fixture, [
        'paymentRequestId' => $fixture['notification']->paymentRequestId,
        'paidAmount' => '999.00',
    ]));
    expect($conflict->getKey())->toBe($first->getKey())
        ->and($conflict->processing_status)->toBe(BtnPaymentEventProcessingStatus::ConflictingDuplicate->value)
        ->and($conflict->error_code)->toBe('payment_request_id_payload_conflict')
        ->and(FinancePayment::query()->where('payment_attempt_id', $fixture['attempt']->id)->count())->toBe(1)
        ->and($fixture['bill']->refresh()->status)->toBe('paid');
});

it('preserves the trusted event and rolls back all Finance writes if posting fails', function (): void {
    $fixture = btnPaymentEventFixture();
    Event::listen('eloquent.creating: ' . FinancePayment::class, function (): void {
        throw new RuntimeException('Synthetic Finance insert failure.');
    });

    expect(fn () => app(BtnPaymentEventProcessor::class)->process($fixture['notification']))
        ->toThrow(RuntimeException::class, 'Synthetic Finance insert failure.');

    Event::forget('eloquent.creating: ' . FinancePayment::class);
    $event = BtnPaymentEvent::query()->firstOrFail();
    expect($event->processing_status)->toBe(BtnPaymentEventProcessingStatus::Received->value)
        ->and($fixture['bill']->refresh()->status)->toBe('issued')
        ->and($fixture['attempt']->refresh()->status)->toBe('pending')
        ->and(FinancePayment::query()->count())->toBe(0);
});

it('registers a public BTN callback route and resolves the configured HMAC authenticator', function (): void {
    $request = Request::create('/api/v1/snap/v1/transfer-va/payment', 'POST', [], [], [], [], '{"paymentRequestId":"123456789012"}');

    expect(collect(Route::getRoutes()->getRoutes())->contains(fn ($route): bool => $route->uri() === 'snap/v1/transfer-va/payment'))->toBeTrue();
    expect(fn () => app(BtnInboundPaymentAuthenticator::class)->authenticate($request))
        ->toThrow(RuntimeException::class, 'BTN inbound payment authentication failed');
});

it('rejects callback requests without a valid BTN signature before touching Finance', function (): void {
    $payload = ['partnerServiceId' => '   96788', 'customerNo' => '081234567890', 'virtualAccountNo' => '96788081234567890', 'inquiryRequestId' => 'inquiry-001'];

    $this->postJson('/snap/v1/transfer-va/inquiry', $payload)
        ->assertUnauthorized()
        ->assertJsonPath('responseCode', '4012401');
    $this->postJson('/snap/v1/transfer-va/payment', $payload)
        ->assertUnauthorized()
        ->assertJsonPath('responseCode', '4012501');

    expect(BtnVaInquiry::query()->count())->toBe(0)
        ->and(BtnPaymentEvent::query()->count())->toBe(0);
});

it('logs callback authentication rejection without exposing callback credentials or payload', function (): void {
    Log::spy();
    $payload = ['paymentRequestId' => '123456789012'];

    $this->withHeaders([
        'X-PARTNER-ID' => 'partner-secret-id',
        'X-TIMESTAMP' => '2026-10-20T17:49:00+07:00',
        'X-SIGNATURE' => 'signature-secret-value',
    ])->postJson('/snap/v1/transfer-va/payment', $payload)->assertUnauthorized();

    Log::shouldHaveReceived('warning')
        ->with('BTN inbound payment callback rejected.', Mockery::on(fn (array $context): bool => ($context['stage'] ?? null) === 'authentication'
            && ($context['response_code'] ?? null) === '4012501'
            && ! array_key_exists('partner_id', $context)
            && ! array_key_exists('signature', $context)
            && ! array_key_exists('payload', $context)));
});

it('registers inbound callbacks on stateless api middleware and preserves student and filament middleware', function (): void {
    $router = app(Router::class);

    foreach (['btn.inbound.inquiry', 'btn.inbound.payment'] as $name) {
        $route = Route::getRoutes()->getByName($name);
        expect($route)->not->toBeNull()
            ->and($route->methods())->toContain('POST');

        $middleware = $router->gatherRouteMiddleware($route);
        expect($middleware)->not->toContain(PreventRequestForgery::class)
            ->and($middleware)->not->toContain(StartSession::class)
            ->and(collect($middleware)->contains(fn (string $name): bool => str_starts_with($name, Authenticate::class)))->toBeFalse()
            ->and(collect($middleware)->contains(fn (string $name): bool => str_starts_with($name, EnsureRole::class)))->toBeFalse()
            ->and($middleware)->not->toContain('auth:sanctum');
    }

    $studentStatusRoute = Route::getRoutes()->getByName('api.student.bills.payment-status');
    $studentMiddleware = $router->gatherRouteMiddleware($studentStatusRoute);
    expect(collect($studentMiddleware)->contains(fn (string $name): bool => str_starts_with($name, Authenticate::class)))->toBeTrue()
        ->and($studentMiddleware)->toContain(EnsureTenant::class)
        ->and($studentMiddleware)->toContain(EnsureApiAccess::class);

    $filamentLoginRoute = Route::getRoutes()->getByName('filament.ssb.auth.login');
    $filamentMiddleware = $router->gatherRouteMiddleware($filamentLoginRoute);
    expect($filamentMiddleware)->toContain(PreventRequestForgery::class)
        ->and($filamentMiddleware)->toContain(StartSession::class);
});

it('rejects methods other than post on both inbound callback paths', function (): void {
    $this->getJson('/snap/v1/transfer-va/inquiry')->assertMethodNotAllowed();
    $this->getJson('/snap/v1/transfer-va/payment')->assertMethodNotAllowed();
});

it('rejects authenticated callbacks with missing mandatory fields before reading or posting Finance', function (): void {
    $fixture = btnPaymentEventFixture();
    $merchant = VerifiedBtnInboundMerchant::fromTestFixture([
        'merchantOwnerType' => 'dedicated_merchant',
        'merchantOwnerKey' => 'BINNA_BANUA',
        'partnerServiceId' => $fixture['account']->partner_service_id,
    ]);
    app()->instance(BtnInboundInquiryAuthenticator::class, new class($merchant) implements BtnInboundInquiryAuthenticator
    {
        public function __construct(private readonly VerifiedBtnInboundMerchant $merchant) {}

        public function authenticate(Request $request): VerifiedBtnInboundMerchant
        {
            return $this->merchant;
        }
    });
    app()->instance(BtnInboundPaymentAuthenticator::class, new class($fixture['notification']) implements BtnInboundPaymentAuthenticator
    {
        public function __construct(private readonly VerifiedBtnPaymentNotification $notification) {}

        public function authenticate(Request $request): VerifiedBtnPaymentNotification
        {
            return $this->notification;
        }
    });

    $this->postJson('/snap/v1/transfer-va/inquiry', [
        'partnerServiceId' => $fixture['account']->partner_service_id,
        'customerNo' => $fixture['account']->customer_no,
        'virtualAccountNo' => $fixture['account']->wire_virtual_account_no,
    ])->assertBadRequest()->assertJsonPath('responseCode', '4002401');

    $this->postJson('/snap/v1/transfer-va/payment', [
        'partnerServiceId' => $fixture['notification']->partnerServiceId,
        'customerNo' => $fixture['notification']->customerNo,
        'virtualAccountNo' => $fixture['notification']->virtualAccountNo,
    ])->assertBadRequest()->assertJsonPath('responseCode', '4002501');

    expect(FinancePayment::query()->count())->toBe(0)
        ->and($fixture['bill']->refresh()->status)->toBe('issued')
        ->and($fixture['attempt']->refresh()->status)->toBe('pending');
});

it('answers a verified inquiry from one payable VA snapshot without finance side effects', function (): void {
    $fixture = btnPaymentEventFixture();
    $merchant = VerifiedBtnInboundMerchant::fromTestFixture([
        'merchantOwnerType' => 'dedicated_merchant',
        'merchantOwnerKey' => 'BINNA_BANUA',
        'partnerServiceId' => $fixture['account']->partner_service_id,
    ]);
    app()->instance(BtnInboundInquiryAuthenticator::class, new class($merchant) implements BtnInboundInquiryAuthenticator
    {
        public function __construct(private readonly VerifiedBtnInboundMerchant $merchant) {}

        public function authenticate(Request $request): VerifiedBtnInboundMerchant
        {
            return $this->merchant;
        }
    });

    $this->postJson('/snap/v1/transfer-va/inquiry', [
        'partnerServiceId' => $fixture['account']->partner_service_id,
        'customerNo' => $fixture['account']->customer_no,
        'virtualAccountNo' => $fixture['account']->wire_virtual_account_no,
        'inquiryRequestId' => 'inquiry-001',
        'channelCode' => 6011,
        'additionalInfo' => new stdClass,
    ])->assertOk()
        ->assertJsonPath('responseCode', '2002400')
        ->assertJsonPath('virtualAccountData.inquiryStatus', '00')
        ->assertJsonPath('virtualAccountData.totalAmount.value', '1000.00')
        ->assertJsonPath('virtualAccountData.billDetails.0.billNo', $fixture['bill']->invoice_number);

    $this->postJson('/snap/v1/transfer-va/inquiry', [
        'partnerServiceId' => $fixture['account']->partner_service_id,
        'customerNo' => $fixture['account']->customer_no,
        'virtualAccountNo' => $fixture['account']->wire_virtual_account_no,
        'inquiryRequestId' => 'inquiry-001',
        'channelCode' => 6011,
        'additionalInfo' => new stdClass,
    ])->assertOk();

    expect(BtnVaInquiry::query()->count())->toBe(1)
        ->and(BtnVaInquiry::query()->firstOrFail()->inquiry_request_id)->toBe('inquiry-001')
        ->and(FinancePayment::query()->count())->toBe(0)
        ->and($fixture['bill']->refresh()->status)->toBe('issued')
        ->and($fixture['attempt']->refresh()->status)->toBe('pending');
});

it('returns payment success only after the existing processor confirms it and keeps duplicate callbacks idempotent', function (): void {
    $fixture = btnPaymentEventFixture();
    $merchant = VerifiedBtnInboundMerchant::fromTestFixture([
        'merchantOwnerType' => $fixture['account']->merchant_owner_type,
        'merchantOwnerKey' => $fixture['account']->merchant_owner_key,
        'partnerServiceId' => $fixture['account']->partner_service_id,
    ]);
    app()->instance(BtnInboundInquiryAuthenticator::class, new class($merchant) implements BtnInboundInquiryAuthenticator
    {
        public function __construct(private readonly VerifiedBtnInboundMerchant $merchant) {}

        public function authenticate(Request $request): VerifiedBtnInboundMerchant
        {
            return $this->merchant;
        }
    });
    $this->postJson('/snap/v1/transfer-va/inquiry', [
        'partnerServiceId' => $fixture['account']->partner_service_id,
        'customerNo' => $fixture['account']->customer_no,
        'virtualAccountNo' => $fixture['account']->wire_virtual_account_no,
        'inquiryRequestId' => $fixture['notification']->paymentRequestId,
    ])->assertOk();

    config(['btn.api_key' => 'partner-test-id', 'btn.api_secret' => 'client-secret-test']);
    PlatformSetting::query()->whereKey(1)->update(['deployment_mode' => 'dedicated_tenant']);
    $payload = [
        'partnerServiceId' => $fixture['notification']->partnerServiceId,
        'customerNo' => $fixture['notification']->customerNo,
        'virtualAccountNo' => $fixture['notification']->virtualAccountNo,
        'trxId' => $fixture['notification']->trxId,
        'paymentRequestId' => $fixture['notification']->paymentRequestId,
        'paidAmount' => ['value' => '1000.00', 'currency' => 'IDR'],
        'totalAmount' => ['value' => '1000.00', 'currency' => 'IDR'],
        'trxDateTime' => $fixture['notification']->trxDateTime,
        'referenceNo' => $fixture['notification']->referenceNo,
        'journalNum' => $fixture['notification']->journalNum,
        'sourceBankCode' => $fixture['notification']->sourceBankCode,
    ];

    $callbackHeaders = signedBtnPaymentCallbackHeaders($payload);
    $this->withHeaders($callbackHeaders)->postJson('/snap/v1/transfer-va/payment', $payload)
        ->assertOk()
        ->assertJsonPath('responseCode', '2002500')
        ->assertJsonPath('virtualAccountData.paymentFlagStatus', '00');
    $this->withHeaders($callbackHeaders)->postJson('/snap/v1/transfer-va/payment', $payload)
        ->assertOk()
        ->assertJsonPath('responseCode', '2002500');

    $event = BtnPaymentEvent::query()->firstOrFail();
    $inquiry = BtnVaInquiry::query()->firstOrFail();

    expect($event->inquiry()->firstOrFail()->getKey())->toBe($inquiry->getKey())
        ->and($inquiry->payment_request_id)->toBe($fixture['notification']->paymentRequestId)
        ->and(FinancePayment::query()->where('payment_attempt_id', $fixture['attempt']->id)->count())->toBe(1)
        ->and($fixture['bill']->refresh()->status)->toBe('paid')
        ->and(FinancePayment::query()->where('payment_attempt_id', $fixture['attempt']->id)->value('settled_at'))->toBeNull();
});

it('limits synthetic verified notification construction to the test environment', function (): void {
    app()->detectEnvironment(fn (): string => 'production');

    try {
        expect(fn () => VerifiedBtnPaymentNotification::fromTestFixture([]))
            ->toThrow(LogicException::class, 'available only in the test environment');
        expect(fn () => VerifiedBtnInboundMerchant::fromTestFixture([]))
            ->toThrow(LogicException::class, 'available only in the test environment');
    } finally {
        app()->detectEnvironment(fn (): string => 'testing');
    }
});

it('tells the student and the SSB finance staff when the bank settles a virtual account payment', function (): void {
    $fixture = btnPaymentEventFixture();
    $admin = subscriptionAdmin((string) $fixture['tenant']->id);
    $outsider = subscriptionAdmin((string) Tenant::factory()->create()->id);

    app(BtnPaymentEventProcessor::class)->process($fixture['notification']);

    $studentNotification = Notification::query()->where('user_id', $fixture['user']->id)->where('type', 'finance_payment_settled')->firstOrFail();
    $adminNotification = Notification::query()->where('user_id', $admin->id)->where('type', 'finance_payment_received')->firstOrFail();

    expect($studentNotification->source_id)->toBe($fixture['bill']->id)
        ->and($adminNotification->source_id)->toBe($fixture['bill']->id)
        ->and($adminNotification->data['subject_name'])->toBe('Test BTN Student')
        ->and($adminNotification->message_id)->toContain('Test BTN Student')
        ->and(Notification::query()->where('user_id', $outsider->id)->count())->toBe(0);
});

it('stays silent when the bank callback is held for reconciliation', function (): void {
    $fixture = btnPaymentEventFixture();
    $admin = subscriptionAdmin((string) $fixture['tenant']->id);

    app(BtnPaymentEventProcessor::class)->process(btnPaymentEventNotification($fixture, ['paidAmount' => '999.99']));

    expect(Notification::query()->whereIn('user_id', [$admin->id, $fixture['user']->id])->count())->toBe(0);
});

it('tells every active Platform operator when a bank payment is held for reconciliation', function (): void {
    $fixture = btnPaymentEventFixture();
    $operator = PlatformUser::factory()->create();
    $inactive = PlatformUser::factory()->create(['is_active' => false]);

    $event = app(BtnPaymentEventProcessor::class)->process(btnPaymentEventNotification($fixture, ['paidAmount' => '999.99']));

    $notification = $operator->notifications()->sole();

    expect($event->processing_status)->toBe(BtnPaymentEventProcessingStatus::ReconciliationRequired->value)
        ->and($notification->data['title'])->toBe('Pembayaran bank perlu direkonsiliasi')
        ->and($notification->data['body'])->toContain('Rp1.000')->toContain('VA ')
        ->and($notification->data['viewData']['category'])->toBe('payment')
        ->and($notification->data['actions'][0]['url'])->toBe('/platform/wallet-reconciliation')
        ->and($inactive->notifications()->count())->toBe(0);
});

it('does not repeat the Platform notice when the bank resends a held callback', function (): void {
    $fixture = btnPaymentEventFixture();
    $operator = PlatformUser::factory()->create();
    $notification = btnPaymentEventNotification($fixture, ['paidAmount' => '999.99']);

    app(BtnPaymentEventProcessor::class)->process($notification);
    app(BtnPaymentEventProcessor::class)->process($notification);

    expect($operator->notifications()->count())->toBe(1);
});

it('tells Platform once when a conflicting duplicate callback arrives after a settlement', function (): void {
    $fixture = btnPaymentEventFixture();
    $operator = PlatformUser::factory()->create();
    $processor = app(BtnPaymentEventProcessor::class);

    $processor->process($fixture['notification']);
    expect($operator->notifications()->count())->toBe(0);

    $conflicting = btnPaymentEventNotification($fixture, [
        'paymentRequestId' => $fixture['notification']->paymentRequestId,
        'paidAmount' => '999.00',
    ]);
    $processor->process($conflicting);
    $processor->process($conflicting);

    expect($operator->notifications()->count())->toBe(1);
});

it('keeps the bank callback result when the Platform notice cannot be created', function (): void {
    $fixture = btnPaymentEventFixture();
    PlatformUser::factory()->create();
    Event::listen('eloquent.creating: ' . PlatformDatabaseNotification::class, function (): void {
        throw new RuntimeException('notification store down');
    });

    $event = app(BtnPaymentEventProcessor::class)->process(btnPaymentEventNotification($fixture, ['paidAmount' => '999.99']));

    expect($event->refresh()->processing_status)->toBe(BtnPaymentEventProcessingStatus::ReconciliationRequired->value);
});

/** @return array{tenant: Tenant, student: Student, bill: FinanceBill, attempt: FinancePaymentAttempt, payer: BtnPayerIdentity, account: BtnVirtualAccount, operation: BtnVaOperation, notification: VerifiedBtnPaymentNotification} */
function btnPaymentEventFixture(): array
{
    $tenant = Tenant::factory()->create();
    $identity = CanonicalIdentity::query()->create(['identity_kind' => CanonicalIdentityKind::Person]);
    $user = User::factory()->create(['tenant_id' => $tenant->id]);
    $studentRole = Role::factory()->create(['tenant_id' => $tenant->id, 'code' => 'siswa']);
    $studentRole->users()->attach($user->id);
    $student = Student::factory()->create([
        'tenant_id' => $tenant->id,
        'user_id' => $user->id,
        'phone' => null,
        'name' => 'Test BTN Student',
        'registration_status' => 'accepted',
        'player_status' => 'active',
    ]);
    $student->forceFill(['canonical_identity_id' => $identity->id])->saveQuietly();
    $billType = BillType::factory()->create(['tenant_id' => $tenant->id]);
    $bill = FinanceBill::factory()->create([
        'tenant_id' => $tenant->id,
        'student_id' => $student->id,
        'bill_type_id' => $billType->id,
        'amount_due' => '1000.00',
        'original_amount' => '1000.00',
        'status' => 'issued',
    ]);
    $paymentMethod = PaymentMethod::factory()->create(['tenant_id' => $tenant->id]);
    $attempt = FinancePaymentAttempt::factory()->create([
        'tenant_id' => $tenant->id,
        'finance_bill_id' => $bill->id,
        'payment_method_id' => $paymentMethod->id,
        'provider' => 'btn_snap',
        'amount' => '1000.00',
        'status' => 'pending',
    ]);
    $payer = BtnPayerIdentity::query()->create([
        'canonical_identity_id' => $identity->id,
        'payer_type' => 'student',
        'payer_id' => $student->id,
        'customer_no' => '08' . str_pad((string) random_int(0, 9999999999), 10, '0', STR_PAD_LEFT),
    ]);
    $account = BtnVirtualAccount::query()->create([
        'tenant_id' => $tenant->id,
        'btn_payer_identity_id' => $payer->id,
        'generation' => 1,
        'phone_e164' => '+62' . substr($payer->customer_no, 1),
        'virtual_account_no' => '96788' . $payer->customer_no,
        'wire_virtual_account_no' => ' ' . '96788' . $payer->customer_no,
        'partner_service_id' => '   96788',
        'customer_no' => $payer->customer_no,
        'trx_id' => str_pad((string) random_int(0, 999999999999999999), 18, '0', STR_PAD_LEFT) . '1',
        'virtual_account_name' => 'Test BTN Student',
        'total_amount' => '1000.00',
        'currency' => 'IDR',
        'virtual_account_trx_type' => 'F',
        'expired_date' => '',
        'finance_bill_id' => $bill->id,
        'finance_payment_attempt_id' => $attempt->id,
        'deployment_mode' => 'dedicated_tenant',
        'deployment_mode_version' => 1,
        'merchant_owner_type' => 'dedicated_merchant',
        'merchant_owner_tenant_id' => null,
        'merchant_owner_key' => 'BINNA_BANUA',
        'recipient_route' => 'bank_default',
        'current_account_no_encrypted' => '',
        'destination_version' => null,
        'status' => BtnVirtualAccountStatus::Active,
        'provider_created_at' => now(),
        'provider_response_encrypted' => ['responseCode' => '2002700'],
    ]);
    $operation = BtnVaOperation::query()->create([
        'tenant_id' => $tenant->id,
        'btn_payer_identity_id' => $payer->id,
        'btn_va_lifecycle_account_id' => $account->id,
        'finance_bill_id' => $bill->id,
        'finance_payment_attempt_id' => $attempt->id,
        'operation' => 'create',
        'idempotency_key' => 'test:create:' . $bill->id,
        'external_id' => strtoupper(bin2hex(random_bytes(8))),
        'trx_id' => $account->trx_id,
        'status' => BtnVaOperationStatus::Succeeded,
        'response_code' => '2002700',
        'response_message' => 'Successful',
        'deployment_mode' => 'dedicated_tenant',
        'deployment_mode_version' => 1,
        'merchant_owner_type' => 'dedicated_merchant',
        'merchant_owner_tenant_id' => null,
        'merchant_owner_key' => 'BINNA_BANUA',
        'recipient_route' => 'bank_default',
        'current_account_no_encrypted' => '',
        'request_payload_encrypted' => ['trxId' => $account->trx_id],
        'response_payload_encrypted' => ['responseCode' => '2002700'],
        'sent_at' => now(),
        'completed_at' => now(),
    ]);
    $fixture = compact('tenant', 'user', 'student', 'bill', 'attempt', 'payer', 'account', 'operation');
    $fixture['notification'] = btnPaymentEventNotification($fixture);

    return $fixture;
}

/** @param array<string, mixed> $fixture
 * @param  array<string, mixed>  $overrides
 */
function btnPaymentEventNotification(array $fixture, array $overrides = []): VerifiedBtnPaymentNotification
{
    return VerifiedBtnPaymentNotification::fromTestFixture([
        'merchantOwnerType' => $overrides['merchantOwnerType'] ?? 'dedicated_merchant',
        'merchantOwnerKey' => $overrides['merchantOwnerKey'] ?? 'BINNA_BANUA',
        'partnerServiceId' => $overrides['partnerServiceId'] ?? $fixture['account']->partner_service_id,
        'customerNo' => $overrides['customerNo'] ?? $fixture['account']->customer_no,
        'virtualAccountNo' => $overrides['virtualAccountNo'] ?? $fixture['account']->wire_virtual_account_no,
        'paymentRequestId' => $overrides['paymentRequestId'] ?? ('0' . str_pad((string) random_int(0, 99999999999), 11, '0', STR_PAD_LEFT)),
        'trxId' => $overrides['trxId'] ?? $fixture['account']->trx_id,
        'paidAmount' => $overrides['paidAmount'] ?? '1000.00',
        'paidCurrency' => $overrides['paidCurrency'] ?? 'IDR',
        'totalAmount' => $overrides['totalAmount'] ?? '1000.00',
        'totalCurrency' => $overrides['totalCurrency'] ?? 'IDR',
        'trxDateTime' => $overrides['trxDateTime'] ?? '2026-10-18T10:00:00Z',
        'referenceNo' => $overrides['referenceNo'] ?? 'REF-TEST-001',
        'journalNum' => $overrides['journalNum'] ?? 'JRN001',
        'channelCode' => '6017',
        'sourceBankCode' => '200',
        'flagAdvise' => 'N',
    ]);
}

/** @param array<string, mixed> $payload
 * @return array<string, string>
 */
function signedBtnPaymentCallbackHeaders(array $payload): array
{
    $timestamp = now()->setTimezone('Asia/Bangkok')->format('Y-m-d\TH:i:sP');
    $body = json_encode($payload, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_PRESERVE_ZERO_FRACTION | JSON_THROW_ON_ERROR);
    $stringToSign = 'POST:/snap/v1/transfer-va/payment:' . hash('sha256', $body) . ':' . $timestamp;

    return [
        'X-PARTNER-ID' => 'partner-test-id',
        'X-TIMESTAMP' => $timestamp,
        'X-SIGNATURE' => base64_encode(hash_hmac('sha512', $stringToSign, 'client-secret-test', true)),
    ];
}
