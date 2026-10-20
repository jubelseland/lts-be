<?php

use App\DTOs\BtnSnapTransactionResponse;
use App\Enums\CanonicalIdentityKind;
use App\Enums\DeploymentMode;
use App\Models\BillType;
use App\Models\BtnCredentialOwnershipConfirmation;
use App\Models\BtnVirtualAccount;
use App\Models\CanonicalIdentity;
use App\Models\FinanceBill;
use App\Models\IdentityPhone;
use App\Models\PlatformSetting;
use App\Models\Role;
use App\Models\Student;
use App\Models\Tenant;
use App\Models\User;
use App\Services\BtnCredentialFingerprint;
use App\Services\BtnSnapTransactionClient;
use App\Services\BtnVirtualAccountLifecycle;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Symfony\Component\Process\Process;

beforeEach(function (): void {
    $connection = DB::connection();
    if ($connection->getDriverName() !== 'pgsql'
        || $connection->getDatabaseName() !== 'sims_phone_registry_test'
        || $connection->getConfig('host') !== '127.0.0.1'
        || (string) $connection->getConfig('port') !== '55432') {
        test()->markTestSkipped('Requires only the isolated PostgreSQL test database at 127.0.0.1:55432/sims_phone_registry_test.');
    }

    expect(Artisan::call('migrate:fresh', ['--force' => true]))->toBe(0);
    PlatformSetting::query()->whereKey(1)->update(['btn_provider_enabled' => true]);

    [$this->mockPrivateKeyPath, $this->mockPublicKeyPath] = makeBtnPgConcurrencyKeyPair();
    config([
        'btn.base_url' => 'https://devapi.btn.co.id',
        'btn.institution_code' => '9333',
        'btn.oauth_id' => 'mock-oauth-id',
        'btn.api_key' => 'mock-api-key',
        'btn.api_secret' => 'mock-api-secret',
        'btn.public_key_path' => $this->mockPublicKeyPath,
        'btn.private_key_path' => $this->mockPrivateKeyPath,
        'btn.origin' => 'https://ssb.test',
        'btn.channel_id' => '00001',
        'btn.partner_service_id' => '93333',
    ]);
    BtnCredentialOwnershipConfirmation::query()->create([
        'deployment_mode' => DeploymentMode::DedicatedTenant->value,
        'credential_fingerprint' => app(BtnCredentialFingerprint::class)->current(),
        'confirmed_by_platform_user_id' => null,
        'confirmed_at' => now(),
    ]);
});

afterEach(function (): void {
    foreach ([$this->mockPrivateKeyPath ?? null, $this->mockPublicKeyPath ?? null] as $keyPath) {
        if (is_string($keyPath) && is_file($keyPath)) {
            unlink($keyPath);
        }
    }
});

it('serializes concurrent Create VA requests for the same Student invoice', function (): void {
    config(['phone_registry.writes_enabled' => false]);
    $tenant = Tenant::factory()->create();
    $identity = CanonicalIdentity::query()->create(['identity_kind' => CanonicalIdentityKind::Person]);
    IdentityPhone::query()->create([
        'canonical_identity_id' => $identity->id,
        'phone_e164' => '+6281234567890',
        'original_input' => '+6281234567890',
        'region' => null,
        'claim_status' => 'active',
        'is_primary' => true,
    ]);
    $student = Student::factory()->create(['tenant_id' => $tenant->id, 'phone' => '+6281234567890', 'name' => 'Postgres Test Student']);
    $student->forceFill(['canonical_identity_id' => $identity->id])->saveQuietly();
    $billType = BillType::factory()->create(['tenant_id' => $tenant->id]);
    $bill = FinanceBill::factory()->create([
        'tenant_id' => $tenant->id,
        'student_id' => $student->id,
        'bill_type_id' => $billType->id,
        'title' => ['id' => 'Iuran Latihan', 'en' => 'Training Fee'],
        'amount_due' => 1500,
        'original_amount' => 1500,
        'status' => 'issued',
    ]);
    PlatformSetting::query()->whereKey(1)->update([
        'deployment_mode' => DeploymentMode::DedicatedTenant->value,
        'version' => 1,
    ]);
    config(['btn.partner_service_id' => '93333']);
    $gateSequence = 'btn_va_lifecycle_gate_' . bin2hex(random_bytes(4));
    DB::statement("CREATE SEQUENCE {$gateSequence} START 1");

    $workers = [
        startBtnLifecycleWorker((string) $bill->id, (string) $tenant->id, 'checkout:pg-concurrent-a', $gateSequence, $this->mockPrivateKeyPath, $this->mockPublicKeyPath),
        startBtnLifecycleWorker((string) $bill->id, (string) $tenant->id, 'checkout:pg-concurrent-b', $gateSequence, $this->mockPrivateKeyPath, $this->mockPublicKeyPath),
    ];
    $results = collect($workers)->map(function (Process $worker): array {
        $worker->wait();
        if (! $worker->isSuccessful()) {
            throw new RuntimeException('PostgreSQL BTN lifecycle worker failed: ' . $worker->getErrorOutput());
        }
        $result = json_decode($worker->getOutput(), true, flags: JSON_THROW_ON_ERROR);
        if (! is_array($result)) {
            throw new RuntimeException('PostgreSQL BTN lifecycle worker returned invalid JSON.');
        }

        return $result;
    });

    DB::statement("DROP SEQUENCE IF EXISTS {$gateSequence}");

    expect($results)->toHaveCount(2)
        ->and($results->pluck('result')->filter(fn (string $result): bool => $result === 'returned')->count())->toBe(1)
        ->and($results->pluck('result')->filter(fn (string $result): bool => $result === 'blocked')->count())->toBe(1)
        ->and(DB::table('btn_va_lifecycle_accounts')->where('tenant_id', $tenant->id)->count())->toBe(1)
        ->and(DB::table('btn_va_lifecycle_operations')->where('tenant_id', $tenant->id)->count())->toBe(1)
        ->and(DB::table('btn_va_lifecycle_operations')->where('tenant_id', $tenant->id)->value('status'))->toBe('succeeded')
        ->and(DB::table('finance_payments')->where('tenant_id', $tenant->id)->count())->toBe(0);
});

it('persists only one Create operation when concurrent calls share an idempotency key', function (): void {
    config(['phone_registry.writes_enabled' => false]);
    [$tenant, , $bill] = createBtnPgBill('+6281234567890');
    $results = runBtnPgWorkerPair($bill, $bill, 'checkout:pg-same-key', 'checkout:pg-same-key');

    expect($results->pluck('result')->filter(fn (string $result): bool => $result === 'returned'))->toHaveCount(1)
        ->and($results->pluck('result')->filter(fn (string $result): bool => $result === 'blocked'))->toHaveCount(1)
        ->and(DB::table('btn_va_lifecycle_accounts')->where('tenant_id', $tenant->id)->count())->toBe(1)
        ->and(DB::table('btn_va_lifecycle_operations')->where('tenant_id', $tenant->id)->count())->toBe(1)
        ->and(DB::table('finance_payments')->where('tenant_id', $tenant->id)->count())->toBe(0)
        ->and(FinanceBill::query()->whereKey($bill->id)->value('status'))->toBe('issued');
});

it('allows only the owning Student user to race for a bill through the authenticated API', function (): void {
    config(['phone_registry.writes_enabled' => false]);
    [$ownerTenant, $ownerUser, $student] = createBtnPgStudentActor('+6281234567890');
    [$otherTenant, $otherUser] = createBtnPgStudentActor('+6281234567891');
    $billType = BillType::factory()->create(['tenant_id' => $ownerTenant->id]);
    $bill = FinanceBill::factory()->create([
        'tenant_id' => $ownerTenant->id,
        'student_id' => $student->id,
        'bill_type_id' => $billType->id,
        'amount_due' => 1500,
        'original_amount' => 1500,
        'status' => 'issued',
    ]);
    PlatformSetting::query()->whereKey(1)->update([
        'deployment_mode' => DeploymentMode::DedicatedTenant->value,
        'version' => 1,
    ]);
    $gateSequence = 'btn_student_api_gate_' . bin2hex(random_bytes(4));
    DB::statement("CREATE SEQUENCE {$gateSequence} START 1");

    $workers = [
        startBtnStudentApiWorker((string) $bill->id, 'owner', $ownerUser->createToken('pg-owner')->plainTextToken, 'student-api:owner', $gateSequence, $this->mockPrivateKeyPath, $this->mockPublicKeyPath),
        startBtnStudentApiWorker((string) $bill->id, 'other', $otherUser->createToken('pg-other')->plainTextToken, 'student-api:other', $gateSequence, $this->mockPrivateKeyPath, $this->mockPublicKeyPath),
    ];
    $results = collect($workers)->map(function (Process $worker): array {
        $worker->wait();
        if (! $worker->isSuccessful()) {
            throw new RuntimeException('PostgreSQL Student API worker failed: ' . $worker->getErrorOutput());
        }
        $result = json_decode($worker->getOutput(), true, flags: JSON_THROW_ON_ERROR);
        if (! is_array($result)) {
            throw new RuntimeException('PostgreSQL Student API worker returned invalid JSON.');
        }

        return $result;
    });
    DB::statement("DROP SEQUENCE IF EXISTS {$gateSequence}");

    expect($results->where('user', 'owner')->first()['status'])->toBe(200)
        ->and($results->where('user', 'other')->first()['status'])->toBe(404)
        ->and(DB::table('btn_va_lifecycle_accounts')->where('tenant_id', $ownerTenant->id)->count())->toBe(1)
        ->and(DB::table('btn_va_lifecycle_operations')->where('tenant_id', $ownerTenant->id)->count())->toBe(1)
        ->and(DB::table('btn_va_lifecycle_accounts')->where('tenant_id', $otherTenant->id)->count())->toBe(0)
        ->and(DB::table('finance_payments')->count())->toBe(0)
        ->and(FinanceBill::query()->whereKey($bill->id)->value('status'))->toBe('issued');
});

it('prevents two billing cycles for the same Student from creating ambiguous active VAs concurrently', function (): void {
    config(['phone_registry.writes_enabled' => false]);
    [$tenant, $student, $firstBill] = createBtnPgBill('+6281234567890');
    $secondBill = createBtnPgAdditionalBill($student, $firstBill);
    $results = runBtnPgWorkerPair($firstBill, $secondBill, 'checkout:pg-cycle-a', 'checkout:pg-cycle-b');

    expect($results->pluck('result')->filter(fn (string $result): bool => $result === 'returned'))->toHaveCount(1)
        ->and($results->pluck('result')->filter(fn (string $result): bool => $result === 'blocked'))->toHaveCount(1)
        ->and(DB::table('btn_va_lifecycle_accounts')->where('tenant_id', $tenant->id)->count())->toBe(1)
        ->and(DB::table('btn_va_lifecycle_operations')->where('tenant_id', $tenant->id)->count())->toBe(1)
        ->and(DB::table('finance_payments')->where('tenant_id', $tenant->id)->count())->toBe(0)
        ->and(FinanceBill::query()->whereIn('id', [$firstBill->id, $secondBill->id])->where('status', 'issued')->count())->toBe(2);
});

it('blocks concurrent checkout while a previous Create operation is sending', function (): void {
    config(['phone_registry.writes_enabled' => false]);
    [$tenant, , $bill] = createBtnPgBill('+6281234567890');
    $account = seedBtnPgAccount($bill, 'success');
    $operation = $account->operations()->where('operation', 'create')->firstOrFail();
    $account->forceFill(['status' => 'prepared'])->save();
    $operation->forceFill(['status' => 'sending'])->save();

    $results = runBtnPgWorkerPair($bill, $bill, 'checkout:pg-sending-a', 'checkout:pg-sending-b');

    expect($results->pluck('result')->filter(fn (string $result): bool => $result === 'blocked'))->toHaveCount(2)
        ->and(DB::table('btn_va_lifecycle_accounts')->where('tenant_id', $tenant->id)->count())->toBe(1)
        ->and(DB::table('btn_va_lifecycle_operations')->where('tenant_id', $tenant->id)->count())->toBe(1)
        ->and(DB::table('btn_va_lifecycle_operations')->where('tenant_id', $tenant->id)->value('status'))->toBe('sending');
});

it('blocks retries while a previous Create outcome is unknown and preserves its operation', function (): void {
    config(['phone_registry.writes_enabled' => false]);
    [$tenant, , $bill] = createBtnPgBill('+6281234567890');
    $account = seedBtnPgAccount($bill, 'unknown');
    $operation = $account->operations()->where('operation', 'create')->firstOrFail();

    $results = runBtnPgWorkerPair($bill, $bill, 'checkout:pg-unknown-a', 'checkout:pg-unknown-b');

    expect($results->pluck('result')->filter(fn (string $result): bool => $result === 'blocked'))->toHaveCount(2)
        ->and(DB::table('btn_va_lifecycle_accounts')->where('tenant_id', $tenant->id)->count())->toBe(1)
        ->and(DB::table('btn_va_lifecycle_operations')->where('tenant_id', $tenant->id)->count())->toBe(1)
        ->and($operation->refresh()->status->value)->toBe('unknown')
        ->and(FinanceBill::query()->whereKey($bill->id)->value('status'))->toBe('issued')
        ->and(DB::table('finance_payments')->where('tenant_id', $tenant->id)->count())->toBe(0);
});

it('does not duplicate Create when the first concurrent request times out', function (): void {
    config(['phone_registry.writes_enabled' => false]);
    [$tenant, , $bill] = createBtnPgBill('+6281234567890');
    $results = runBtnPgWorkerPair(
        $bill,
        $bill,
        'checkout:pg-timeout-first',
        'checkout:pg-timeout-second',
        'unknown',
        'success',
        150,
    );

    expect($results->filter(fn (array $result): bool => $result['result'] === 'returned' && $result['status'] === 'prepared'))->toHaveCount(1)
        ->and($results->pluck('result')->filter(fn (string $result): bool => $result === 'blocked'))->toHaveCount(1)
        ->and(DB::table('btn_va_lifecycle_accounts')->where('tenant_id', $tenant->id)->count())->toBe(1)
        ->and(DB::table('btn_va_lifecycle_operations')->where('tenant_id', $tenant->id)->count())->toBe(1)
        ->and(DB::table('btn_va_lifecycle_operations')->where('tenant_id', $tenant->id)->value('status'))->toBe('unknown')
        ->and(DB::table('finance_payments')->where('tenant_id', $tenant->id)->count())->toBe(0)
        ->and(FinanceBill::query()->whereKey($bill->id)->value('status'))->toBe('issued');
});

it('reuses a confirmed VA for concurrent repeats without a second operation', function (): void {
    config(['phone_registry.writes_enabled' => false]);
    [$tenant, , $bill] = createBtnPgBill('+6281234567890');
    $account = seedBtnPgAccount($bill, 'success');
    $operationId = $account->operations()->where('operation', 'create')->value('id');

    $results = runBtnPgWorkerPair($bill, $bill, 'checkout:pg-active-a', 'checkout:pg-active-b');

    expect($results->pluck('result')->filter(fn (string $result): bool => $result === 'returned'))->toHaveCount(2)
        ->and(DB::table('btn_va_lifecycle_accounts')->where('tenant_id', $tenant->id)->count())->toBe(1)
        ->and(DB::table('btn_va_lifecycle_operations')->where('tenant_id', $tenant->id)->count())->toBe(1)
        ->and(DB::table('btn_va_lifecycle_operations')->where('tenant_id', $tenant->id)->value('id'))->toBe($operationId)
        ->and(DB::table('finance_payments')->where('tenant_id', $tenant->id)->count())->toBe(0);
});

it('preserves a rejected attempt when concurrent explicit retries race', function (): void {
    config(['phone_registry.writes_enabled' => false]);
    [$tenant, , $bill] = createBtnPgBill('+6281234567890');
    $account = seedBtnPgAccount($bill, 'rejected');
    $rejectedOperation = $account->operations()->where('operation', 'create')->firstOrFail();

    $results = runBtnPgWorkerPair($bill, $bill, 'checkout:pg-retry-a', 'checkout:pg-retry-b');

    expect($results->pluck('result')->filter(fn (string $result): bool => $result === 'returned'))->toHaveCount(1)
        ->and($results->pluck('result')->filter(fn (string $result): bool => $result === 'blocked'))->toHaveCount(1)
        ->and(DB::table('btn_va_lifecycle_accounts')->where('tenant_id', $tenant->id)->count())->toBe(1)
        ->and(DB::table('btn_va_lifecycle_operations')->where('tenant_id', $tenant->id)->count())->toBe(2)
        ->and($rejectedOperation->refresh()->status->value)->toBe('rejected')
        ->and(DB::table('finance_payments')->where('tenant_id', $tenant->id)->count())->toBe(0)
        ->and(FinanceBill::query()->whereKey($bill->id)->value('status'))->toBe('issued');
});

it('allows only one new invoice to reuse a definitively rejected VA under concurrent Create requests', function (): void {
    config(['phone_registry.writes_enabled' => false]);
    [$tenant, $student, $oldBill] = createBtnPgBill('+6281234567890');
    $account = seedBtnPgAccount($oldBill, 'rejected');
    $rejectedOperation = $account->operations()->where('operation', 'create')->firstOrFail();
    $oldBill->forceFill(['status' => 'cancelled'])->save();
    $firstNewBill = createBtnPgAdditionalBill($student, $oldBill);
    $secondNewBill = createBtnPgAdditionalBill($student, $oldBill);

    $results = runBtnPgWorkerPair($firstNewBill, $secondNewBill, 'checkout:pg-rejected-new-a', 'checkout:pg-rejected-new-b');

    expect($results->pluck('result')->filter(fn (string $result): bool => $result === 'returned'))->toHaveCount(1)
        ->and($results->pluck('result')->filter(fn (string $result): bool => $result === 'blocked'))->toHaveCount(1)
        ->and($account->refresh()->finance_bill_id)->toBeIn([$firstNewBill->id, $secondNewBill->id])
        ->and(DB::table('btn_va_lifecycle_accounts')->where('tenant_id', $tenant->id)->count())->toBe(1)
        ->and(DB::table('btn_va_lifecycle_operations')->where('tenant_id', $tenant->id)->count())->toBe(2)
        ->and($rejectedOperation->refresh()->status->value)->toBe('rejected')
        ->and($rejectedOperation->finance_bill_id)->toBe($oldBill->id)
        ->and(DB::table('finance_payments')->where('tenant_id', $tenant->id)->count())->toBe(0);
});

it('serializes concurrent global phone reservations for identities in different Tenants', function (): void {
    $firstIdentity = CanonicalIdentity::query()->create(['identity_kind' => CanonicalIdentityKind::Person]);
    $secondIdentity = CanonicalIdentity::query()->create(['identity_kind' => CanonicalIdentityKind::Person]);
    $firstTenant = Tenant::factory()->create();
    $secondTenant = Tenant::factory()->create();
    $firstStudent = Student::factory()->create(['tenant_id' => $firstTenant->id, 'phone' => null]);
    $secondStudent = Student::factory()->create(['tenant_id' => $secondTenant->id, 'phone' => null]);
    $firstStudent->forceFill(['canonical_identity_id' => $firstIdentity->id])->saveQuietly();
    $secondStudent->forceFill(['canonical_identity_id' => $secondIdentity->id])->saveQuietly();
    $sequence = 'btn_phone_registry_gate_' . bin2hex(random_bytes(4));
    DB::statement("CREATE SEQUENCE {$sequence} START 1");

    $workers = [
        startBtnPhoneClaimWorker((string) $firstIdentity->id, '+6281234567890', $sequence),
        startBtnPhoneClaimWorker((string) $secondIdentity->id, '081234567890', $sequence),
    ];
    $results = collect($workers)->map(function (Process $worker): array {
        $worker->wait();
        if (! $worker->isSuccessful()) {
            throw new RuntimeException('PostgreSQL phone claim worker failed: ' . $worker->getErrorOutput());
        }
        $result = json_decode($worker->getOutput(), true, flags: JSON_THROW_ON_ERROR);
        if (! is_array($result)) {
            throw new RuntimeException('PostgreSQL phone claim worker returned invalid JSON.');
        }

        return $result;
    });
    DB::statement("DROP SEQUENCE IF EXISTS {$sequence}");

    expect($results->pluck('result')->filter(fn (string $result): bool => $result === 'reserved'))->toHaveCount(1)
        ->and($results->pluck('result')->filter(fn (string $result): bool => $result === 'conflict'))->toHaveCount(1)
        ->and(DB::table('identity_phones')->where('phone_e164', '+6281234567890')->count())->toBe(1)
        ->and(Student::query()->whereKey($firstStudent->id)->value('tenant_id'))->toBe($firstTenant->id)
        ->and(Student::query()->whereKey($secondStudent->id)->value('tenant_id'))->toBe($secondTenant->id)
        ->and(Tenant::query()->whereKey($firstTenant->id)->exists())->toBeTrue()
        ->and(Tenant::query()->whereKey($secondTenant->id)->exists())->toBeTrue();
});

function startBtnLifecycleWorker(
    string $billId,
    string $merchantTenantId,
    string $idempotencyKey,
    string $gateSequence,
    string $privateKeyPath,
    string $publicKeyPath,
    string $outcome = 'success',
    int $startDelayMilliseconds = 0,
): Process {
    $workerCode = <<<'PHP'
require getcwd() . '/vendor/autoload.php';
$app = require getcwd() . '/bootstrap/app.php';
$app->make(\Illuminate\Contracts\Console\Kernel::class)->bootstrap();
config([
    'phone_registry.writes_enabled' => false,
    'btn.base_url' => 'https://devapi.btn.co.id',
    'btn.partner_service_id' => '93333',
    'btn.institution_code' => '9333',
    'btn.oauth_id' => 'mock-oauth-id',
    'btn.api_key' => 'mock-api-key',
    'btn.api_secret' => 'mock-api-secret',
    'btn.public_key_path' => $argv[6],
    'btn.private_key_path' => $argv[5],
    'btn.origin' => 'https://ssb.test',
    'btn.channel_id' => '00001',
    'btn.partner_service_id' => '93333',
]);
$billId = $argv[1];
$idempotencyKey = $argv[3];
$gateSequence = $argv[4];
$outcome = $argv[7];
$startDelayMilliseconds = (int) $argv[8];
\Illuminate\Support\Facades\DB::select("SELECT nextval('{$gateSequence}')");
while ((int) \Illuminate\Support\Facades\DB::scalar("SELECT last_value FROM {$gateSequence}") < 2) {
    usleep(10000);
}
usleep($startDelayMilliseconds * 1000);
$GLOBALS['btnPgOutcome'] = $outcome;
$app->instance(\App\Services\BtnSnapTransactionClient::class, new class {
    public function send(string $path, array $payload, ?string $externalId = null): \App\DTOs\BtnSnapTransactionResponse
    {
        return $this->makeResponse($payload, $externalId, $GLOBALS['btnPgOutcome']);
    }

    public function sendOnce(string $path, array $payload, ?string $externalId = null): \App\DTOs\BtnSnapTransactionResponse
    {
        return $this->makeResponse($payload, $externalId, $GLOBALS['btnPgOutcome']);
    }

    private function makeResponse(array $payload, ?string $externalId, string $outcome): \App\DTOs\BtnSnapTransactionResponse
    {
        usleep(500000);
        if ($outcome === 'unknown') {
            return new \App\DTOs\BtnSnapTransactionResponse(null, null, null, null, true, $externalId === null ? [] : [$externalId]);
        }
        if ($outcome === 'rejected') {
            return new \App\DTOs\BtnSnapTransactionResponse(400, '4002702', 'Mocked rejection', ['responseMessage' => 'Mocked rejection'], false, $externalId === null ? [] : [$externalId]);
        }
        $data = [
            'partnerServiceId' => $payload['partnerServiceId'],
            'trxId' => $payload['trxId'],
            'customerNo' => $payload['customerNo'],
            'virtualAccountNo' => $payload['virtualAccountNo'],
            'totalAmount' => $payload['totalAmount'],
        ];

        return new \App\DTOs\BtnSnapTransactionResponse(200, '2002700', 'Successful', ['virtualAccountData' => $data]);
    }
});
try {
    $bill = \App\Models\FinanceBill::query()->findOrFail($billId);
    $account = app(\App\Services\BtnVirtualAccountLifecycle::class)->createStudentBill($bill, $idempotencyKey);
    echo json_encode(['result' => 'returned', 'status' => $account->status->value]);
} catch (\App\Exceptions\BtnSnapException $exception) {
    echo json_encode(['result' => 'blocked', 'reason' => $exception->getMessage()]);
} catch (\Throwable $exception) {
    fwrite(STDERR, get_class($exception));
    exit(2);
}
PHP;

    $process = new Process([PHP_BINARY, '-r', $workerCode, $billId, $merchantTenantId, $idempotencyKey, $gateSequence, $privateKeyPath, $publicKeyPath, $outcome, (string) $startDelayMilliseconds], base_path());
    $process->setTimeout(30);
    $process->start();

    return $process;
}

/** @return array{Tenant, Student, FinanceBill} */
function createBtnPgBill(string $phone): array
{
    config(['phone_registry.writes_enabled' => false]);
    $tenant = Tenant::factory()->create();
    $identity = CanonicalIdentity::query()->create(['identity_kind' => CanonicalIdentityKind::Person]);
    IdentityPhone::query()->create([
        'canonical_identity_id' => $identity->id,
        'phone_e164' => $phone,
        'original_input' => $phone,
        'region' => null,
        'claim_status' => 'active',
        'is_primary' => true,
    ]);
    $student = Student::factory()->create(['tenant_id' => $tenant->id, 'phone' => $phone, 'name' => 'PostgreSQL Concurrency Student']);
    $student->forceFill(['canonical_identity_id' => $identity->id])->saveQuietly();
    $billType = BillType::factory()->create(['tenant_id' => $tenant->id]);
    $bill = FinanceBill::factory()->create([
        'tenant_id' => $tenant->id,
        'student_id' => $student->id,
        'bill_type_id' => $billType->id,
        'title' => ['id' => 'Iuran Latihan', 'en' => 'Training Fee'],
        'amount_due' => 1500,
        'original_amount' => 1500,
        'status' => 'issued',
    ]);
    PlatformSetting::query()->whereKey(1)->update([
        'deployment_mode' => DeploymentMode::DedicatedTenant->value,
        'version' => 1,
    ]);

    return [$tenant, $student, $bill];
}

/** @return array{Tenant, User, Student} */
function createBtnPgStudentActor(string $phone): array
{
    $tenant = Tenant::factory()->create();
    $user = User::factory()->create(['tenant_id' => $tenant->id]);
    $role = Role::factory()->create(['tenant_id' => $tenant->id, 'code' => 'siswa']);
    $role->users()->attach($user->id);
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
        'name' => 'PostgreSQL API Student',
        'registration_status' => 'accepted',
        'player_status' => 'active',
    ]);
    $student->forceFill(['canonical_identity_id' => $identity->id])->saveQuietly();

    return [$tenant, $user, $student];
}

function createBtnPgAdditionalBill(Student $student, FinanceBill $sourceBill): FinanceBill
{
    return FinanceBill::factory()->create([
        'tenant_id' => $sourceBill->tenant_id,
        'student_id' => $student->id,
        'bill_type_id' => $sourceBill->bill_type_id,
        'title' => ['id' => 'Iuran Bulanan', 'en' => 'Monthly Fee'],
        'amount_due' => 1700,
        'original_amount' => 1700,
        'status' => 'issued',
    ]);
}

function seedBtnPgAccount(FinanceBill $bill, string $outcome): BtnVirtualAccount
{
    app()->instance(BtnSnapTransactionClient::class, makeBtnPgFakeTransactionClient($outcome, 1));

    return app(BtnVirtualAccountLifecycle::class)->createStudentBill($bill, 'checkout:pg-seed-' . $outcome);
}

function makeBtnPgFakeTransactionClient(string $outcome, int $delayMilliseconds): object
{
    return new class($outcome, $delayMilliseconds)
    {
        public function __construct(private string $outcome, private int $delayMilliseconds) {}

        public function send(string $path, array $payload, ?string $externalId = null): BtnSnapTransactionResponse
        {
            return $this->response($payload, $externalId);
        }

        public function sendOnce(string $path, array $payload, ?string $externalId = null): BtnSnapTransactionResponse
        {
            return $this->response($payload, $externalId);
        }

        private function response(array $payload, ?string $externalId): BtnSnapTransactionResponse
        {
            usleep($this->delayMilliseconds * 1000);
            $externalIds = $externalId === null ? [] : [$externalId];
            if ($this->outcome === 'unknown') {
                return new BtnSnapTransactionResponse(null, null, null, null, true, $externalIds);
            }
            if ($this->outcome === 'rejected') {
                return new BtnSnapTransactionResponse(400, '4002702', 'Mocked rejection', ['responseMessage' => 'Mocked rejection'], false, $externalIds);
            }

            return new BtnSnapTransactionResponse(200, '2002700', 'Successful', ['virtualAccountData' => [
                'partnerServiceId' => $payload['partnerServiceId'],
                'trxId' => $payload['trxId'],
                'customerNo' => $payload['customerNo'],
                'virtualAccountNo' => $payload['virtualAccountNo'],
                'totalAmount' => $payload['totalAmount'],
            ]], false, $externalIds);
        }
    };
}

/**
 * @return Collection<int, array<string, mixed>>
 */
function runBtnPgWorkerPair(
    FinanceBill $firstBill,
    FinanceBill $secondBill,
    string $firstIdempotencyKey,
    string $secondIdempotencyKey,
    string $firstOutcome = 'success',
    string $secondOutcome = 'success',
    int $secondStartDelayMilliseconds = 0,
): Collection {
    $sequence = 'btn_va_lifecycle_gate_' . bin2hex(random_bytes(4));
    DB::statement("CREATE SEQUENCE {$sequence} START 1");
    $workers = [
        startBtnLifecycleWorker((string) $firstBill->id, (string) $firstBill->tenant_id, $firstIdempotencyKey, $sequence, test()->mockPrivateKeyPath, test()->mockPublicKeyPath, $firstOutcome),
        startBtnLifecycleWorker((string) $secondBill->id, (string) $secondBill->tenant_id, $secondIdempotencyKey, $sequence, test()->mockPrivateKeyPath, test()->mockPublicKeyPath, $secondOutcome, $secondStartDelayMilliseconds),
    ];
    $results = collect($workers)->map(function (Process $worker): array {
        $worker->wait();
        if (! $worker->isSuccessful()) {
            throw new RuntimeException('PostgreSQL BTN lifecycle worker failed: ' . $worker->getErrorOutput());
        }
        $result = json_decode($worker->getOutput(), true, flags: JSON_THROW_ON_ERROR);
        if (! is_array($result)) {
            throw new RuntimeException('PostgreSQL BTN lifecycle worker returned invalid JSON.');
        }

        return $result;
    });
    DB::statement("DROP SEQUENCE IF EXISTS {$sequence}");

    return $results;
}

function startBtnPhoneClaimWorker(string $identityId, string $phone, string $sequence): Process
{
    $workerCode = <<<'PHP'
require getcwd() . '/vendor/autoload.php';
$app = require getcwd() . '/bootstrap/app.php';
$app->make(\Illuminate\Contracts\Console\Kernel::class)->bootstrap();
$identityId = $argv[1];
$phone = $argv[2];
$sequence = $argv[3];
\Illuminate\Support\Facades\DB::select("SELECT nextval('{$sequence}')");
while ((int) \Illuminate\Support\Facades\DB::scalar("SELECT last_value FROM {$sequence}") < 2) { usleep(10000); }
try {
    $claim = app(\App\Services\PhoneClaimService::class)->reserve(\App\Models\CanonicalIdentity::query()->findOrFail($identityId), $phone, 'ID');
    echo json_encode(['result' => 'reserved', 'claim_id' => $claim->id]);
} catch (\App\Exceptions\PhoneClaimConflict $exception) {
    echo json_encode(['result' => 'conflict']);
} catch (\Throwable $exception) {
    fwrite(STDERR, get_class($exception));
    exit(2);
}
PHP;

    $process = new Process([PHP_BINARY, '-r', $workerCode, $identityId, $phone, $sequence], base_path());
    $process->setTimeout(30);
    $process->start();

    return $process;
}

function startBtnStudentApiWorker(
    string $billId,
    string $caller,
    string $token,
    string $idempotencyKey,
    string $gateSequence,
    string $privateKeyPath,
    string $publicKeyPath,
): Process {
    $workerCode = <<<'PHP'
require getcwd() . '/vendor/autoload.php';
$app = require getcwd() . '/bootstrap/app.php';
$app->make(\Illuminate\Contracts\Console\Kernel::class)->bootstrap();
config([
    'phone_registry.writes_enabled' => false,
    'btn.base_url' => 'https://devapi.btn.co.id',
    'btn.partner_service_id' => '93333',
    'btn.institution_code' => '9333',
    'btn.oauth_id' => 'mock-oauth-id',
    'btn.api_key' => 'mock-api-key',
    'btn.api_secret' => 'mock-api-secret',
    'btn.public_key_path' => $argv[6],
    'btn.private_key_path' => $argv[5],
    'btn.origin' => 'https://ssb.test',
    'btn.channel_id' => '00001',
]);
$billId = $argv[1];
$caller = $argv[2];
$token = $argv[3];
$idempotencyKey = $argv[4];
$gateSequence = $argv[7];
\Illuminate\Support\Facades\DB::select("SELECT nextval('{$gateSequence}')");
while ((int) \Illuminate\Support\Facades\DB::scalar("SELECT last_value FROM {$gateSequence}") < 2) { usleep(10000); }
$app->instance(\App\Services\BtnSnapTransactionClient::class, new class {
    public function sendOnce(string $path, array $payload, ?string $externalId = null): \App\DTOs\BtnSnapTransactionResponse
    {
        usleep(300000);
        return new \App\DTOs\BtnSnapTransactionResponse(200, '2002700', 'Successful', ['virtualAccountData' => [
            'partnerServiceId' => $payload['partnerServiceId'],
            'trxId' => $payload['trxId'],
            'customerNo' => $payload['customerNo'],
            'virtualAccountNo' => $payload['virtualAccountNo'],
            'totalAmount' => $payload['totalAmount'],
        ]]);
    }
});
$kernel = $app->make(\Illuminate\Contracts\Http\Kernel::class);
$request = \Illuminate\Http\Request::create('/api/v1/pwa/student/bills/' . $billId . '/pay', 'POST', ['payment_method' => 'btn_va'], [], [], [
    'HTTP_ACCEPT' => 'application/json',
    'HTTP_AUTHORIZATION' => 'Bearer ' . $token,
    'HTTP_IDEMPOTENCY_KEY' => $idempotencyKey,
    'HTTP_X_ACTIVE_ACTOR' => 'student',
]);
$response = $kernel->handle($request);
echo json_encode(['user' => $caller, 'status' => $response->getStatusCode(), 'body' => json_decode($response->getContent(), true)]);
$kernel->terminate($request, $response);
PHP;

    $process = new Process([PHP_BINARY, '-r', $workerCode, $billId, $caller, $token, $idempotencyKey, $privateKeyPath, $publicKeyPath, $gateSequence], base_path());
    $process->setTimeout(30);
    $process->start();

    return $process;
}

/** @return array{string, string} */
function makeBtnPgConcurrencyKeyPair(): array
{
    $options = ['private_key_bits' => 2048, 'private_key_type' => OPENSSL_KEYTYPE_RSA];
    $opensslConfig = 'C:\\Program Files\\Herd\\resources\\app.asar.unpacked\\resources\\bin\\openssl.cnf';
    if (is_file($opensslConfig)) {
        $options['config'] = $opensslConfig;
    }

    $key = openssl_pkey_new($options);
    if ($key === false || ! openssl_pkey_export($key, $privateKey, null, $options)) {
        throw new RuntimeException('Unable to generate isolated test-only BTN signing key.');
    }

    $details = openssl_pkey_get_details($key);
    if (! is_array($details) || ! is_string($details['key'] ?? null)) {
        throw new RuntimeException('Unable to export isolated test-only BTN public key.');
    }

    $privateKeyPath = tempnam(sys_get_temp_dir(), 'btn-pg-private-');
    $publicKeyPath = tempnam(sys_get_temp_dir(), 'btn-pg-public-');
    if (! is_string($privateKeyPath) || ! is_string($publicKeyPath)) {
        throw new RuntimeException('Unable to allocate isolated test-only BTN key files.');
    }

    file_put_contents($privateKeyPath, $privateKey);
    file_put_contents($publicKeyPath, $details['key']);

    return [$privateKeyPath, $publicKeyPath];
}
