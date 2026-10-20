<?php

use App\DTOs\VerifiedBtnPaymentNotification;
use App\Enums\BtnVaOperationStatus;
use App\Enums\BtnVirtualAccountStatus;
use App\Enums\CanonicalIdentityKind;
use App\Models\BillType;
use App\Models\BtnPayerIdentity;
use App\Models\BtnPaymentEvent;
use App\Models\BtnVaOperation;
use App\Models\BtnVirtualAccount;
use App\Models\CanonicalIdentity;
use App\Models\FinanceBill;
use App\Models\FinancePayment;
use App\Models\FinancePaymentAttempt;
use App\Models\PaymentMethod;
use App\Models\Student;
use App\Models\Tenant;
use App\Services\BtnPaymentEventProcessor;
use App\Services\BtnPaymentReconciliationService;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Symfony\Component\Process\Process;

beforeEach(function (): void {
    $connection = DB::connection();
    if (app()->environment() !== 'testing'
        || $connection->getDriverName() !== 'pgsql'
        || $connection->getDatabaseName() !== 'sims_phone_registry_test'
        || $connection->getConfig('host') !== '127.0.0.1'
        || (string) $connection->getConfig('port') !== '55432') {
        test()->markTestSkipped('Requires only the isolated PostgreSQL test database at 127.0.0.1:55432/sims_phone_registry_test in testing environment.');
    }

    expect(Artisan::call('migrate:fresh', ['--force' => true]))->toBe(0);
});

it('posts only one Finance payment for concurrent duplicate verified BTN events', function (): void {
    $fixture = createBtnPaymentConcurrencyFixture();
    DB::beginTransaction();
    FinanceBill::query()->whereKey($fixture['bill']->id)->lockForUpdate()->firstOrFail();

    $workers = [
        startBtnPaymentEventWorker($fixture['notification']),
        startBtnPaymentEventWorker($fixture['notification']),
    ];
    usleep(600000);
    DB::commit();

    $results = collect($workers)->map(function (Process $worker): array {
        $worker->wait();
        if (! $worker->isSuccessful()) {
            throw new RuntimeException('PostgreSQL BTN payment worker failed: ' . $worker->getErrorOutput());
        }
        $result = json_decode($worker->getOutput(), true, flags: JSON_THROW_ON_ERROR);
        if (! is_array($result)) {
            throw new RuntimeException('PostgreSQL BTN payment worker returned invalid JSON.');
        }

        return $result;
    });

    expect($results)->toHaveCount(2)
        ->and($results->pluck('event_id')->unique())->toHaveCount(1)
        ->and($results->pluck('status')->unique()->all())->toBe(['processed'])
        ->and(DB::table('btn_payment_events')->where('event_key', $fixture['notification']->eventKey())->count())->toBe(1)
        ->and(FinancePayment::query()->where('payment_attempt_id', $fixture['attempt']->id)->count())->toBe(1)
        ->and(FinanceBill::query()->whereKey($fixture['bill']->id)->value('status'))->toBe('paid')
        ->and(FinancePaymentAttempt::query()->whereKey($fixture['attempt']->id)->value('status'))->toBe('paid');
});

it('does not confuse a concurrent mismatched payment amount with the invoice amount', function (): void {
    $fixture = createBtnPaymentConcurrencyFixture();
    $mismatchedNotification = VerifiedBtnPaymentNotification::fromTestFixture([
        'merchantOwnerType' => $fixture['notification']->merchantOwnerType,
        'merchantOwnerKey' => $fixture['notification']->merchantOwnerKey,
        'partnerServiceId' => $fixture['notification']->partnerServiceId,
        'customerNo' => $fixture['notification']->customerNo,
        'virtualAccountNo' => $fixture['notification']->virtualAccountNo,
        'paymentRequestId' => '001234567891',
        'trxId' => $fixture['notification']->trxId,
        'paidAmount' => '1000.00',
        'paidCurrency' => 'IDR',
        'totalAmount' => '1000.00',
        'totalCurrency' => 'IDR',
        'trxDateTime' => '2026-10-18T10:00:01Z',
    ]);
    DB::beginTransaction();
    FinanceBill::query()->whereKey($fixture['bill']->id)->lockForUpdate()->firstOrFail();

    $workers = [
        startBtnPaymentEventWorker($fixture['notification']),
        startBtnPaymentEventWorker($mismatchedNotification),
    ];
    usleep(600000);
    DB::commit();

    $results = collect($workers)->map(function (Process $worker): array {
        $worker->wait();
        if (! $worker->isSuccessful()) {
            throw new RuntimeException('PostgreSQL BTN amount-mismatch worker failed: ' . $worker->getErrorOutput());
        }
        $result = json_decode($worker->getOutput(), true, flags: JSON_THROW_ON_ERROR);
        if (! is_array($result)) {
            throw new RuntimeException('PostgreSQL BTN amount-mismatch worker returned invalid JSON.');
        }

        return $result;
    });

    expect($results->pluck('status')->sort()->values()->all())->toBe(['processed', 'reconciliation_required'])
        ->and(BtnPaymentEvent::query()->count())->toBe(2)
        ->and(FinancePayment::query()->where('payment_attempt_id', $fixture['attempt']->id)->count())->toBe(1)
        ->and(FinanceBill::query()->whereKey($fixture['bill']->id)->value('status'))->toBe('paid');
});

it('rolls back Finance state when PostgreSQL rejects posting and allows a safe event retry', function (): void {
    $fixture = createBtnPaymentConcurrencyFixture();
    DB::unprepared("CREATE FUNCTION btn_test_reject_finance_payment() RETURNS trigger LANGUAGE plpgsql AS \$body\$ BEGIN RAISE EXCEPTION 'test-only finance posting failure'; END; \$body\$");
    DB::unprepared('CREATE TRIGGER btn_test_reject_finance_payment_trigger BEFORE INSERT ON finance_payments FOR EACH ROW EXECUTE FUNCTION btn_test_reject_finance_payment()');

    try {
        $postingException = null;

        try {
            app(BtnPaymentEventProcessor::class)->process($fixture['notification']);
        } catch (Throwable $exception) {
            $postingException = $exception;
        }
        expect($postingException)->toBeInstanceOf(Throwable::class);
    } finally {
        DB::unprepared('DROP TRIGGER IF EXISTS btn_test_reject_finance_payment_trigger ON finance_payments');
        DB::unprepared('DROP FUNCTION IF EXISTS btn_test_reject_finance_payment()');
    }

    $event = BtnPaymentEvent::query()->where('event_key', $fixture['notification']->eventKey())->firstOrFail();
    expect($event->processing_status)->toBe('received')
        ->and(FinancePayment::query()->where('payment_attempt_id', $fixture['attempt']->id)->count())->toBe(0)
        ->and(FinancePaymentAttempt::query()->whereKey($fixture['attempt']->id)->value('status'))->toBe('pending')
        ->and(FinanceBill::query()->whereKey($fixture['bill']->id)->value('status'))->toBe('issued');

    $retriedEvent = app(BtnPaymentEventProcessor::class)->process($fixture['notification']);
    expect($retriedEvent->processing_status)->toBe('processed')
        ->and(FinancePayment::query()->where('payment_attempt_id', $fixture['attempt']->id)->count())->toBe(1)
        ->and(FinanceBill::query()->whereKey($fixture['bill']->id)->value('status'))->toBe('paid');
});

it('keeps the reconciliation report read-only while payment processing is waiting on an invoice lock', function (): void {
    $fixture = createBtnPaymentConcurrencyFixture();
    DB::beginTransaction();
    FinanceBill::query()->whereKey($fixture['bill']->id)->lockForUpdate()->firstOrFail();
    $worker = startBtnPaymentEventWorker($fixture['notification']);
    usleep(600000);

    $report = app(BtnPaymentReconciliationService::class)->scan();
    $event = BtnPaymentEvent::query()->where('event_key', $fixture['notification']->eventKey())->firstOrFail();
    expect($report['unprocessed_payment_events'])->toBe(1)
        ->and($event->processing_status)->toBe('received')
        ->and(FinancePayment::query()->where('payment_attempt_id', $fixture['attempt']->id)->count())->toBe(0);

    DB::commit();
    $worker->wait();
    if (! $worker->isSuccessful()) {
        throw new RuntimeException('PostgreSQL BTN processing worker failed during reconciliation scan: ' . $worker->getErrorOutput());
    }

    expect(BtnPaymentEvent::query()->whereKey($event->getKey())->value('processing_status'))->toBe('processed')
        ->and(FinancePayment::query()->where('payment_attempt_id', $fixture['attempt']->id)->count())->toBe(1);
});

it('allows only one concurrent BTN checkout attempt for an invoice', function (): void {
    $tenant = Tenant::factory()->create();
    $student = Student::factory()->create(['tenant_id' => $tenant->id, 'phone' => null]);
    $billType = BillType::factory()->create(['tenant_id' => $tenant->id]);
    $bill = FinanceBill::factory()->create([
        'tenant_id' => $tenant->id,
        'student_id' => $student->id,
        'bill_type_id' => $billType->id,
        'amount_due' => '1500.00',
        'original_amount' => '1500.00',
        'status' => 'issued',
    ]);
    PaymentMethod::query()->updateOrCreate(
        ['tenant_id' => $tenant->id, 'code' => 'va'],
        ['is_active' => true],
    );
    DB::statement('CREATE SEQUENCE btn_checkout_attempt_gate START 1');

    DB::beginTransaction();
    FinanceBill::query()->whereKey($bill->id)->lockForUpdate()->firstOrFail();
    $workers = [
        startBtnCheckoutAttemptWorker((string) $bill->getKey(), 'student-pay:concurrent-a'),
        startBtnCheckoutAttemptWorker((string) $bill->getKey(), 'student-pay:concurrent-b'),
    ];
    usleep(600000);
    DB::commit();

    $results = collect($workers)->map(function (Process $worker): array {
        $worker->wait();
        if (! $worker->isSuccessful()) {
            throw new RuntimeException('PostgreSQL BTN checkout attempt worker failed: ' . $worker->getErrorOutput());
        }

        $result = json_decode($worker->getOutput(), true, flags: JSON_THROW_ON_ERROR);
        if (! is_array($result)) {
            throw new RuntimeException('PostgreSQL BTN checkout attempt worker returned invalid JSON.');
        }

        return $result;
    });

    expect($results->pluck('result')->sort()->values()->all())->toBe(['blocked', 'created'])
        ->and(FinancePaymentAttempt::query()->where('finance_bill_id', $bill->id)->where('status', 'pending')->count())->toBe(1)
        ->and(FinancePaymentAttempt::query()->where('finance_bill_id', $bill->id)->value('amount'))->toBe('1500.00')
        ->and(FinancePaymentAttempt::query()->where('finance_bill_id', $bill->id)->value('provider'))->toBe('btn_snap');

    DB::statement('DROP SEQUENCE IF EXISTS btn_checkout_attempt_gate');
});

/** @return array{tenant: Tenant, student: Student, bill: FinanceBill, attempt: FinancePaymentAttempt, notification: VerifiedBtnPaymentNotification} */
function createBtnPaymentConcurrencyFixture(): array
{
    $tenant = Tenant::factory()->create();
    $identity = CanonicalIdentity::query()->create(['identity_kind' => CanonicalIdentityKind::Person]);
    $student = Student::factory()->create(['tenant_id' => $tenant->id, 'phone' => null]);
    $student->forceFill(['canonical_identity_id' => $identity->id])->saveQuietly();
    $billType = BillType::factory()->create(['tenant_id' => $tenant->id]);
    $bill = FinanceBill::factory()->create([
        'tenant_id' => $tenant->id,
        'student_id' => $student->id,
        'bill_type_id' => $billType->id,
        'amount_due' => '1500.00',
        'original_amount' => '1500.00',
        'status' => 'issued',
    ]);
    $paymentMethod = PaymentMethod::factory()->create(['tenant_id' => $tenant->id]);
    $attempt = FinancePaymentAttempt::factory()->create([
        'tenant_id' => $tenant->id,
        'finance_bill_id' => $bill->id,
        'payment_method_id' => $paymentMethod->id,
        'provider' => 'btn_snap',
        'amount' => '1500.00',
        'status' => 'pending',
    ]);
    $customerNo = '081234567890';
    $payer = BtnPayerIdentity::query()->create([
        'canonical_identity_id' => $identity->id,
        'payer_type' => 'student',
        'payer_id' => $student->id,
        'customer_no' => $customerNo,
    ]);
    $trxId = '1234567890123456789';
    $account = BtnVirtualAccount::query()->create([
        'tenant_id' => $tenant->id,
        'btn_payer_identity_id' => $payer->id,
        'generation' => 1,
        'phone_e164' => '+6281234567890',
        'virtual_account_no' => '96788' . $customerNo,
        'wire_virtual_account_no' => '  96788' . $customerNo,
        'partner_service_id' => '   96788',
        'customer_no' => $customerNo,
        'trx_id' => $trxId,
        'virtual_account_name' => 'Concurrency Fixture',
        'total_amount' => '1500.00',
        'currency' => 'IDR',
        'virtual_account_trx_type' => 'F',
        'expired_date' => '',
        'finance_bill_id' => $bill->id,
        'finance_payment_attempt_id' => $attempt->id,
        'deployment_mode' => 'dedicated_tenant',
        'deployment_mode_version' => 1,
        'merchant_owner_type' => 'dedicated_merchant',
        'merchant_owner_key' => 'BINNA_BANUA',
        'recipient_route' => 'bank_default',
        'current_account_no_encrypted' => '',
        'status' => BtnVirtualAccountStatus::Active,
    ]);
    BtnVaOperation::query()->create([
        'tenant_id' => $tenant->id,
        'btn_payer_identity_id' => $payer->id,
        'btn_va_lifecycle_account_id' => $account->id,
        'finance_bill_id' => $bill->id,
        'finance_payment_attempt_id' => $attempt->id,
        'operation' => 'create',
        'idempotency_key' => 'pg:create:' . $bill->id,
        'external_id' => strtoupper(bin2hex(random_bytes(8))),
        'trx_id' => $trxId,
        'status' => BtnVaOperationStatus::Succeeded,
        'deployment_mode' => 'dedicated_tenant',
        'deployment_mode_version' => 1,
        'merchant_owner_type' => 'dedicated_merchant',
        'merchant_owner_key' => 'BINNA_BANUA',
        'recipient_route' => 'bank_default',
        'current_account_no_encrypted' => '',
        'request_payload_encrypted' => ['trxId' => $trxId],
        'response_payload_encrypted' => ['responseCode' => '2002700'],
        'sent_at' => now(),
        'completed_at' => now(),
    ]);

    return [
        'tenant' => $tenant,
        'student' => $student,
        'bill' => $bill,
        'attempt' => $attempt,
        'notification' => VerifiedBtnPaymentNotification::fromTestFixture([
            'merchantOwnerType' => 'dedicated_merchant',
            'merchantOwnerKey' => 'BINNA_BANUA',
            'partnerServiceId' => '   96788',
            'customerNo' => $customerNo,
            'virtualAccountNo' => '  96788' . $customerNo,
            'paymentRequestId' => '001234567890',
            'trxId' => $trxId,
            'paidAmount' => '1500.00',
            'paidCurrency' => 'IDR',
            'totalAmount' => '1500.00',
            'totalCurrency' => 'IDR',
            'trxDateTime' => '2026-10-18T10:00:00Z',
        ]),
    ];
}

function startBtnPaymentEventWorker(VerifiedBtnPaymentNotification $notification): Process
{
    $workerCode = <<<'PHP'
require getcwd() . '/vendor/autoload.php';
$app = require getcwd() . '/bootstrap/app.php';
$app->make(\Illuminate\Contracts\Console\Kernel::class)->bootstrap();
$notification = \App\DTOs\VerifiedBtnPaymentNotification::fromTestFixture([
    'merchantOwnerType' => $argv[1],
    'merchantOwnerKey' => $argv[2],
    'partnerServiceId' => $argv[3],
    'customerNo' => $argv[4],
    'virtualAccountNo' => $argv[5],
    'paymentRequestId' => $argv[6],
    'trxId' => $argv[7],
    'paidAmount' => $argv[8],
    'paidCurrency' => $argv[9],
    'totalAmount' => $argv[10],
    'totalCurrency' => $argv[11],
    'trxDateTime' => $argv[12],
]);
$event = app(\App\Services\BtnPaymentEventProcessor::class)->process($notification);
echo json_encode(['event_id' => $event->id, 'status' => $event->processing_status]);
PHP;
    $process = new Process([
        PHP_BINARY,
        '-r',
        $workerCode,
        $notification->merchantOwnerType,
        $notification->merchantOwnerKey,
        $notification->partnerServiceId,
        $notification->customerNo,
        $notification->virtualAccountNo,
        $notification->paymentRequestId,
        (string) $notification->trxId,
        (string) $notification->paidAmount,
        (string) $notification->paidCurrency,
        (string) $notification->totalAmount,
        (string) $notification->totalCurrency,
        (string) $notification->trxDateTime,
    ], base_path());
    $process->setTimeout(30);
    $process->start();

    return $process;
}

function startBtnCheckoutAttemptWorker(string $billId, string $idempotencyKey): Process
{
    $workerCode = <<<'PHP'
require getcwd() . '/vendor/autoload.php';
$app = require getcwd() . '/bootstrap/app.php';
$app->make(\Illuminate\Contracts\Console\Kernel::class)->bootstrap();
$sequence = 'btn_checkout_attempt_gate';
\Illuminate\Support\Facades\DB::select("SELECT nextval('{$sequence}')");
while ((int) \Illuminate\Support\Facades\DB::scalar("SELECT last_value FROM {$sequence}") < 2) {
    usleep(10000);
}
try {
    $bill = \App\Models\FinanceBill::query()->findOrFail($argv[1]);
    $attempt = app(\App\Services\PrepareBtnStudentBillPaymentAttempt::class)->prepare($bill, $argv[2]);
    echo json_encode(['result' => 'created', 'attempt_id' => $attempt->getKey()]);
} catch (\App\Exceptions\BtnSnapException $exception) {
    echo json_encode(['result' => 'blocked', 'message' => $exception->getMessage()]);
} catch (\Throwable $exception) {
    fwrite(STDERR, get_class($exception) . ': ' . $exception->getMessage());
    exit(2);
}
PHP;

    $process = new Process([PHP_BINARY, '-r', $workerCode, $billId, $idempotencyKey], base_path());
    $process->setTimeout(30);
    $process->start();

    return $process;
}
