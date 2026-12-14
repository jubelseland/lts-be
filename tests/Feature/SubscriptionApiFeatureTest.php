<?php

use App\Enums\SubscriptionFeature;
use App\Models\Employee;
use App\Models\Role;
use App\Models\SubscriptionPlan;
use App\Models\Tenant;
use App\Models\TenantSubscription;
use App\Models\User;
use Illuminate\Testing\TestResponse;

beforeEach(function (): void {
    $this->seed();
    $this->tenant = Tenant::query()->where('slug', 'development')->firstOrFail();
});

/** Subscribe the development SSB to a plan with every module except the given one. */
function planWithout(Tenant $tenant, ?SubscriptionFeature $missing): void
{
    enableSubscriptionBilling();
    $features = array_values(array_diff(array_column(SubscriptionFeature::cases(), 'value'), [$missing?->value]));
    $plan = SubscriptionPlan::factory()->create(['features' => $features]);
    TenantSubscription::factory()->for($plan, 'plan')->create(['tenant_id' => $tenant->id]);
}

function featureUser(Tenant $tenant, string $kind): User
{
    if ($kind === 'siswa') {
        return User::factory()->asStudent()->create(['tenant_id' => $tenant->id]);
    }

    if ($kind === 'pelatih') {
        return User::factory()->asCoach()->create(['tenant_id' => $tenant->id]);
    }

    $user = User::factory()->create(['tenant_id' => $tenant->id]);
    Employee::factory()->create(['tenant_id' => $tenant->id, 'user_id' => $user->id]);
    $role = Role::query()->where('tenant_id', $tenant->id)->where('code', 'admin')->firstOrFail();
    $user->roles()->sync([$role->getKey()]);

    return $user;
}

function featureRequest(mixed $test, User $user, string $path): TestResponse
{
    app('auth')->forgetGuards();

    return $test->withToken($user->createToken('feature-test')->plainTextToken)->getJson('/api/v1/pwa/' . $path);
}

dataset('gated endpoints', [
    'rapor siswa' => ['siswa', 'student/reports', SubscriptionFeature::Achievement],
    'prestasi siswa' => ['siswa', 'student/achievements', SubscriptionFeature::Achievement],
    'turnamen siswa' => ['siswa', 'student/tournaments', SubscriptionFeature::Tournament],
    'cedera siswa' => ['siswa', 'student/injuries', SubscriptionFeature::Health],
    'sesi siswa' => ['siswa', 'student/sessions', SubscriptionFeature::Training],
    'absensi siswa' => ['siswa', 'student/attendance', SubscriptionFeature::Training],
    'izin siswa' => ['siswa', 'student/leaves', SubscriptionFeature::PersonnelAttendance],
    'tagihan siswa' => ['siswa', 'student/bills', SubscriptionFeature::StudentBilling],
    'riwayat bayar' => ['siswa', 'student/payment-history', SubscriptionFeature::StudentBilling],
    'pengumuman' => ['siswa', 'announcements', SubscriptionFeature::Announcement],
    'banner' => ['siswa', 'home/banners', SubscriptionFeature::PublicContent],
    'toko' => ['siswa', 'marketplace/products', SubscriptionFeature::Marketplace],
    'sesi pelatih' => ['pelatih', 'coach/sessions', SubscriptionFeature::Training],
    'absensi pelatih' => ['pelatih', 'coach/attendance', SubscriptionFeature::PersonnelAttendance],
    'cedera pelatih' => ['pelatih', 'coach/injuries', SubscriptionFeature::Health],
    'izin ke pelatih' => ['pelatih', 'coach/student-leaves', SubscriptionFeature::PersonnelAttendance],
    'turnamen pelatih' => ['pelatih', 'coach/tournaments', SubscriptionFeature::Tournament],
    'sesi official' => ['official', 'employee/sessions', SubscriptionFeature::Training],
    'absensi official' => ['official', 'employee/attendance', SubscriptionFeature::PersonnelAttendance],
    'izin official' => ['official', 'employee/leaves', SubscriptionFeature::PersonnelAttendance],
    'cedera official' => ['official', 'employee/injuries', SubscriptionFeature::Health],
]);

it('refuses an endpoint whose module the plan does not include', function (string $kind, string $path, SubscriptionFeature $feature): void {
    planWithout($this->tenant, $feature);

    featureRequest($this, featureUser($this->tenant, $kind), $path)
        ->assertForbidden()
        ->assertJsonPath('error_code', 'FEATURE_NOT_IN_PLAN')
        ->assertJsonPath('message', 'Fitur ini tidak termasuk dalam paket SSB Anda.');
})->with('gated endpoints');

it('serves the endpoint when the plan includes the module', function (string $kind, string $path): void {
    planWithout($this->tenant, null);

    featureRequest($this, featureUser($this->tenant, $kind), $path)->assertOk();
})->with('gated endpoints');

it('serves every endpoint to an SSB without a subscription', function (string $kind, string $path): void {
    enableSubscriptionBilling();

    featureRequest($this, featureUser($this->tenant, $kind), $path)->assertOk();
})->with('gated endpoints');

it('lets a coach check in on Basic, because opening student attendance needs it', function (): void {
    planWithout($this->tenant, SubscriptionFeature::PersonnelAttendance);
    app('auth')->forgetGuards();

    $this->withToken(featureUser($this->tenant, 'pelatih')->createToken('feature-test')->plainTextToken)
        ->postJson('/api/v1/pwa/coach/sessions/' . str()->uuid() . '/check-in')
        ->assertNotFound();
});
