<?php

use Aliziodev\Wilayah\Database\Seeders\WilayahSeeder;
use Aliziodev\Wilayah\Services\CacheService;
use App\Enums\CmsPublicationStatus;
use App\Filament\Lts\Resources\TenantApplications\Pages\ListTenantApplications;
use App\Models\LtsRole;
use App\Models\LtsUser;
use App\Models\Role;
use App\Models\Tenant;
use App\Models\TenantApplication;
use App\Models\TenantCmsProfile;
use App\Models\User;
use App\Notifications\TenantApplicationApprovedNotification;
use App\Services\LtsAuthorizationSynchronizer;
use Database\Seeders\PermissionSeeder;
use Filament\Auth\Notifications\ResetPassword;
use Filament\Facades\Filament;
use Illuminate\Support\Facades\Notification;
use Livewire\Livewire;

function tenantApplicationSuperAdmin(): LtsUser
{
    app(LtsAuthorizationSynchronizer::class)->sync();

    $user = LtsUser::factory()->create();
    $user->roles()->attach(LtsRole::query()->where('key', 'superadmin')->value('id'));

    return $user;
}

function validTenantApplicationPayload(array $overrides = []): array
{
    return array_merge([
        'academy_name' => 'SSB Garuda Muda',
        'subdomain' => 'garuda-muda',
        'contact_name' => 'Budi Santoso',
        'email' => 'budi@garudamuda.example',
        'phone' => '+6281234567890',
        'province_code' => '32',
        'regency_code' => '32.73',
        'district_code' => '32.73.07',
        'village_code' => '32.73.07.1001',
        'address' => 'Jl. Lapangan Bola No. 1',
        'website' => 'https://garudamuda.example',
        'message' => 'Kami ingin bergabung dengan Liga Top Skor.',
        'privacy_consent' => '1',
    ], $overrides);
}

function makeTenantApplication(array $overrides = []): TenantApplication
{
    $data = validTenantApplicationPayload([
        'province' => 'Jawa Barat',
        'city' => 'Kota Bandung',
        'status' => TenantApplication::STATUS_PENDING,
        ...$overrides,
    ]);
    unset($data['privacy_consent']);
    $data['privacy_consent_at'] = now();

    return TenantApplication::query()->create($data);
}

function seedTenantApplicationRegionData(): void
{
    app(WilayahSeeder::class)->run(['province' => '32']);
    app(CacheService::class)->flush();
}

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

test('public SSB application can be submitted and is stored as pending review', function (): void {
    seedTenantApplicationRegionData();

    $this->get(route('tenant-applications.create'))
        ->assertOk()
        ->assertSee('Profil SSB')
        ->assertSee('name="subdomain"', false)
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
        'subdomain' => 'ssb-ditolak',
        'phone' => '+6281377776666',
        'status' => TenantApplication::STATUS_REJECTED,
    ]);

    // Valid local format normalizes to E.164 when stored
    $this->post(route('tenant-applications.store'), validTenantApplicationPayload([
        'email' => 'baru@garudamuda.example',
        'subdomain' => 'garuda-baru',
        'phone' => '081377776666',
    ]))->assertRedirect(route('tenant-applications.submitted'));

    $this->assertDatabaseHas('tenant_applications', [
        'subdomain' => 'garuda-baru',
        'phone' => '+6281377776666',
        'status' => TenantApplication::STATUS_PENDING,
    ]);

    // Duplicate against an existing pending/approved application (08 vs +62) is blocked
    $this->from(route('tenant-applications.create'))
        ->post(route('tenant-applications.store'), validTenantApplicationPayload([
            'email' => 'lain@garudamuda.example',
            'subdomain' => 'garuda-lain',
            'phone' => '+6281377776666',
        ]))
        ->assertSessionHasErrors(['phone']);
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
        'subdomain' => 'ssb-garuda-muda',
        'province' => 'Jawa Barat',
        'city' => 'Kota Bandung',
        'status' => TenantApplication::STATUS_PENDING,
    ]);
    unset($approvedData['privacy_consent']);
    $approvedData['privacy_consent_at'] = now();
    $approved = TenantApplication::query()->create($approvedData);

    $rejectedData = validTenantApplicationPayload([
        'academy_name' => 'SSB Bintang Utara',
        'subdomain' => 'bintang-utara',
        'email' => 'contact@bintangutara.example',
        'province' => 'Jawa Barat',
        'city' => 'Kota Bandung',
        'status' => TenantApplication::STATUS_PENDING,
    ]);
    unset($rejectedData['privacy_consent']);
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
});

test('approving an SSB application emails its registered contact', function (): void {
    Notification::fake();
    $reviewer = tenantApplicationSuperAdmin();
    Filament::setCurrentPanel(Filament::getPanel('lts'));
    $application = makeTenantApplication(['subdomain' => 'garuda-muda']);

    Livewire::actingAs($reviewer, 'lts')
        ->test(ListTenantApplications::class)
        ->callTableAction('approve', $application)
        ->assertNotified('Pengajuan SSB disetujui');

    Notification::assertSentOnDemand(
        TenantApplicationApprovedNotification::class,
        fn ($notification, array $channels, object $notifiable): bool => $notifiable->routes['mail'] === $application->email,
    );
});

test('approved SSB application can provision one admin account and send a password setup link', function (): void {
    Notification::fake();
    $this->seed(PermissionSeeder::class);
    $reviewer = tenantApplicationSuperAdmin();
    Filament::setCurrentPanel(Filament::getPanel('lts'));
    $application = makeTenantApplication([
        'subdomain' => 'garuda-muda',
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
        ])
        ->assertHasNoFormErrors()
        ->assertNotified('Akun admin SSB berhasil dibuat');

    $tenant = Tenant::query()->where('subdomain', 'garuda-muda')->firstOrFail();
    $admin = User::query()->where('tenant_id', $tenant->getKey())->where('email', $application->email)->firstOrFail();
    $adminRole = Role::query()->where('tenant_id', $tenant->getKey())->where('code', 'admin')->firstOrFail();

    expect($application->fresh()->tenant_id)->toBe($tenant->getKey())
        ->and($tenant->name)->toBe('SSB Garuda Muda')
        ->and($admin->employee?->full_name)->toBe('Budi Santoso')
        ->and($admin->is_active)->toBeTrue()
        ->and($admin->roles()->whereKey($adminRole->getKey())->exists())->toBeTrue()
        ->and($adminRole->permissions()->count())->toBeGreaterThan(0);

    Notification::assertSentTo($admin, ResetPassword::class);

    Livewire::actingAs($reviewer, 'lts')
        ->test(ListTenantApplications::class)
        ->assertTableActionHidden('createAccount', $application->fresh());
});

test('pending SSB stays hidden until ACC then immediately provisions tenant, super admin, and ready portal', function (): void {
    Notification::fake();
    $this->seed(PermissionSeeder::class);
    $reviewer = tenantApplicationSuperAdmin();
    Filament::setCurrentPanel(Filament::getPanel('lts'));

    $application = makeTenantApplication([
        'academy_name' => 'SSB Garuda Nusantara',
        'subdomain' => 'garuda-nusantara',
        'contact_name' => 'Rudi Hartono',
        'email' => 'rudi@garuda-nusantara.test',
    ]);

    // While pending: not in tenants, switcher, homepage, or portal
    expect(Tenant::query()->where('subdomain', 'garuda-nusantara')->exists())->toBeFalse();

    $this->actingAs($reviewer, 'lts')
        ->getJson(route('lts.tenant.switch-search'))
        ->assertOk()
        ->assertJsonMissing(['name' => 'SSB Garuda Nusantara']);

    $this->get('http://garuda-nusantara.' . config('tenancy.base_domain'))
        ->assertNotFound();

    // Upon ACC (approve): tenant, admin account, published CMS portal, and notifications are created in one flow
    Livewire::actingAs($reviewer, 'lts')
        ->test(ListTenantApplications::class)
        ->callTableAction('approve', $application, data: [
            'subdomain' => 'garuda-nusantara',
            'admin_name' => 'Rudi Hartono',
            'admin_email' => 'rudi@garuda-nusantara.test',
        ])
        ->assertHasNoTableActionErrors()
        ->assertNotified('Pengajuan SSB disetujui');

    $tenant = Tenant::query()->where('subdomain', 'garuda-nusantara')->firstOrFail();
    $admin = User::query()->where('tenant_id', $tenant->getKey())->where('email', 'rudi@garuda-nusantara.test')->firstOrFail();
    $cmsProfile = TenantCmsProfile::query()->where('tenant_id', $tenant->getKey())->firstOrFail();

    expect($application->fresh()->status)->toBe(TenantApplication::STATUS_APPROVED)
        ->and($application->fresh()->tenant_id)->toBe($tenant->getKey())
        ->and($tenant->status)->toBe('active')
        ->and($admin->hasRole('admin'))->toBeTrue()
        ->and($cmsProfile->status)->toBe(CmsPublicationStatus::Published)
        ->and($cmsProfile->registration_open)->toBeTrue();

    Notification::assertSentOnDemand(TenantApplicationApprovedNotification::class);
    Notification::assertSentTo($admin, ResetPassword::class);

    $this->actingAs($reviewer, 'lts')
        ->getJson(route('lts.tenant.switch-search'))
        ->assertOk()
        ->assertJsonFragment(['name' => 'SSB Garuda Nusantara']);

    $this->get('/')
        ->assertOk()
        ->assertSee('SSB Garuda Nusantara');

    $this->get('http://garuda-nusantara.' . config('tenancy.base_domain'))
        ->assertOk()
        ->assertSee('SSB Garuda Nusantara');

    $this->artisan('tenancy:sync-local-domains', ['--dry-run' => true])
        ->assertSuccessful();
});
