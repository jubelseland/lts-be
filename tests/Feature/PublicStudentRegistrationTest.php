<?php

use App\Models\Notification;
use App\Enums\CmsPublicationStatus;
use App\Filament\App\Widgets\SsbOperationsSnapshot;
use App\Models\Role;
use App\Models\Student;
use App\Models\Tenant;
use App\Models\TenantCmsProfile;
use App\Models\User;
use App\Queries\TenantDashboardQuery;
use App\Services\TenantSsbPageData;
use Filament\Facades\Filament;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;

function createOpenStudentRegistrationTenant(): Tenant
{
    config(['phone_registry.writes_enabled' => true]);

    $tenant = Tenant::factory()->create([
        'name' => 'SSB Tunas Cakrawala Bandung',
        'slug' => 'development-alt',
        'subdomain' => 'development-alt',
        'logo_path' => 'tenants/logos/development-alt.webp',
    ]);

    TenantCmsProfile::query()->create([
        'tenant_id' => $tenant->getKey(),
        'registration_open' => true,
        'registration_quota' => 20,
        'status' => CmsPublicationStatus::Published,
        'published_at' => now(),
    ]);

    Role::factory()->create([
        'tenant_id' => $tenant->getKey(),
        'code' => 'siswa',
        'name' => 'Siswa',
        'is_system' => true,
    ]);

    return $tenant;
}

test('tenant portal top navigation directs platform menus to the base domain', function (): void {
    $tenant = createOpenStudentRegistrationTenant();

    $this->get('http://' . $tenant->subdomain . '.liga-top-skor.test/')
        ->assertOk()
        ->assertSee('href="http://liga-top-skor.test/"', false)
        ->assertSee('href="http://liga-top-skor.test/gabung-ssb"', false)
        ->assertSee('href="http://liga-top-skor.test/competitions"', false)
        ->assertSee('href="http://liga-top-skor.test/matches"', false)
        ->assertSee('href="http://liga-top-skor.test/news"', false)
        ->assertSee('href="http://liga-top-skor.test/app/login"', false)
        ->assertDontSee('href="http://' . $tenant->subdomain . '.liga-top-skor.test/gabung-ssb"', false);
});

test('public student registration page shows the LTS and tenant logos', function (): void {
    Storage::fake('s3');
    $tenant = createOpenStudentRegistrationTenant();

    $this->get(route('tenant-portal.registration.create', ['subdomain' => $tenant->subdomain]))
        ->assertOk()
        ->assertSee('images/landing/logo-lts.png')
        ->assertSee('/tenants/logos/development-alt.webp')
        ->assertSee('alt="Logo ' . $tenant->name . '"', false)
        ->assertSee('Pendaftaran siswa');
});

test('public registration quota counts landing applicants instead of active students', function (): void {
    $tenant = createOpenStudentRegistrationTenant();

    Student::factory()->count(2)->create([
        'tenant_id' => $tenant->getKey(),
        'registration_status' => 'accepted',
        'player_status' => 'active',
    ]);
    Student::factory()->create([
        'tenant_id' => $tenant->getKey(),
        'registration_consent_at' => now(),
        'registration_status' => 'submitted',
        'player_status' => 'pending',
    ]);

    $registration = app(TenantSsbPageData::class)->build($tenant, $tenant->cmsProfile)['registration'];
    $user = User::factory()->create([
        'tenant_id' => $tenant->getKey(),
    ]);
    $dashboard = app(TenantDashboardQuery::class)->for($user);

    Filament::setCurrentPanel(Filament::getPanel('ssb'));

    Livewire::actingAs($user)
        ->test(SsbOperationsSnapshot::class)
        ->assertSee('Ringkasan kuota akademi')
        ->assertSee('Sisa slot pendaftaran')
        ->assertSee('Dari total 20 slot');

    expect($registration['quota_total'])->toBe(20)
        ->and($registration['quota_filled'])->toBe(1)
        ->and($registration['quota_available'])->toBe('Sisa 19 Slot')
        ->and($dashboard['registrationQuota'])->toMatchArray([
            'total' => 20,
            'applicants' => 1,
            'remaining' => 19,
        ]);
});

test('public registration closes when its configured quota is full', function (): void {
    $tenant = createOpenStudentRegistrationTenant();
    $tenant->cmsProfile->update(['registration_quota' => 1]);
    $admin = subscriptionAdmin($tenant->getKey());

    $this->post(route('tenant-portal.registration.store', ['subdomain' => $tenant->subdomain]), [
        'name' => 'Calon Pemain Pertama',
        'birth_date' => '2015-05-01',
        'gender' => 'male',
        'guardian_name' => 'Orang Tua Pertama',
        'guardian_relation' => 'father',
        'guardian_phone' => '081234567890',
        'email' => 'calon.pertama@example.test',
        'password' => 'secure-student-password',
        'password_confirmation' => 'secure-student-password',
        'consent' => '1',
    ])->assertRedirect(route('tenant-portal.registration.success', ['subdomain' => $tenant->subdomain]));

    $this->get(route('tenant-portal.registration.create', ['subdomain' => $tenant->subdomain]))
        ->assertNotFound();
    $this->get(route('tenant-portal.show', ['subdomain' => $tenant->subdomain]))
        ->assertOk()
        ->assertSee('Kuota pendaftaran penuh')
        ->assertDontSee('Daftar Akademi');

    $this->post(route('tenant-portal.registration.store', ['subdomain' => $tenant->subdomain]), [
        'name' => 'Calon Pemain Kedua',
        'birth_date' => '2015-05-01',
        'gender' => 'male',
        'guardian_name' => 'Orang Tua Kedua',
        'guardian_relation' => 'father',
        'guardian_phone' => '081234567891',
        'email' => 'calon.kedua@example.test',
        'password' => 'secure-student-password',
        'password_confirmation' => 'secure-student-password',
        'consent' => '1',
    ])->assertNotFound();

    expect(Student::query()->where('tenant_id', $tenant->getKey())->whereNotNull('registration_consent_at')->count())->toBe(1)
        ->and(Notification::query()->where('user_id', $admin->id)->where('type', 'student_registration_submitted')->count())->toBe(1);
});

test('public student registration creates a pending student and inactive account', function (): void {
    $tenant = createOpenStudentRegistrationTenant();

    $this->post(route('tenant-portal.registration.store', ['subdomain' => $tenant->subdomain]), [
        'name' => 'Calon Pemain Development',
        'birth_date' => '2015-05-01',
        'gender' => 'male',
        'guardian_name' => 'Orang Tua Development',
        'guardian_relation' => 'father',
        'guardian_phone' => '081234567890',
        'email' => 'calon.pemain@example.test',
        'password' => 'secure-student-password',
        'password_confirmation' => 'secure-student-password',
        'consent' => '1',
    ])->assertRedirect(route('tenant-portal.registration.success', ['subdomain' => $tenant->subdomain]));

    $student = Student::query()->where('tenant_id', $tenant->getKey())->where('name', 'Calon Pemain Development')->firstOrFail();
    $user = User::query()->findOrFail($student->user_id);

    expect($student->registration_status)->toBe('submitted')
        ->and($student->player_status)->toBe('pending')
        ->and($student->phone)->toBeNull()
        ->and($student->user_id)->toBe($user->getKey())
        ->and($user->email)->toBeNull()
        ->and($user->is_active)->toBeFalse()
        ->and($user->roles()->where('code', 'siswa')->exists())->toBeTrue();

    $this->assertDatabaseHas('student_guardians', [
        'tenant_id' => $tenant->getKey(),
        'student_id' => $student->getKey(),
        'name' => 'Orang Tua Development',
        'is_primary_contact' => true,
    ]);
});

test('SSB detail page renders the registration button with a right-facing arrow', function (): void {
    $tenant = createOpenStudentRegistrationTenant();

    $this->get(route('tenant-portal.show', ['subdomain' => $tenant->subdomain]))
        ->assertOk()
        ->assertSee('Daftar Akademi')
        ->assertSee('M5 12h14m-6-6 6 6-6 6', false);
});
