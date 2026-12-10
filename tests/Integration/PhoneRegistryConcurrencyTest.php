<?php

use App\Enums\CanonicalIdentityKind;
use App\Enums\PhoneClaimStatus;
use App\Exceptions\PhoneClaimConflict;
use App\Models\CanonicalIdentity;
use App\Models\IdentityPhone;
use App\Models\Student;
use App\Models\Tenant;
use App\Services\PhoneClaimService;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Symfony\Component\Process\Process;

beforeEach(function (): void {
    $connection = DB::connection();

    if ($connection->getDriverName() !== 'pgsql'
        || $connection->getDatabaseName() !== 'sims_phone_registry_test'
        || $connection->getConfig('host') !== '127.0.0.1'
        || (string) $connection->getConfig('port') !== '55432') {
        test()->markTestSkipped('Requires the isolated PostgreSQL test database at 127.0.0.1:55432/sims_phone_registry_test.');
    }

    expect(Artisan::call('migrate:fresh', ['--force' => true]))->toBe(0);
});

it('serializes two separate PostgreSQL transactions claiming one number across identities', function (): void {
    $firstIdentity = CanonicalIdentity::factory()->create(['identity_kind' => CanonicalIdentityKind::Person]);
    $secondIdentity = CanonicalIdentity::factory()->create(['identity_kind' => CanonicalIdentityKind::Organization]);
    $suffix = bin2hex(random_bytes(4));
    $startSequence = 'phone_start_' . $suffix;
    $insertSequence = 'phone_insert_' . $suffix;
    $triggerName = 'phone_gate_trigger_' . $suffix;
    $functionName = 'phone_gate_function_' . $suffix;

    DB::statement("CREATE SEQUENCE {$startSequence}");
    DB::statement("CREATE SEQUENCE {$insertSequence}");
    DB::unprepared("CREATE FUNCTION {$functionName}() RETURNS trigger LANGUAGE plpgsql AS \$body\$ DECLARE arrival bigint; BEGIN arrival := nextval('{$insertSequence}'); WHILE (SELECT last_value FROM {$insertSequence}) < 2 LOOP PERFORM pg_sleep(0.01); END LOOP; RETURN NEW; END; \$body\$");
    DB::unprepared("CREATE TRIGGER {$triggerName} BEFORE INSERT ON identity_phones FOR EACH ROW EXECUTE FUNCTION {$functionName}()");

    try {
        $workers = [
            startClaimWorker((string) $firstIdentity->id, '+6281234567890', $startSequence),
            startClaimWorker((string) $secondIdentity->id, '+6281234567890', $startSequence),
        ];
        $results = collectWorkerResults($workers);

        expect(collect($results)->pluck('result')->sort()->values()->all())->toBe(['claimed', 'conflict'])
            ->and(IdentityPhone::query()->where('phone_e164', '+6281234567890')->count())->toBe(1)
            ->and(IdentityPhone::query()->whereIn('claim_status', [PhoneClaimStatus::Active, PhoneClaimStatus::Reserved])->count())->toBe(1);
    } finally {
        DB::unprepared("DROP TRIGGER IF EXISTS {$triggerName} ON identity_phones");
        DB::unprepared("DROP FUNCTION IF EXISTS {$functionName}()");
        DB::statement("DROP SEQUENCE IF EXISTS {$insertSequence}");
        DB::statement("DROP SEQUENCE IF EXISTS {$startSequence}");
    }
});

it('keeps concurrent repeated claims by one identity idempotent', function (): void {
    $identity = CanonicalIdentity::factory()->create();
    $startSequence = createStartGate();
    $workers = [
        startClaimWorker((string) $identity->id, '+6281234567890', $startSequence),
        startClaimWorker((string) $identity->id, '+6281234567890', $startSequence),
    ];
    $results = collectWorkerResults($workers);

    expect(array_column($results, 'result'))->toBe(['claimed', 'claimed'])
        ->and(IdentityPhone::query()->where('phone_e164', '+6281234567890')->count())->toBe(1);

    DB::statement("DROP SEQUENCE IF EXISTS {$startSequence}");
});

it('rejects a reserved phone for another identity and reuses it for its owner', function (): void {
    $owner = CanonicalIdentity::factory()->create();
    $otherIdentity = CanonicalIdentity::factory()->create();
    $claims = app(PhoneClaimService::class);

    $reserved = $claims->reserve($owner, '081234567890', 'ID');
    $reused = $claims->reserve($owner, '+62 812-3456-7890');

    expect($reused->is($reserved))->toBeTrue()
        ->and($reserved->claim_status)->toBe(PhoneClaimStatus::Reserved)
        ->and(fn () => $claims->claim($otherIdentity, '+6281234567890'))->toThrow(PhoneClaimConflict::class)
        ->and(IdentityPhone::query()->where('phone_e164', '+6281234567890')->count())->toBe(1);
});

it('serializes concurrent primary claims for one identity', function (): void {
    $identity = CanonicalIdentity::factory()->create();
    $startSequence = createStartGate();
    $workers = [
        startClaimWorker((string) $identity->id, '+6281234567890', $startSequence),
        startClaimWorker((string) $identity->id, '+14155552671', $startSequence),
    ];
    $results = collectWorkerResults($workers);

    expect(collect($results)->pluck('result')->sort()->values()->all())->toBe(['claimed', 'conflict'])
        ->and(IdentityPhone::query()->where('canonical_identity_id', $identity->id)->where('is_primary', true)->count())->toBe(1);

    DB::statement("DROP SEQUENCE IF EXISTS {$startSequence}");
});

it('serializes concurrent changePrimary calls while retaining one primary claim', function (): void {
    $identity = CanonicalIdentity::factory()->create();
    $startSequence = createStartGate();
    $workers = [
        startClaimWorker((string) $identity->id, '+6281234567890', $startSequence, true),
        startClaimWorker((string) $identity->id, '+14155552671', $startSequence, true),
    ];
    $results = collectWorkerResults($workers);

    expect(array_column($results, 'result'))->toBe(['claimed', 'claimed'])
        ->and(IdentityPhone::query()->where('canonical_identity_id', $identity->id)->count())->toBe(2)
        ->and(IdentityPhone::query()->where('canonical_identity_id', $identity->id)->where('is_primary', true)->count())->toBe(1);

    DB::statement("DROP SEQUENCE IF EXISTS {$startSequence}");
});

it('reuses one canonical identity when two stale models concurrently claim the same legacy owner', function (): void {
    $tenant = Tenant::factory()->create(['phone' => null]);
    config(['phone_registry.writes_enabled' => true]);
    $student = Student::factory()->create([
        'tenant_id' => $tenant->id,
        'phone' => null,
        'canonical_identity_id' => null,
    ]);
    $startSequence = createStartGate();
    $workers = [
        startOwnerWriteWorker('student', (string) $student->id, '+6281234567890', $startSequence),
        startOwnerWriteWorker('student', (string) $student->id, '+6281234567890', $startSequence),
    ];
    $results = collectWorkerResults($workers);
    $student->refresh();

    expect(array_column($results, 'result'))->toBe(['saved', 'saved'])
        ->and($student->canonical_identity_id)->not->toBeNull()
        ->and(CanonicalIdentity::query()->count())->toBe(1)
        ->and(IdentityPhone::query()->where('canonical_identity_id', $student->canonical_identity_id)->count())->toBe(1);

    DB::statement("DROP SEQUENCE IF EXISTS {$startSequence}");
});

it('enforces a single global claim when a Tenant and its admin contact race for one phone', function (): void {
    config(['phone_registry.writes_enabled' => true]);
    $tenant = Tenant::factory()->create(['phone' => null, 'admin_contacts' => []]);
    $contactId = (string) str()->uuid();
    $startSequence = createStartGate();
    $workers = [
        startOwnerWriteWorker('tenant', (string) $tenant->id, '+6281234567890', $startSequence),
        startOwnerWriteWorker('admin_contact', (string) $tenant->id, '+6281234567890', $startSequence, $contactId),
    ];
    $results = collectWorkerResults($workers);

    expect(collect($results)->pluck('result')->sort()->values()->all())->toBe(['conflict', 'saved'])
        ->and(IdentityPhone::query()->where('phone_e164', '+6281234567890')->count())->toBe(1)
        ->and(IdentityPhone::query()->where('phone_e164', '+6281234567890')->where('is_primary', true)->count())->toBe(1);

    DB::statement("DROP SEQUENCE IF EXISTS {$startSequence}");
});

it('rolls back owner persistence when a phone claim conflicts', function (): void {
    $firstTenant = Tenant::factory()->create(['phone' => null]);
    $secondTenant = Tenant::factory()->create(['phone' => null]);
    config(['phone_registry.writes_enabled' => true]);
    $first = Student::factory()->create(['tenant_id' => $firstTenant->id, 'phone' => null]);
    $second = Student::factory()->create(['tenant_id' => $secondTenant->id, 'phone' => null]);
    $first->forceFill(['phone' => '+6281234567890'])->save();

    try {
        $second->forceFill(['phone' => '+6281234567890'])->save();
        test()->fail('A phone owned by another identity must be rejected.');
    } catch (ValidationException) {
        $second->refresh();
    }

    expect($second->phone)->toBeNull()
        ->and($second->canonical_identity_id)->toBeNull()
        ->and(IdentityPhone::query()->where('phone_e164', '+6281234567890')->count())->toBe(1);
});

function createStartGate(): string
{
    $sequence = 'phone_start_' . bin2hex(random_bytes(4));
    DB::statement("CREATE SEQUENCE {$sequence}");

    return $sequence;
}

function startClaimWorker(string $identityId, string $phone, string $startSequence, bool $changePrimary = false): Process
{
    $workerCode = <<<'PHP'
require getcwd() . '/vendor/autoload.php';
$app = require getcwd() . '/bootstrap/app.php';
$app->make(\Illuminate\Contracts\Console\Kernel::class)->bootstrap();
$identityId = $argv[1];
$phone = $argv[2];
$gate = $argv[3];
$changePrimary = ($argv[4] ?? '0') === '1';
\Illuminate\Support\Facades\DB::select("SELECT nextval('{$gate}')");
while ((int) \Illuminate\Support\Facades\DB::scalar("SELECT last_value FROM {$gate}") < 2) {
    usleep(10000);
}
try {
    $identity = \App\Models\CanonicalIdentity::query()->findOrFail($identityId);
    $claim = $changePrimary
        ? app(\App\Services\PhoneClaimService::class)->changePrimary($identity, $phone)
        : app(\App\Services\PhoneClaimService::class)->claim($identity, $phone);
    echo json_encode(['result' => 'claimed', 'claim_id' => $claim->id]);
} catch (\App\Exceptions\PhoneClaimConflict $exception) {
    echo json_encode(['result' => 'conflict', 'reason' => $exception->reason]);
} catch (\Throwable $exception) {
    fwrite(STDERR, get_class($exception));
    exit(2);
}
PHP;

    $process = new Process([PHP_BINARY, '-r', $workerCode, $identityId, $phone, $startSequence, $changePrimary ? '1' : '0'], base_path());
    $process->setTimeout(30);
    $process->start();

    return $process;
}

function startOwnerWriteWorker(string $ownerKind, string $ownerId, string $phone, string $startSequence, ?string $contactId = null): Process
{
    $workerCode = <<<'PHP'
require getcwd() . '/vendor/autoload.php';
$app = require getcwd() . '/bootstrap/app.php';
$app->make(\Illuminate\Contracts\Console\Kernel::class)->bootstrap();
config(['phone_registry.writes_enabled' => true]);
$ownerKind = $argv[1];
$ownerId = $argv[2];
$phone = $argv[3];
$gate = $argv[4];
$contactId = $argv[5] ?? null;
\Illuminate\Support\Facades\DB::select("SELECT nextval('{$gate}')");
while ((int) \Illuminate\Support\Facades\DB::scalar("SELECT last_value FROM {$gate}") < 2) {
    usleep(10000);
}
try {
    if ($ownerKind === 'student') {
        $owner = \App\Models\Student::query()->findOrFail($ownerId);
        $owner->forceFill(['phone' => $phone])->save();
    } elseif ($ownerKind === 'tenant') {
        $owner = \App\Models\Tenant::query()->findOrFail($ownerId);
        $owner->forceFill(['phone' => $phone])->save();
    } else {
        $owner = \App\Models\Tenant::query()->findOrFail($ownerId);
        $owner->forceFill(['admin_contacts' => [['contact_id' => $contactId, 'number' => $phone]]])->save();
    }
    echo json_encode(['result' => 'saved']);
} catch (\Illuminate\Validation\ValidationException|\App\Exceptions\PhoneClaimConflict $exception) {
    echo json_encode(['result' => 'conflict']);
} catch (\Throwable $exception) {
    fwrite(STDERR, get_class($exception));
    exit(2);
}
PHP;

    $process = new Process([PHP_BINARY, '-r', $workerCode, $ownerKind, $ownerId, $phone, $startSequence, $contactId ?? ''], base_path());
    $process->setTimeout(30);
    $process->start();

    return $process;
}

/** @param list<Process> $workers
 * @return list<array{result: string, claim_id?: string, reason?: string}>
 */
function collectWorkerResults(array $workers): array
{
    $results = [];

    foreach ($workers as $worker) {
        $worker->wait();

        if (! $worker->isSuccessful()) {
            throw new RuntimeException('PostgreSQL claim worker failed: ' . $worker->getErrorOutput());
        }

        $decoded = json_decode($worker->getOutput(), true);

        if (! is_array($decoded) || ! isset($decoded['result'])) {
            throw new RuntimeException('PostgreSQL claim worker returned an invalid result.');
        }

        $results[] = $decoded;
    }

    return $results;
}
