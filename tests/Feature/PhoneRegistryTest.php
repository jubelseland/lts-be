<?php

use App\Enums\CanonicalIdentityKind;
use App\Enums\PhoneClaimStatus;
use App\Exceptions\PhoneClaimConflict;
use App\Models\CanonicalIdentity;
use App\Models\IdentityPhone;
use App\Services\PhoneClaimService;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

beforeEach(function (): void {
    $connection = DB::connection();
    $driver = $connection->getDriverName();

    expect($driver)->toBeIn(['sqlite', 'pgsql']);

    if ($driver === 'sqlite') {
        expect($connection->getDatabaseName())->toBe(':memory:');

        return;
    }

    expect($connection->getDatabaseName())->toBe('sims_phone_registry_test')
        ->and($connection->getConfig('host'))->toBe('127.0.0.1')
        ->and((string) $connection->getConfig('port'))->toBe('55432');
});

it('enforces global uniqueness across simulated tenant and student identities', function (): void {
    $tenantIdentity = CanonicalIdentity::factory()->create([
        'identity_kind' => CanonicalIdentityKind::Organization,
    ]);
    $studentIdentity = CanonicalIdentity::factory()->create();
    $claims = app(PhoneClaimService::class);

    $tenantClaim = $claims->claim($tenantIdentity, '+62 812-3456-7890');

    expect($tenantClaim->phone_e164)->toBe('+6281234567890');
    expect(fn () => $claims->claim($studentIdentity, '081234567890', 'ID'))
        ->toThrow(PhoneClaimConflict::class);
});

it('normalizes equivalent Indonesian and international inputs to one claim', function (): void {
    $identity = CanonicalIdentity::factory()->create();
    $claims = app(PhoneClaimService::class);

    $indonesian = $claims->claim($identity, '0812 3456 7890', 'id');
    $indonesianEquivalent = $claims->claim($identity, '+62 (812) 3456-7890');
    $international = $claims->reserve($identity, '06 12 34 56 78', 'FR');
    $internationalEquivalent = $claims->reserve($identity, '+33 6 12 34 56 78');

    expect($indonesianEquivalent->is($indonesian))->toBeTrue()
        ->and($indonesian->phone_e164)->toBe('+6281234567890')
        ->and($internationalEquivalent->is($international))->toBeTrue()
        ->and($international->phone_e164)->toBe('+33612345678')
        ->and(IdentityPhone::query()->where('canonical_identity_id', $identity->id)->count())->toBe(2);
});

it('returns the same claim for a proven same-identity mirror', function (): void {
    $identity = CanonicalIdentity::factory()->create();
    $claims = app(PhoneClaimService::class);

    $studentMirrorClaim = $claims->claim($identity, '081234567890', 'ID');
    $employeeMirrorClaim = $claims->claim($identity, '+6281234567890');

    expect($employeeMirrorClaim->is($studentMirrorClaim))->toBeTrue()
        ->and(IdentityPhone::query()->where('phone_e164', '+6281234567890')->count())->toBe(1);
});

it('enforces uniqueness for active and reserved claims at the database level', function (): void {
    $firstIdentity = CanonicalIdentity::factory()->create();
    $secondIdentity = CanonicalIdentity::factory()->create();
    $claims = app(PhoneClaimService::class);
    $claims->claim($firstIdentity, '+6281234567891');
    $claim = $claims->reserve($firstIdentity, '+6281234567890');

    expect($claim->claim_status)->toBe(PhoneClaimStatus::Reserved)
        ->and($claim->is_primary)->toBeFalse();

    expect(fn () => DB::transaction(fn () => IdentityPhone::factory()->create([
        'canonical_identity_id' => $secondIdentity->id,
        'phone_e164' => '+6281234567890',
        'original_input' => '081234567890',
        'claim_status' => PhoneClaimStatus::Active,
    ])))->toThrow(QueryException::class);

    expect(fn () => DB::transaction(fn () => IdentityPhone::factory()->create([
        'canonical_identity_id' => $firstIdentity->id,
        'phone_e164' => '+6281234567892',
        'original_input' => '+6281234567892',
        'claim_status' => PhoneClaimStatus::Active,
        'is_primary' => true,
    ])))->toThrow(QueryException::class);
});

it('preserves released claim history and blocks automatic reassignment', function (): void {
    $firstIdentity = CanonicalIdentity::factory()->create();
    $secondIdentity = CanonicalIdentity::factory()->create();
    $historicalClaim = IdentityPhone::factory()->create([
        'canonical_identity_id' => $firstIdentity->id,
        'claim_status' => PhoneClaimStatus::Released,
    ]);

    expect(fn () => app(PhoneClaimService::class)->claim($secondIdentity, '+6281234567890'))
        ->toThrow(PhoneClaimConflict::class);
    expect(fn () => DB::transaction(fn () => IdentityPhone::factory()->create([
        'canonical_identity_id' => $secondIdentity->id,
        'phone_e164' => '+6281234567890',
        'original_input' => '+6281234567890',
        'claim_status' => PhoneClaimStatus::Active,
    ])))->toThrow(QueryException::class);
    expect(IdentityPhone::query()->find($historicalClaim->id))->not->toBeNull();
});

it('rejects invalid enum values at the database boundary', function (): void {
    expect(fn () => DB::transaction(fn () => DB::table('canonical_identities')->insert([
        'id' => (string) Str::uuid(),
        'identity_kind' => 'unknown',
        'created_at' => now(),
        'updated_at' => now(),
    ])))
        ->toThrow(QueryException::class);
});

it('enforces E164 shape in PostgreSQL', function (): void {
    if (DB::connection()->getDriverName() !== 'pgsql') {
        test()->markTestSkipped('The E.164 CHECK constraint is verified on isolated PostgreSQL only.');
    }

    $identity = CanonicalIdentity::factory()->create();

    expect(fn () => DB::transaction(fn () => IdentityPhone::factory()->create([
        'canonical_identity_id' => $identity->id,
        'phone_e164' => '081234567890',
        'original_input' => '081234567890',
    ])))->toThrow(QueryException::class);
});

it('protects registry references with foreign keys while leaving legacy references nullable', function (): void {
    $identity = CanonicalIdentity::factory()->create();
    IdentityPhone::factory()->create(['canonical_identity_id' => $identity->id]);

    expect(fn () => DB::transaction(fn () => $identity->delete()))->toThrow(QueryException::class);
    foreach (['tenants', 'students', 'employees', 'student_guardians', 'health_partners'] as $table) {
        expect(Schema::hasColumn($table, 'canonical_identity_id'))->toBeTrue();
        $column = collect(Schema::getColumns($table))->firstWhere('name', 'canonical_identity_id');
        expect($column['nullable'])->toBeTrue();
    }
    expect(DB::table('students')->whereNotNull('canonical_identity_id')->count())->toBe(0);
});

it('guards rollback when registry records exist and restores clean rollback in isolation', function (): void {
    $identity = CanonicalIdentity::factory()->create();
    IdentityPhone::factory()->create(['canonical_identity_id' => $identity->id]);
    $referencesMigration = require database_path('migrations/2026_10_15_114726_add_canonical_identity_references_to_phone_owners.php');
    $phonesMigration = require database_path('migrations/2026_10_15_114723_create_identity_phones_table.php');
    $identitiesMigration = require database_path('migrations/2026_10_15_114719_create_canonical_identities_table.php');

    expect(fn () => $referencesMigration->down())->toThrow(RuntimeException::class);
    expect(fn () => $phonesMigration->down())->toThrow(RuntimeException::class);
    expect(fn () => $identitiesMigration->down())->toThrow(RuntimeException::class);
    expect(Schema::hasColumn('students', 'canonical_identity_id'))->toBeTrue();

    IdentityPhone::query()->delete();
    CanonicalIdentity::query()->delete();

    $referencesMigration->down();
    $phonesMigration->down();
    $identitiesMigration->down();

    expect(Schema::hasTable('canonical_identities'))->toBeFalse()
        ->and(Schema::hasTable('identity_phones'))->toBeFalse()
        ->and(Schema::hasColumn('students', 'canonical_identity_id'))->toBeFalse();

    $identitiesMigration->up();
    $phonesMigration->up();
    $referencesMigration->up();

    expect(Schema::hasTable('canonical_identities'))->toBeTrue()
        ->and(Schema::hasTable('identity_phones'))->toBeTrue()
        ->and(Schema::hasColumn('students', 'canonical_identity_id'))->toBeTrue();
});

it('leaves the existing finance schema available without adding finance data', function (): void {
    expect(Schema::hasTable('finance_bills'))->toBeTrue()
        ->and(Schema::hasTable('finance_payment_attempts'))->toBeTrue()
        ->and(Schema::hasTable('finance_payments'))->toBeTrue()
        ->and(Schema::hasColumn('finance_bills', 'student_id'))->toBeTrue();
    expect(DB::table('finance_bills')->count())->toBe(0);
    expect(DB::table('finance_payment_attempts')->count())->toBe(0);
    expect(DB::table('finance_payments')->count())->toBe(0);
});
