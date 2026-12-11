<?php

use App\Enums\CmsPublicationStatus;
use App\Models\Employee;
use App\Models\FinanceBill;
use App\Models\PlatformQris;
use App\Models\Role;
use App\Models\Tenant;
use App\Models\TenantCmsProfile;
use App\Models\TenantSubscription;
use App\Models\User;
use App\Services\TenantCompetitionRegistrationService;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Illuminate\Validation\ValidationException;

beforeEach(function (): void {
    $this->seed();
    Storage::fake('s3');
    enableSubscriptionBilling();
    $this->tenant = Tenant::query()->where('slug', 'development')->firstOrFail();
    TenantSubscription::factory()->create([
        'tenant_id' => $this->tenant->id,
        'period_starts_on' => '2020-01-01',
        'active_until' => '2020-01-31',
    ]);
});

function lockedUser(Tenant $tenant, string $kind): User
{
    if ($kind === 'siswa') {
        return User::factory()->asStudent()->create(['tenant_id' => $tenant->id]);
    }

    if ($kind === 'pelatih') {
        return User::factory()->asCoach()->create(['tenant_id' => $tenant->id]);
    }

    $user = User::factory()->create(['tenant_id' => $tenant->id]);
    Employee::factory()->create(['tenant_id' => $tenant->id, 'user_id' => $user->id]);
    $role = Role::query()->create(['tenant_id' => $tenant->id, 'code' => 'official-uji', 'name' => 'Official', 'is_system' => false]);
    $user->roles()->sync([$role->getKey()]);

    return $user;
}

function pwaRequest(mixed $test, User $user, string $method, string $path, array $data = []): TestResponse
{
    app('auth')->forgetGuards();

    return $test->withToken($user->createToken('lock-test')->plainTextToken)->json($method, '/api/v1/' . $path, $data);
}

it('keeps profile, notifications and bills open to a student', function (string $path): void {
    pwaRequest($this, lockedUser($this->tenant, 'siswa'), 'GET', $path)->assertOk();
})->with([
    'pwa/me',
    'auth/me',
    'pwa/student/me',
    'pwa/student/bills',
    'pwa/student/bills/summary',
    'pwa/student/payment-history',
    'pwa/student/payment-methods',
    'pwa/notifications',
    'pwa/notifications/unread-count',
    'pwa/admin-contacts',
]);

it('still accepts a bill payment proof from a student', function (): void {
    PlatformQris::factory()->create();
    $student = lockedUser($this->tenant, 'siswa');
    $bill = FinanceBill::factory()->create([
        'tenant_id' => $this->tenant->id,
        'student_id' => $student->student->id,
        'amount_due' => 500_000,
        'original_amount' => 500_000,
        'status' => 'issued',
    ]);
    app('auth')->forgetGuards();

    $this->withToken($student->createToken('lock-test')->plainTextToken)
        ->post('/api/v1/pwa/student/bills/' . $bill->id . '/payment-proofs', [
            'proof_file' => UploadedFile::fake()->image('bukti.png', 300, 300),
            'paid_at' => now()->subMinute()->toDateTimeString(),
        ], ['Accept' => 'application/json'])
        ->assertCreated();
});

it('locks everything else on the PWA', function (string $kind, string $method, string $path): void {
    pwaRequest($this, lockedUser($this->tenant, $kind), $method, str_replace('{id}', (string) Str::uuid(), $path))
        ->assertForbidden()
        ->assertJsonPath('error_code', 'SUBSCRIPTION_LOCKED')
        ->assertJsonPath('message', 'Layanan SSB sedang dinonaktifkan. Hubungi admin SSB Anda.');
})->with([
    'siswa sesi' => ['siswa', 'GET', 'pwa/student/sessions'],
    'siswa scan absen' => ['siswa', 'POST', 'pwa/student/attendance/scan'],
    'siswa dokumen' => ['siswa', 'GET', 'pwa/student/documents'],
    'siswa toko' => ['siswa', 'GET', 'pwa/marketplace/products'],
    'siswa pengumuman' => ['siswa', 'GET', 'pwa/announcements'],
    'pelatih profil' => ['pelatih', 'GET', 'pwa/coach/me'],
    'pelatih sesi' => ['pelatih', 'GET', 'pwa/coach/sessions'],
    'pelatih check-in' => ['pelatih', 'POST', 'pwa/coach/sessions/{id}/check-in'],
    'pelatih notifikasi' => ['pelatih', 'GET', 'pwa/notifications'],
    'official sesi' => ['official', 'GET', 'pwa/employee/sessions'],
    'official check-in' => ['official', 'POST', 'pwa/employee/attendance/check-in'],
]);

it('lets every role sign in, read its session and sign out', function (string $kind): void {
    $user = lockedUser($this->tenant, $kind);

    $token = $this->postJson('/api/v1/auth/login', ['login' => $user->email, 'password' => 'password'])
        ->assertOk()
        ->json('data.token');

    app('auth')->forgetGuards();
    $this->withToken($token)->getJson('/api/v1/pwa/me')->assertOk();
    app('auth')->forgetGuards();
    $this->withToken($token)->postJson('/api/v1/auth/logout')->assertOk();
})->with(['siswa', 'pelatih', 'official']);

it('opens the PWA again once the subscription is active', function (): void {
    TenantSubscription::query()->where('tenant_id', $this->tenant->id)->update(['active_until' => now()->addMonth()->toDateString()]);

    pwaRequest($this, lockedUser($this->tenant, 'siswa'), 'GET', 'pwa/student/sessions')->assertOk();
});

it('closes new competition registrations', function (): void {
    expect(fn () => app(TenantCompetitionRegistrationService::class)->register($this->tenant, [
        'competition_id' => (string) Str::uuid(),
        'competition_category_id' => (string) Str::uuid(),
        'tournament_team_id' => (string) Str::uuid(),
    ]))->toThrow(ValidationException::class, 'langganan');
});

it('keeps the public SSB page and student registration open', function (): void {
    $this->tenant->update(['subdomain' => 'development']);
    TenantCmsProfile::query()->updateOrCreate(['tenant_id' => $this->tenant->id], [
        'registration_open' => true,
        'registration_quota' => 20,
        'status' => CmsPublicationStatus::Published,
        'published_at' => now(),
    ]);

    $this->get(route('tenant-portal.show', ['subdomain' => 'development']))->assertOk();
    $this->get(route('tenant-portal.registration.create', ['subdomain' => 'development']))->assertOk();
});
