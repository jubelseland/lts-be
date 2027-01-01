<?php

use App\Enums\CmsPublicationStatus;
use App\Filament\App\Widgets\SsbOperationsSnapshot;
use App\Jobs\DispatchNotificationPushes;
use App\Jobs\SendNotificationPush;
use App\Models\Notification;
use App\Models\Permission;
use App\Models\Role;
use App\Models\Student;
use App\Models\Tenant;
use App\Models\TenantCmsProfile;
use App\Models\User;
use App\Models\UserPushToken;
use App\Queries\TenantDashboardQuery;
use App\Services\TenantSsbPageData;
use Filament\Facades\Filament;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;

function createOpenStudentRegistrationTenant(): Tenant
{
    config(['phone_registry.writes_enabled' => true]);

    $tenant = Tenant::factory()->create([
        'name' => 'SSB Tunas Cakrawala Bandung',
        'slug' => 'development-alt',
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

test('SSB page top navigation links to the platform menus', function (): void {
    $tenant = createOpenStudentRegistrationTenant();

    $this->get(route('ssb.detail', ['slug' => $tenant->slug]))
        ->assertOk()
        ->assertSee('href="' . route('home') . '"', false)
        ->assertSee('href="' . route('tenant-applications.create') . '"', false)
        ->assertSee('href="' . route('public.competitions.index') . '"', false)
        ->assertSee('href="' . route('public.matches.index') . '"', false)
        ->assertSee('href="' . route('news.index') . '"', false)
        ->assertSee('href="' . url('/app/login') . '"', false);
});

test('public student registration page shows the LTS and tenant logos', function (): void {
    Storage::fake('s3');
    $tenant = createOpenStudentRegistrationTenant();

    $this->get(route('ssb.registration.create', ['slug' => $tenant->slug]))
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

    $this->post(route('ssb.registration.store', ['slug' => $tenant->slug]), [
        'name' => 'Calon Pemain Pertama',
        'birth_date' => '2015-05-01',
        'gender' => 'male',
        'nisn' => '0098765401',
        'origin_school' => 'SDN 01 Tangerang',
        'guardian_name' => 'Orang Tua Pertama',
        'guardian_relation' => 'father',
        'guardian_phone' => '081234567890',
        'email' => 'calon.pertama@example.test',
        'password' => 'secure-student-password',
        'password_confirmation' => 'secure-student-password',
        'consent' => '1',
    ])->assertRedirect(route('ssb.registration.success', ['slug' => $tenant->slug]));

    $this->get(route('ssb.registration.create', ['slug' => $tenant->slug]))
        ->assertNotFound();
    $this->get(route('ssb.detail', ['slug' => $tenant->slug]))
        ->assertOk()
        ->assertSee('Kuota pendaftaran penuh')
        ->assertDontSee('Daftar Akademi');

    $this->post(route('ssb.registration.store', ['slug' => $tenant->slug]), [
        'name' => 'Calon Pemain Kedua',
        'birth_date' => '2015-05-01',
        'gender' => 'male',
        'nisn' => '0098765402',
        'origin_school' => 'SDN 01 Tangerang',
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

    $this->post(route('ssb.registration.store', ['slug' => $tenant->slug]), [
        'name' => 'Calon Pemain Development',
        'birth_date' => '2015-05-01',
        'gender' => 'male',
        'nisn' => ' 2324.10.001 ',
        'origin_school' => '  SDN   02 Tangerang ',
        'guardian_name' => 'Orang Tua Development',
        'guardian_relation' => 'father',
        'guardian_phone' => '081234567890',
        'email' => 'calon.pemain@example.test',
        'password' => 'secure-student-password',
        'password_confirmation' => 'secure-student-password',
        'consent' => '1',
    ])->assertRedirect(route('ssb.registration.success', ['slug' => $tenant->slug]));

    $student = Student::query()->where('tenant_id', $tenant->getKey())->where('name', 'Calon Pemain Development')->firstOrFail();
    $user = User::query()->findOrFail($student->user_id);

    expect($student->registration_status)->toBe('submitted')
        ->and($student->nisn)->toBe('2324.10.001')
        ->and($student->origin_school)->toBe('SDN 02 Tangerang')
        ->and($student->player_status)->toBe('pending')
        ->and($student->phone)->toBeNull()
        ->and($student->user_id)->toBe($user->getKey())
        ->and($user->email)->toBeNull()
        ->and($user->is_active)->toBeFalse()
        ->and($user->username)->toMatch('/^calon_development\d{5}$/')
        ->and(Hash::check('010515', $user->password))->toBeTrue()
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

    $this->get(route('ssb.detail', ['slug' => $tenant->slug]))
        ->assertOk()
        ->assertSee('Daftar Akademi')
        ->assertSee('M5 12h14m-6-6 6 6-6 6', false);
});

/**
 * @param  array<string, mixed>  $overrides
 * @return array<string, mixed>
 */
function validStudentRegistrationPayload(array $overrides = []): array
{
    return array_merge([
        'name' => 'Calon Pemain Valid',
        'birth_date' => '2015-05-01',
        'gender' => 'male',
        'nisn' => '0098765432',
        'origin_school' => 'SDN 01 Tangerang',
        'guardian_name' => 'Orang Tua Valid',
        'guardian_relation' => 'father',
        'guardian_phone' => '081234567890',
        'email' => 'Orang.Tua@Example.test',
        'consent' => '1',
    ], $overrides);
}

test('student registration rejects invalid input per field with indonesian messages', function (string $field, mixed $value, string $message): void {
    $tenant = createOpenStudentRegistrationTenant();
    $url = route('ssb.registration.store', ['slug' => $tenant->slug]);

    $this->from(route('ssb.registration.create', ['slug' => $tenant->slug]))
        ->post($url, validStudentRegistrationPayload([$field => $value]))
        ->assertRedirect(route('ssb.registration.create', ['slug' => $tenant->slug]))
        ->assertSessionHasErrors([$field => $message]);

    expect(Student::query()->where('tenant_id', $tenant->getKey())->count())->toBe(0);
})->with([
    'name empty' => ['name', '', 'Nama calon siswa wajib diisi.'],
    'name too short' => ['name', 'Al', 'Nama calon siswa minimal 3 karakter.'],
    'name with digits' => ['name', 'Budi 123', 'Nama calon siswa hanya boleh berisi huruf, spasi, titik, apostrof, dan tanda hubung.'],
    'birth date today' => ['birth_date', now()->toDateString(), 'Tanggal lahir harus sebelum hari ini.'],
    'birth date future' => ['birth_date', '2999-01-01', 'Tanggal lahir harus sebelum hari ini.'],
    'birth date too old' => ['birth_date', '1900-01-01', 'Tanggal lahir terlalu lampau. Periksa kembali tanggal lahir calon siswa.'],
    'birth date wrong format' => ['birth_date', '01/05/2015', 'Tanggal lahir tidak valid. Pilih tanggal dari kalender.'],
    'gender unknown' => ['gender', 'other', 'Jenis kelamin yang dipilih tidak tersedia.'],
    'nisn empty' => ['nisn', '', 'NIS/NISN wajib diisi.'],
    'nisn with letters' => ['nisn', '00987A', 'NIS/NISN hanya boleh berisi angka, boleh dipisah titik, garis miring, atau tanda hubung.'],
    'nisn trailing separator' => ['nisn', '2324.', 'NIS/NISN hanya boleh berisi angka, boleh dipisah titik, garis miring, atau tanda hubung.'],
    'nisn too long' => ['nisn', str_repeat('1', 33), 'NIS/NISN maksimal 32 karakter.'],
    'origin school empty' => ['origin_school', '', 'Nama sekolah asal wajib diisi.'],
    'origin school too short' => ['origin_school', 'SD', 'Nama sekolah asal minimal 3 karakter.'],
    'guardian name digits' => ['guardian_name', '12345', 'Nama orang tua atau wali hanya boleh berisi huruf, spasi, titik, apostrof, dan tanda hubung.'],
    'relation unknown' => ['guardian_relation', 'uncle', 'Hubungan yang dipilih tidak tersedia.'],
    'phone empty' => ['guardian_phone', '', 'Nomor WhatsApp orang tua atau wali wajib diisi.'],
    'phone letters' => ['guardian_phone', '08abc', 'Nomor WhatsApp hanya boleh berisi angka (contoh: 081234567890 atau +6281234567890).'],
    'phone too short' => ['guardian_phone', '0812', 'Format nomor WhatsApp tidak valid. Masukkan nomor aktif yang benar (contoh: 081234567890 atau +6281234567890).'],
    'email malformed' => ['email', 'bukan-email', 'Format email tidak valid. Contoh: nama@gmail.com.'],
    'consent missing' => ['consent', null, 'Persetujuan orang tua atau wali wajib diberikan untuk melanjutkan.'],
]);

test('student registration normalizes the guardian phone and email', function (): void {
    $tenant = createOpenStudentRegistrationTenant();

    $this->post(route('ssb.registration.store', ['slug' => $tenant->slug]), validStudentRegistrationPayload([
        'name' => '  Calon   Pemain  Valid ',
        'guardian_phone' => '0812-3456-7890',
    ]))->assertRedirect(route('ssb.registration.success', ['slug' => $tenant->slug]));

    $student = Student::query()->where('tenant_id', $tenant->getKey())->firstOrFail();
    $guardian = $student->guardians()->firstOrFail();

    expect($student->name)->toBe('Calon Pemain Valid')
        ->and($guardian->phone)->toBe('+6281234567890')
        ->and($guardian->email)->toBe('orang.tua@example.test');
});

test('student registration rejects the same student registered twice but allows a different student', function (): void {
    $tenant = createOpenStudentRegistrationTenant();
    $url = route('ssb.registration.store', ['slug' => $tenant->slug]);

    $this->post($url, validStudentRegistrationPayload())
        ->assertRedirect(route('ssb.registration.success', ['slug' => $tenant->slug]));

    $this->post($url, validStudentRegistrationPayload(['name' => 'calon pemain valid', 'nisn' => '0098765439']))
        ->assertSessionHasErrors(['name' => 'Calon siswa dengan nama dan tanggal lahir yang sama sudah terdaftar di akademi ini.']);

    $this->post($url, validStudentRegistrationPayload(['name' => 'Adik Pemain Valid', 'guardian_phone' => '081234567899', 'nisn' => '0098765433']))
        ->assertRedirect(route('ssb.registration.success', ['slug' => $tenant->slug]));

    expect(Student::query()->where('tenant_id', $tenant->getKey())->count())->toBe(2);
});

test('student registration rejects a NIS/NISN already used by another student of the academy', function (): void {
    $tenant = createOpenStudentRegistrationTenant();
    $url = route('ssb.registration.store', ['slug' => $tenant->slug]);

    $this->post($url, validStudentRegistrationPayload())
        ->assertRedirect(route('ssb.registration.success', ['slug' => $tenant->slug]));

    $this->post($url, validStudentRegistrationPayload(['name' => 'Adik Pemain Valid', 'guardian_phone' => '081234567899']))
        ->assertSessionHasErrors(['nisn' => 'NIS/NISN ini sudah terdaftar di akademi ini. Periksa kembali atau hubungi akademi.']);

    expect(Student::query()->where('tenant_id', $tenant->getKey())->count())->toBe(1);
});

test('student registration page asks for the NIS/NISN and origin school as required fields', function (): void {
    $tenant = createOpenStudentRegistrationTenant();

    $this->get(route('ssb.registration.create', ['slug' => $tenant->slug]))
        ->assertOk()
        ->assertSeeInOrder(['NIS/NISN', 'Nama sekolah asal'])
        ->assertSee('name="nisn"', false)
        ->assertSee('name="origin_school"', false);
});

test('student registration form keeps old input and flags invalid fields after a validation error', function (): void {
    $tenant = createOpenStudentRegistrationTenant();
    $formUrl = route('ssb.registration.create', ['slug' => $tenant->slug]);

    $this->from($formUrl)
        ->post(route('ssb.registration.store', ['slug' => $tenant->slug]), validStudentRegistrationPayload([
            'guardian_phone' => '08abc',
            'address' => 'Jl. Merdeka No. 1',
        ]))
        ->assertRedirect($formUrl);

    $this->get($formUrl)
        ->assertOk()
        ->assertSee('value="Calon Pemain Valid"', false)
        ->assertSee('Jl. Merdeka No. 1')
        ->assertSee('value="08abc"', false)
        ->assertSee('id="guardian_phone-error"', false)
        ->assertSee('border-red-500', false);
});

test('student registration page tells that the academy confirms via whatsapp', function (): void {
    $tenant = createOpenStudentRegistrationTenant();

    $this->get(route('ssb.registration.create', ['slug' => $tenant->slug]))
        ->assertOk()
        ->assertSee('melalui WhatsApp ke nomor ini');
});

test('student registration success page shows the whatsapp number the academy will contact', function (): void {
    $tenant = createOpenStudentRegistrationTenant();

    $this->followingRedirects()
        ->post(route('ssb.registration.store', ['slug' => $tenant->slug]), validStudentRegistrationPayload([
            'guardian_phone' => '081234567890',
        ]))
        ->assertOk()
        ->assertSee('Konfirmasi lewat WhatsApp')
        ->assertSee('akan mengonfirmasi pendaftaran ini melalui WhatsApp')
        ->assertSee('+6281234567890');
});

test('student registration reports a phone number already claimed by another identity on the phone field', function (): void {
    $tenant = createOpenStudentRegistrationTenant();
    $url = route('ssb.registration.store', ['slug' => $tenant->slug]);

    $this->post($url, validStudentRegistrationPayload())
        ->assertRedirect(route('ssb.registration.success', ['slug' => $tenant->slug]));

    $this->post($url, validStudentRegistrationPayload(['name' => 'Adik Pemain Valid', 'nisn' => '0098765433']))
        ->assertSessionHasErrors('guardian_phone');

    expect(Student::query()->where('tenant_id', $tenant->getKey())->count())->toBe(1);
});

test('a public registration reaches the admin devices as a push', function (): void {
    config()->set('services.firebase.enabled', true);
    Queue::fake();
    $tenant = createOpenStudentRegistrationTenant();
    $admin = subscriptionAdmin($tenant->getKey());
    $device = UserPushToken::factory()->create(['tenant_id' => $tenant->getKey(), 'user_id' => $admin->getKey(), 'is_active' => true]);

    $this->post(route('ssb.registration.store', ['slug' => $tenant->slug]), validStudentRegistrationPayload())
        ->assertRedirect(route('ssb.registration.success', ['slug' => $tenant->slug]));

    $notification = Notification::query()->where('user_id', $admin->getKey())->where('type', 'student_registration_submitted')->firstOrFail();

    Queue::assertPushed(DispatchNotificationPushes::class, fn (DispatchNotificationPushes $job): bool => $job->notificationId === $notification->getKey());

    (new DispatchNotificationPushes($notification->getKey()))->handle();

    Queue::assertPushed(
        SendNotificationPush::class,
        fn (SendNotificationPush $job): bool => $job->notificationId === $notification->getKey() && $job->registrationId === $device->getKey(),
    );
    expect($notification->source_id)->toBe((string) Student::query()->where('tenant_id', $tenant->getKey())->value('id'));
});

test('a public registration also reaches staff who may review registrations but not unrelated staff', function (): void {
    $tenant = createOpenStudentRegistrationTenant();
    $admin = subscriptionAdmin($tenant->getKey());
    $reviewerRole = Role::factory()->create(['tenant_id' => $tenant->getKey(), 'code' => 'registrar', 'is_system' => false]);
    $reviewerRole->permissions()->attach(Permission::factory()->create(['code' => 'student.registration.review'])->getKey());
    $reviewer = User::factory()->create(['tenant_id' => $tenant->getKey()]);
    $reviewer->roles()->attach($reviewerRole->getKey());
    $otherRole = Role::factory()->create(['tenant_id' => $tenant->getKey(), 'code' => 'cashier', 'is_system' => false]);
    $other = User::factory()->create(['tenant_id' => $tenant->getKey()]);
    $other->roles()->attach($otherRole->getKey());

    $this->post(route('ssb.registration.store', ['slug' => $tenant->slug]), validStudentRegistrationPayload())
        ->assertRedirect(route('ssb.registration.success', ['slug' => $tenant->slug]));

    foreach ([[$admin, 1], [$reviewer, 1], [$other, 0]] as [$user, $expected]) {
        expect(Notification::query()->where('user_id', $user->getKey())->where('type', 'student_registration_submitted')->count())->toBe($expected);
    }
});
