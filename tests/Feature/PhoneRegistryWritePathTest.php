<?php

use App\Actions\Student\CreateStudentWithAccount;
use App\Enums\CanonicalIdentityKind;
use App\Enums\PhoneClaimStatus;
use App\Filament\App\Pages\TenantProfile;
use App\Models\CanonicalIdentity;
use App\Models\Employee;
use App\Models\HealthPartner;
use App\Models\IdentityPhone;
use App\Models\Student;
use App\Models\StudentGuardian;
use App\Models\Tenant;
use App\Models\User;
use App\Services\PhoneConflictAudit;
use App\Services\PhoneConflictAuditSourceReader;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

beforeEach(function (): void {
    config(['phone_registry.writes_enabled' => true]);
});

it('claims tenant and student phone writes globally in E164', function (): void {
    $tenant = Tenant::factory()->create(['phone' => '0812-3456-7890']);
    $student = Student::factory()->create([
        'tenant_id' => $tenant->id,
        'phone' => '6281234567891',
    ]);

    expect($tenant->canonical_identity_id)->not->toBeNull()
        ->and($student->canonical_identity_id)->not->toBeNull()
        ->and($tenant->fresh()->phone)->toBe('+6281234567890')
        ->and($student->fresh()->phone)->toBe('+6281234567891')
        ->and(IdentityPhone::query()->pluck('phone_e164')->all())->toContain('+6281234567890', '+6281234567891');
});

it('integrates guardian and health partner owner models', function (): void {
    $tenant = Tenant::factory()->create(['phone' => null]);
    $student = Student::factory()->create(['tenant_id' => $tenant->id, 'phone' => null]);
    $guardian = StudentGuardian::factory()->create([
        'tenant_id' => $tenant->id,
        'student_id' => $student->id,
        'phone' => '+6281234567801',
    ]);
    $partner = HealthPartner::factory()->create([
        'tenant_id' => $tenant->id,
        'phone' => '+33612345678',
    ]);

    expect($guardian->canonical_identity_id)->not->toBeNull()
        ->and($partner->canonical_identity_id)->not->toBeNull()
        ->and($partner->canonicalIdentity->identity_kind)->toBe(CanonicalIdentityKind::Organization)
        ->and(IdentityPhone::query()->where('phone_e164', '+6281234567801')->exists())->toBeTrue()
        ->and(IdentityPhone::query()->where('phone_e164', '+33612345678')->exists())->toBeTrue();
});

it('claims student creation through the existing account action', function (): void {
    $tenant = Tenant::factory()->create(['phone' => null]);
    $actor = User::factory()->create(['tenant_id' => $tenant->id]);
    $student = app(CreateStudentWithAccount::class)($actor, [
        'name' => 'Registry Student',
        'birth_date' => '2012-05-20',
        'gender' => 'male',
        'phone' => '+33612345681',
        'account_mode' => 'none',
    ]);

    expect($student->canonical_identity_id)->not->toBeNull()
        ->and(IdentityPhone::query()->where('phone_e164', '+33612345681')->exists())->toBeTrue();
});

it('claims student PWA profile phone changes through the existing endpoint', function (): void {
    $this->seed();
    config(['phone_registry.writes_enabled' => false]);
    $tenant = Tenant::query()->where('slug', 'development')->firstOrFail();
    $user = User::factory()->asStudent()->create(['tenant_id' => $tenant->id]);
    $user->student->update(['phone' => null]);
    $token = $user->createToken('phone-registry-student')->plainTextToken;
    config(['phone_registry.writes_enabled' => true]);

    $this->withToken($token)
        ->patchJson('/api/v1/pwa/student/me', ['phone' => '+33612345679'])
        ->assertOk();

    expect(IdentityPhone::query()->where('phone_e164', '+33612345679')->exists())->toBeTrue();
});

it('claims coach PWA phone changes on the linked Employee identity', function (): void {
    $this->seed();
    config(['phone_registry.writes_enabled' => false]);
    $tenant = Tenant::query()->where('slug', 'development')->firstOrFail();
    $user = User::factory()->asCoach()->create(['tenant_id' => $tenant->id]);
    $employee = $user->coachProfile->employee;
    $employee->update(['phone' => null]);
    $token = $user->createToken('phone-registry-coach')->plainTextToken;
    config(['phone_registry.writes_enabled' => true]);

    $this->withToken($token)
        ->patchJson('/api/v1/pwa/coach/me', ['phone' => '+33612345680'])
        ->assertOk();

    expect(IdentityPhone::query()->where('phone_e164', '+33612345680')->exists())->toBeTrue()
        ->and($employee->refresh()->canonical_identity_id)->not->toBeNull();
});

it('keeps the synthetic PWA contact fallback read only', function (): void {
    config(['phone_registry.writes_enabled' => false]);
    $this->seed();
    $tenant = Tenant::query()->where('slug', 'development')->firstOrFail();
    $user = User::factory()->asStudent()->create(['tenant_id' => $tenant->id]);
    $token = $user->createToken('phone-registry-fallback')->plainTextToken;
    config(['phone_registry.writes_enabled' => true]);
    $tenant->update(['phone' => '+33612345678', 'admin_contacts' => []]);

    expect(DB::table('tenant_admin_contact_phones')->count())->toBe(0);

    $this->withToken($token)
        ->getJson('/api/v1/pwa/admin-contacts')
        ->assertOk()
        ->assertJsonPath('data.0.number', '+33612345678');

    expect(DB::table('tenant_admin_contact_phones')->count())->toBe(0)
        ->and(IdentityPhone::query()->where('phone_e164', '+33612345678')->count())->toBe(1);
});

it('does not expose stable contact identifiers in the PWA response', function (): void {
    config(['phone_registry.writes_enabled' => false]);
    $this->seed();
    $tenant = Tenant::query()->where('slug', 'development')->firstOrFail();
    $user = User::factory()->asStudent()->create(['tenant_id' => $tenant->id]);
    $token = $user->createToken('phone-registry-contact-shape')->plainTextToken;
    config(['phone_registry.writes_enabled' => true]);
    $tenant->update([
        'admin_contacts' => [[
            'contact_id' => (string) Str::uuid(),
            'name' => 'Finance',
            'number' => '+33612345678',
        ]],
    ]);

    $this->withToken($token)
        ->getJson('/api/v1/pwa/admin-contacts')
        ->assertOk()
        ->assertJsonPath('data.0.name', 'Finance')
        ->assertJsonPath('data.0.number', '+33612345678')
        ->assertJsonMissingPath('data.0.contact_id');
});

it('rejects equivalent global claims and rolls back the owner write', function (): void {
    $tenant = Tenant::factory()->create(['phone' => '+6281234567890']);

    expect(fn () => Student::factory()->create([
        'tenant_id' => $tenant->id,
        'phone' => '081234567890',
    ]))->toThrow(ValidationException::class);

    expect(Student::query()->count())->toBe(0)
        ->and(IdentityPhone::query()->count())->toBe(1);
});

it('reuses an identity when a student and employee share the same user', function (): void {
    $tenant = Tenant::factory()->create(['phone' => null]);
    $user = User::factory()->create(['tenant_id' => $tenant->id]);
    $student = Student::factory()->create([
        'tenant_id' => $tenant->id,
        'user_id' => $user->id,
        'phone' => '+6281234567892',
    ]);
    $employee = Employee::factory()->create([
        'tenant_id' => $tenant->id,
        'user_id' => $user->id,
        'phone' => '0812 3456 7892',
    ]);

    expect($employee->canonical_identity_id)->toBe($student->canonical_identity_id)
        ->and(IdentityPhone::query()->where('phone_e164', '+6281234567892')->count())->toBe(1);
});

it('changes a phone without releasing the previous claim', function (): void {
    $tenant = Tenant::factory()->create(['phone' => '+6281234567893']);
    $tenant->update(['phone' => '+6281234567894']);

    expect(IdentityPhone::query()->where('phone_e164', '+6281234567893')->value('claim_status'))
        ->toBe(PhoneClaimStatus::Active)
        ->and(IdentityPhone::query()->where('phone_e164', '+6281234567893')->value('is_primary'))->toBeFalse()
        ->and(IdentityPhone::query()->where('phone_e164', '+6281234567894')->value('is_primary'))->toBeTrue();
});

it('persists stable tenant contact identities through reorder and keeps removal history', function (): void {
    $firstContactId = (string) Str::uuid();
    $secondContactId = (string) Str::uuid();
    $tenant = Tenant::factory()->create([
        'phone' => '+6281234567895',
        'admin_contacts' => [
            ['contact_id' => $firstContactId, 'name' => 'Admin A', 'number' => '+6281234567896'],
            ['contact_id' => $secondContactId, 'name' => 'Admin B', 'number' => '+6281234567897'],
        ],
    ]);
    $firstIdentity = DB::table('tenant_admin_contact_phones')->where('contact_id', $firstContactId)->value('canonical_identity_id');

    $tenant->update(['admin_contacts' => [
        ['contact_id' => $secondContactId, 'name' => 'Admin B', 'number' => '+6281234567897'],
        ['contact_id' => $firstContactId, 'name' => 'Admin A', 'number' => '+6281234567896'],
    ]]);

    expect(DB::table('tenant_admin_contact_phones')->where('contact_id', $firstContactId)->value('canonical_identity_id'))
        ->toBe($firstIdentity)
        ->and(IdentityPhone::query()->where('phone_e164', '+6281234567896')->count())->toBe(1);

    $tenant->update(['admin_contacts' => [
        ['contact_id' => $firstContactId, 'name' => 'Admin A', 'number' => '+6281234567896'],
    ]]);

    expect(DB::table('tenant_admin_contact_phones')->where('contact_id', $secondContactId)->value('removed_at'))->not->toBeNull()
        ->and(IdentityPhone::query()->where('phone_e164', '+6281234567897')->value('claim_status'))->toBe(PhoneClaimStatus::Active);
});

it('blocks changing unmapped legacy admin contacts until the approved backfill', function (): void {
    config(['phone_registry.writes_enabled' => false]);
    $tenant = Tenant::factory()->create([
        'phone' => null,
        'admin_contacts' => [['name' => 'Legacy admin', 'number' => '+33612345682']],
    ]);
    config(['phone_registry.writes_enabled' => true]);

    expect(fn () => $tenant->update(['admin_contacts' => [[
        'contact_id' => (string) Str::uuid(),
        'name' => 'Legacy admin',
        'number' => '+33612345682',
    ]]]))->toThrow(ValidationException::class);

    expect($tenant->fresh()->admin_contacts)->toBe([['name' => 'Legacy admin', 'number' => '+33612345682']])
        ->and(DB::table('tenant_admin_contact_phones')->count())->toBe(0);
});

it('rejects an admin contact phone shared with the tenant organization', function (): void {
    $tenant = Tenant::factory()->create(['phone' => null]);
    $tenant->admin_contacts = [[
        'contact_id' => (string) Str::uuid(),
        'name' => 'Admin',
        'number' => '+6281234567898',
    ]];
    $tenant->phone = '+6281234567898';

    expect(fn () => $tenant->save())->toThrow(ValidationException::class);

    expect($tenant->fresh()->phone)->toBeNull()
        ->and(CanonicalIdentity::query()->count())->toBe(0);
});

it('fails closed when a legacy phone owner has no backfill identity', function (): void {
    config(['phone_registry.writes_enabled' => false]);
    $student = Student::factory()->create(['phone' => 'legacy local phone']);
    config(['phone_registry.writes_enabled' => true]);

    expect(fn () => $student->update(['phone' => '+6281234567899']))
        ->toThrow(ValidationException::class);

    expect($student->fresh()->phone)->toBe('legacy local phone')
        ->and(CanonicalIdentity::query()->count())->toBe(0);
});

it('leaves writes and stored values unchanged while the feature guard is off', function (): void {
    config(['phone_registry.writes_enabled' => false]);
    $student = Student::factory()->create(['phone' => '0812 0000 0001']);

    expect($student->canonical_identity_id)->toBeNull()
        ->and(IdentityPhone::query()->count())->toBe(0)
        ->and($student->fresh()->phone)->toBe('0812 0000 0001');
});

it('reports the tenant and its admin contact as different owners in the conflict audit', function (): void {
    config(['phone_registry.writes_enabled' => false]);
    Tenant::factory()->create([
        'phone' => '+6281234567810',
        'admin_contacts' => [
            ['contact_id' => (string) Str::uuid(), 'name' => 'Admin', 'number' => '+6281234567810'],
        ],
    ]);

    $audit = app(PhoneConflictAudit::class)->audit(
        app(PhoneConflictAuditSourceReader::class)->read(),
    );

    expect($audit['confirmed_identity_mirror_groups'])->toBe(0)
        ->and($audit['collision_groups'])->toHaveCount(1)
        ->and($audit['collision_groups'][0]['classification'])->toBe('POSSIBLE_CONFLICT');
});

it('only assigns a new contact id when registry writes are enabled', function (): void {
    $normalizeContacts = new ReflectionMethod(TenantProfile::class, 'normalizeAdminContacts');
    $contact = ['name' => 'New admin', 'number' => '+33612345684'];

    config(['phone_registry.writes_enabled' => false]);
    $legacyShape = $normalizeContacts->invoke(app(TenantProfile::class), [$contact]);
    config(['phone_registry.writes_enabled' => true]);
    $registryShape = $normalizeContacts->invoke(app(TenantProfile::class), [$contact]);

    expect($legacyShape[0])->toBe($contact)
        ->and(Str::isUuid($registryShape[0]['contact_id']))->toBeTrue()
        ->and($registryShape[0]['name'])->toBe('New admin');
});
