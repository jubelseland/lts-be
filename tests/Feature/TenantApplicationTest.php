<?php

use Aliziodev\Wilayah\Database\Seeders\WilayahSeeder;
use Aliziodev\Wilayah\Services\CacheService;
use App\Filament\Lts\Resources\TenantApplications\Pages\ListTenantApplications;
use App\Models\LtsRole;
use App\Models\LtsUser;
use App\Models\TenantApplication;
use App\Services\LtsAuthorizationSynchronizer;
use Filament\Facades\Filament;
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
