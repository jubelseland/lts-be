<?php

use App\Enums\CmsPublicationStatus;
use App\Enums\OneTimeCodePurpose;
use App\Filament\Lts\Resources\TenantApplications\Pages\ListTenantApplications;
use App\Models\LtsRole;
use App\Models\LtsUser;
use App\Models\PlatformUser;
use App\Models\Role;
use App\Models\Tenant;
use App\Models\TenantApplication;
use App\Models\TenantCmsProfile;
use App\Models\User;
use App\Notifications\OneTimeCodeNotification;
use App\Notifications\TenantAccountReadyNotification;
use App\Notifications\TenantApplicationRejectedNotification;
use App\Services\LtsAuthorizationSynchronizer;
use Database\Seeders\PermissionSeeder;
use Filament\Facades\Filament;
use Illuminate\Contracts\Queue\ShouldBeEncrypted;
use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Livewire\Livewire;

test('landing page links to the SSB partnership application form', function (): void {
    $this->get(route('home'))
        ->assertOk()
        ->assertSee('Mari bergabung sebagai SSB')
        ->assertSee(route('tenant-applications.create'), false);
});

test('submitted SSB application page explains the review and email follow-up', function (): void {
    $this->get(route('tenant-applications.submitted'))
        ->assertOk()
        ->assertSee('Pengajuan Anda sedang ditinjau oleh tim LigaTopSkor.')
        ->assertSee('Jika disetujui, kami akan mengirimkan kabar ke email yang Anda daftarkan.');
});

test('the success page repeats the email the applicant gave', function (): void {
    seedTenantApplicationRegionData();

    $this->followingRedirects()
        ->post(route('tenant-applications.store'), validTenantApplicationPayload())
        ->assertSee('kami akan mengirimkan kabar ke email ini:')
        ->assertSee('budi@garudamuda.example');
});

test('public SSB application can be submitted and is stored as pending review', function (): void {
    seedTenantApplicationRegionData();

    $this->get(route('tenant-applications.create'))
        ->assertOk()
        ->assertSee('Profil SSB')
        ->assertSee('name="slug"', false)
        ->assertDontSee('name="subdomain"', false)
        ->assertSee('name="province_code"', false)
        ->assertSee('name="regency_code"', false)
        ->assertSee('name="district_code"', false)
        ->assertSee('name="village_code"', false)
        ->assertDontSee('name="province"', false)
        ->assertDontSee('name="city"', false)
        ->assertSee('bg-[#F3F4F6]', false)
        ->assertDontSee('Bersama membina sepak bola usia dini');

    $this->post(route('tenant-applications.store'), validTenantApplicationPayload())
        ->assertRedirect(route('tenant-applications.submitted'));

    $this->assertDatabaseHas('tenant_applications', [
        'academy_name' => 'SSB Garuda Muda',
        'contact_name' => 'Budi Santoso',
        'email' => 'budi@garudamuda.example',
        'province' => 'Jawa Barat',
        'city' => 'Kota Bandung',
        'province_code' => '32',
        'regency_code' => '32.73',
        'district_code' => '32.73.07',
        'district' => 'Sukajadi',
        'village_code' => '32.73.07.1001',
        'village' => 'Pasteur',
        'postal_code' => '40161',
        'status' => TenantApplication::STATUS_PENDING,
    ]);

    $this->assertDatabaseCount('tenants', 0);
});

test('public SSB applications require consent and valid contact data', function (): void {
    seedTenantApplicationRegionData();

    $this->from(route('tenant-applications.create'))
        ->post(route('tenant-applications.store'), validTenantApplicationPayload([
            'email' => 'not-an-email',
            'website' => 'javascript://example.test',
            'privacy_consent' => null,
        ]))
        ->assertSessionHasErrors(['email', 'privacy_consent', 'website']);

    $this->assertDatabaseCount('tenant_applications', 0);
});

test('SSB application rejects an email whose domain cannot receive mail when DNS validation is enabled', function (): void {
    seedTenantApplicationRegionData();
    config(['app.validate_email_dns' => true]);

    $this->from(route('tenant-applications.create'))
        ->post(route('tenant-applications.store'), validTenantApplicationPayload([
            'email' => 'budi@domain-tidak-ada.invalid',
        ]))
        ->assertSessionHasErrors(['email' => 'Email tidak valid atau domainnya tidak dapat menerima email. Periksa penulisannya (contoh: nama@gmail.com).']);

    $this->assertDatabaseCount('tenant_applications', 0);
});

test('SSB application address options come from the canonical wilayah library', function (): void {
    seedTenantApplicationRegionData();

    $this->get(route('tenant-applications.create'))
        ->assertOk()
        ->assertSee('value="32"', false)
        ->assertSee('Jawa Barat');

    $this->get(route('tenant-applications.regions', ['level' => 'regencies', 'province_code' => '32']))
        ->assertOk()
        ->assertJsonFragment(['code' => '32.73', 'name' => 'Kota Bandung']);

    $this->get(route('tenant-applications.regions', ['level' => 'districts', 'regency_code' => '32.73']))
        ->assertOk()
        ->assertJsonFragment(['code' => '32.73.07', 'name' => 'Sukajadi']);

    $this->get(route('tenant-applications.regions', ['level' => 'villages', 'district_code' => '32.73.07']))
        ->assertOk()
        ->assertJsonFragment(['code' => '32.73.07.1001', 'name' => 'Pasteur', 'postal_code' => '40161']);
});

test('SSB application rejects a kabupaten or kota outside the selected province', function (): void {
    seedTenantApplicationRegionData();

    $this->from(route('tenant-applications.create'))
        ->post(route('tenant-applications.store'), validTenantApplicationPayload([
            'province_code' => '31',
            'regency_code' => '32.73',
        ]))
        ->assertSessionHasErrors(['regency_code']);

    $this->assertDatabaseCount('tenant_applications', 0);
});

test('a pending SSB request with the same contact email cannot be submitted twice', function (): void {
    seedTenantApplicationRegionData();

    $this->post(route('tenant-applications.store'), validTenantApplicationPayload())
        ->assertRedirect(route('tenant-applications.submitted'));

    $this->from(route('tenant-applications.create'))
        ->post(route('tenant-applications.store'), validTenantApplicationPayload([
            'academy_name' => 'SSB Garuda Muda Kedua',
        ]))
        ->assertSessionHasErrors(['email']);

    $this->assertDatabaseCount('tenant_applications', 1);
});

test('SSB application WhatsApp field blocks text input, validates Indonesian phone format, and enforces database uniqueness', function (): void {
    seedTenantApplicationRegionData();

    $this->get(route('tenant-applications.create'))
        ->assertOk()
        ->assertSee('data-whatsapp-input', false)
        ->assertSee('pattern="^\+?[0-9]{8,16}$"', false);

    // Rejects alphabetic text and malformed/short phone strings
    foreach (['cscssscs', '0812abc3456', '12345'] as $invalidPhone) {
        $this->from(route('tenant-applications.create'))
            ->post(route('tenant-applications.store'), validTenantApplicationPayload([
                'phone' => $invalidPhone,
            ]))
            ->assertSessionHasErrors(['phone']);
    }

    expect(TenantApplication::query()->count())->toBe(0);

    // Existing active SSB tenant phone (stored with hyphens) blocks duplicate registration across format variants
    Tenant::factory()->create([
        'phone' => '0812-9988-7766',
        'status' => 'active',
    ]);

    $this->from(route('tenant-applications.create'))
        ->post(route('tenant-applications.store'), validTenantApplicationPayload([
            'phone' => '+6281299887766',
        ]))
        ->assertSessionHasErrors(['phone']);

    // Rejected application does NOT block re-applying with the same WhatsApp number
    makeTenantApplication([
        'email' => 'rejected@example.test',
        'slug' => 'ssb-ditolak',
        'phone' => '+6281377776666',
        'status' => TenantApplication::STATUS_REJECTED,
    ]);

    // Valid local format normalizes to E.164 when stored
    $this->post(route('tenant-applications.store'), validTenantApplicationPayload([
        'email' => 'baru@garudamuda.example',
        'slug' => 'garuda-baru',
        'phone' => '081377776666',
    ]))->assertRedirect(route('tenant-applications.submitted'));

    $this->assertDatabaseHas('tenant_applications', [
        'slug' => 'garuda-baru',
        'phone' => '+6281377776666',
        'status' => TenantApplication::STATUS_PENDING,
    ]);

    // Duplicate against an existing pending/approved application (08 vs +62) is blocked
    $this->from(route('tenant-applications.create'))
        ->post(route('tenant-applications.store'), validTenantApplicationPayload([
            'email' => 'lain@garudamuda.example',
            'slug' => 'garuda-lain',
            'phone' => '+6281377776666',
        ]))
        ->assertSessionHasErrors(['phone']);
});

test('a failed SSB application submission keeps every entered value, including the region selection', function (): void {
    seedTenantApplicationRegionData();

    $this->from(route('tenant-applications.create'))
        ->followingRedirects()
        ->post(route('tenant-applications.store'), validTenantApplicationPayload([
            'phone' => '12345',
            'address' => 'Jl. Melati No. 7',
        ]))
        ->assertOk()
        ->assertSee('value="SSB Garuda Muda"', false)
        ->assertSee('value="garuda-muda"', false)
        ->assertSee('value="budi@garudamuda.example"', false)
        ->assertSee('Jl. Melati No. 7')
        ->assertSee("provinceCode: '32'", false)
        ->assertSee("regencyCode: '32.73'", false)
        ->assertSee("districtCode: '32.73.07'", false)
        ->assertSee("villageCode: '32.73.07.1001'", false);
});

test('slug availability checks do not exhaust the limit of the application form page', function (): void {
    seedTenantApplicationRegionData();

    foreach (range(1, 40) as $attempt) {
        $this->getJson(route('tenant-applications.slugs.available', ['slug' => 'ssb-uji-' . $attempt]))->assertOk();
    }

    $this->get(route('tenant-applications.create'))->assertOk();
    $this->getJson(route('tenant-applications.regions', ['level' => 'regencies', 'province_code' => '32']))->assertOk();
});

test('only LTS admins can review SSB applications', function (): void {
    $this->get(route('tenant-applications.create'))->assertOk();
    $this->get('/lts/tenant-applications')->assertRedirect();

    $user = tenantApplicationSuperAdmin();

    $this->actingAs($user, 'lts')
        ->get('/lts/tenant-applications')
        ->assertOk()
        ->assertSee('Pendaftaran SSB');

    $competitionAdmin = LtsUser::factory()->create();
    $competitionAdmin->roles()->attach(LtsRole::query()->where('key', 'competition-admin')->value('id'));

    $this->actingAs($competitionAdmin, 'lts')
        ->get('/lts/tenant-applications')
        ->assertRedirect();
});

test('LTS admin can approve and reject applications with a review note', function (): void {
    Notification::fake();
    $user = tenantApplicationSuperAdmin();
    Filament::setCurrentPanel(Filament::getPanel('lts'));

    $approvedData = validTenantApplicationPayload([
        'slug' => 'ssb-garuda-muda',
        'province' => 'Jawa Barat',
        'city' => 'Kota Bandung',
        'status' => TenantApplication::STATUS_PENDING,
    ]);
    unset($approvedData['privacy_consent'], $approvedData['email_verification_token']);
    $approvedData['privacy_consent_at'] = now();
    $approved = TenantApplication::query()->create($approvedData);

    $rejectedData = validTenantApplicationPayload([
        'academy_name' => 'SSB Bintang Utara',
        'slug' => 'bintang-utara',
        'email' => 'contact@bintangutara.example',
        'province' => 'Jawa Barat',
        'city' => 'Kota Bandung',
        'status' => TenantApplication::STATUS_PENDING,
    ]);
    unset($rejectedData['privacy_consent'], $rejectedData['email_verification_token']);
    $rejectedData['privacy_consent_at'] = now();
    $rejected = TenantApplication::query()->create($rejectedData);

    Livewire::actingAs($user, 'lts')
        ->test(ListTenantApplications::class)
        ->assertTableActionVisible('view', $approved)
        ->callTableAction('approve', $approved)
        ->assertNotified();

    expect($approved->fresh()->status)->toBe(TenantApplication::STATUS_APPROVED)
        ->and($approved->fresh()->reviewed_by)->toBe($user->getKey())
        ->and($approved->fresh()->reviewed_at)->not->toBeNull();

    Livewire::actingAs($user, 'lts')
        ->test(ListTenantApplications::class)
        ->callTableAction('reject', $rejected, data: ['review_note' => 'Mohon lengkapi dokumen legalitas akademi.'])
        ->assertNotified();

    expect($rejected->fresh()->status)->toBe(TenantApplication::STATUS_REJECTED)
        ->and($rejected->fresh()->review_note)->toBe('Mohon lengkapi dokumen legalitas akademi.')
        ->and($rejected->fresh()->reviewed_by)->toBe($user->getKey());

    Notification::assertSentOnDemand(
        TenantApplicationRejectedNotification::class,
        fn (TenantApplicationRejectedNotification $notification, array $channels, AnonymousNotifiable $notifiable): bool => $notifiable->routes['mail'] === 'contact@bintangutara.example'
            && $notification->academyName === 'SSB Bintang Utara'
            && $notification->reason === 'Mohon lengkapi dokumen legalitas akademi.',
    );
});

test('approving an SSB application emails the new Super Admin their sign-in details', function (): void {
    Notification::fake();
    $reviewer = tenantApplicationSuperAdmin();
    Filament::setCurrentPanel(Filament::getPanel('lts'));
    $application = makeTenantApplication(['slug' => 'garuda-muda']);

    Livewire::actingAs($reviewer, 'lts')
        ->test(ListTenantApplications::class)
        ->callTableAction('approve', $application, data: [
            'slug' => 'garuda-muda',
            'admin_name' => 'Budi Santoso',
            'admin_email' => 'admin@garudamuda.example',
            'admin_password' => 'KataSandiAwal1',
        ])
        ->assertHasNoTableActionErrors()
        ->assertNotified('Pengajuan SSB disetujui');

    $admin = User::query()->where('email', 'admin@garudamuda.example')->firstOrFail();

    Notification::assertSentTo(
        $admin,
        TenantAccountReadyNotification::class,
        fn (TenantAccountReadyNotification $notification): bool => $notification->loginEmail === 'admin@garudamuda.example'
            && $notification->initialPassword === 'KataSandiAwal1'
            && $notification->adminName === 'Budi Santoso'
            && $notification->loginUrl === route('filament.ssb.auth.login')
            && $notification->publicPageUrl === route('ssb.detail', ['slug' => 'garuda-muda']),
    );
    Notification::assertNotSentTo($admin, TenantApplicationRejectedNotification::class);
});

test('the account email shows the sign-in details and the rejection email shows the reason', function (): void {
    $account = (new TenantAccountReadyNotification(
        academyName: 'SSB Garuda Muda',
        adminName: 'Budi Santoso',
        loginEmail: 'admin@garudamuda.example',
        initialPassword: 'KataSandiAwal1',
        loginUrl: 'https://lts.example/app/login',
        publicPageUrl: 'https://lts.example/ssb/garuda-muda',
    ))->toMail(new AnonymousNotifiable)->render();

    expect((string) $account)
        ->toContain('admin@garudamuda.example')
        ->toContain('KataSandiAwal1')
        ->toContain('https://lts.example/app/login')
        ->toContain('https://lts.example/ssb/garuda-muda');

    $rejection = (new TenantApplicationRejectedNotification(
        academyName: 'SSB Garuda Muda',
        contactName: 'Budi Santoso',
        reason: 'Mohon lengkapi dokumen <legalitas>.',
        applyAgainUrl: 'https://lts.example/gabung-ssb',
    ))->toMail(new AnonymousNotifiable)->render();

    expect((string) $rejection)
        ->toContain('Mohon lengkapi dokumen &lt;legalitas&gt;.')
        ->toContain('https://lts.example/gabung-ssb');
});

test('emails carrying a password or code are encrypted while they wait in the queue', function (): void {
    expect(new TenantAccountReadyNotification('SSB', 'Admin', 'a@example.com', 'secret', 'https://lts.example'))->toBeInstanceOf(ShouldBeEncrypted::class)
        ->and(new OneTimeCodeNotification(OneTimeCodePurpose::PasswordReset, '123456'))->toBeInstanceOf(ShouldBeEncrypted::class);
});

test('approved SSB application can provision one admin account with an initial password', function (): void {
    Notification::fake();
    $this->seed(PermissionSeeder::class);
    $reviewer = tenantApplicationSuperAdmin();
    Filament::setCurrentPanel(Filament::getPanel('lts'));
    $application = makeTenantApplication([
        'slug' => 'garuda-muda',
        'status' => TenantApplication::STATUS_APPROVED,
        'reviewed_by' => $reviewer->getKey(),
        'reviewed_at' => now(),
    ]);

    Livewire::actingAs($reviewer, 'lts')
        ->test(ListTenantApplications::class)
        ->assertTableActionVisible('createAccount', $application)
        ->callTableAction('createAccount', $application, data: [
            'name' => 'Budi Santoso',
            'email' => $application->email,
            'password' => 'KataSandiAwal1',
        ])
        ->assertHasNoFormErrors()
        ->assertNotified('Akun admin SSB berhasil dibuat');

    $tenant = Tenant::query()->where('slug', 'garuda-muda')->firstOrFail();
    $admin = User::query()->where('tenant_id', $tenant->getKey())->where('email', $application->email)->firstOrFail();
    $adminRole = Role::query()->where('tenant_id', $tenant->getKey())->where('code', 'admin')->firstOrFail();

    expect($application->fresh()->tenant_id)->toBe($tenant->getKey())
        ->and($tenant->name)->toBe('SSB Garuda Muda')
        ->and($admin->employee?->full_name)->toBe('Budi Santoso')
        ->and($admin->is_active)->toBeTrue()
        ->and($admin->roles()->whereKey($adminRole->getKey())->exists())->toBeTrue()
        ->and($adminRole->permissions()->count())->toBeGreaterThan(0);

    expect(Hash::check('KataSandiAwal1', $admin->password))->toBeTrue();
    Notification::assertSentTo(
        $admin,
        TenantAccountReadyNotification::class,
        fn (TenantAccountReadyNotification $notification): bool => $notification->initialPassword === 'KataSandiAwal1'
            && $notification->adminName === 'Budi Santoso',
    );

    Livewire::actingAs($reviewer, 'lts')
        ->test(ListTenantApplications::class)
        ->assertTableActionHidden('createAccount', $application->fresh());
});

test('pending SSB stays hidden until ACC then immediately provisions tenant, super admin, and a public page at /ssb/{slug}', function (): void {
    Notification::fake();
    $this->seed(PermissionSeeder::class);
    $reviewer = tenantApplicationSuperAdmin();
    Filament::setCurrentPanel(Filament::getPanel('lts'));

    $application = makeTenantApplication([
        'academy_name' => 'SSB Garuda Nusantara',
        'slug' => 'garuda-nusantara',
        'contact_name' => 'Rudi Hartono',
        'email' => 'rudi@garuda-nusantara.test',
    ]);

    // While pending: not in tenants, switcher, homepage, or portal
    expect(Tenant::query()->where('slug', 'garuda-nusantara')->exists())->toBeFalse();

    $this->actingAs($reviewer, 'lts')
        ->getJson(route('lts.tenant.switch-search'))
        ->assertOk()
        ->assertJsonMissing(['name' => 'SSB Garuda Nusantara']);

    $this->get(route('ssb.detail', ['slug' => 'garuda-nusantara']))
        ->assertNotFound();

    // Upon ACC (approve): tenant, admin account, published CMS portal, and notifications are created in one flow
    Livewire::actingAs($reviewer, 'lts')
        ->test(ListTenantApplications::class)
        ->callTableAction('approve', $application, data: [
            'slug' => 'garuda-nusantara',
            'admin_name' => 'Rudi Hartono',
            'admin_email' => 'rudi@garuda-nusantara.test',
            'admin_password' => 'KataSandiAwal1',
        ])
        ->assertHasNoTableActionErrors()
        ->assertNotified('Pengajuan SSB disetujui');

    $tenant = Tenant::query()->where('slug', 'garuda-nusantara')->firstOrFail();
    $admin = User::query()->where('tenant_id', $tenant->getKey())->where('email', 'rudi@garuda-nusantara.test')->firstOrFail();
    $cmsProfile = TenantCmsProfile::query()->where('tenant_id', $tenant->getKey())->firstOrFail();

    expect($application->fresh()->status)->toBe(TenantApplication::STATUS_APPROVED)
        ->and($application->fresh()->tenant_id)->toBe($tenant->getKey())
        ->and($tenant->status)->toBe('active')
        ->and($admin->hasRole('admin'))->toBeTrue()
        ->and($cmsProfile->status)->toBe(CmsPublicationStatus::Published)
        ->and($cmsProfile->registration_open)->toBeTrue();

    expect(Hash::check('KataSandiAwal1', $admin->password))->toBeTrue();
    Notification::assertSentToTimes($admin, TenantAccountReadyNotification::class, 1);

    $this->actingAs($reviewer, 'lts')
        ->getJson(route('lts.tenant.switch-search'))
        ->assertOk()
        ->assertJsonFragment(['name' => 'SSB Garuda Nusantara']);

    $this->get('/')
        ->assertOk()
        ->assertSee('SSB Garuda Nusantara');

    $this->get(route('ssb.detail', ['slug' => 'garuda-nusantara']))
        ->assertOk()
        ->assertSee('SSB Garuda Nusantara');
});

test('a new SSB application notifies the LTS staff and Platform admins who review applications', function (): void {
    seedTenantApplicationRegionData();
    app(LtsAuthorizationSynchronizer::class)->sync();
    $reviewer = LtsUser::factory()->create(['is_active' => true]);
    $reviewer->roles()->attach(LtsRole::query()->where('key', 'superadmin')->value('id'));
    $outsider = LtsUser::factory()->create(['is_active' => true]);
    $platformAdmin = PlatformUser::factory()->create();

    $this->post(route('tenant-applications.store'), validTenantApplicationPayload())
        ->assertRedirect(route('tenant-applications.submitted'));

    $data = $reviewer->notifications()->sole()->data;

    expect($data['title'])->toBe('Pendaftaran SSB baru menunggu peninjauan')
        ->and($data['body'])->toContain('SSB Garuda Muda')
        ->and($data['viewData']['category'])->toBe('application')
        ->and($data['actions'][0]['url'])->toContain('/lts/tenant-applications')
        ->and($outsider->notifications()->count())->toBe(0)
        ->and($platformAdmin->notifications()->sole()->data['actions'][0]['url'])->toBe('/platform/tenant-applications');
});
