<?php

use App\Enums\CmsPublicationStatus;
use App\Filament\App\Resources\TenantCmsProfiles\Pages\CreateTenantCmsProfile;
use App\Filament\App\Resources\TenantCmsProfiles\Pages\EditTenantCmsProfile;
use App\Models\Role;
use App\Models\Tenant;
use App\Models\TenantCmsProfile;
use App\Models\User;
use App\Services\TenantSsbPageData;
use Carbon\CarbonImmutable;
use Filament\Facades\Filament;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;

beforeEach(function (): void {
    Storage::fake('s3');
    $this->travelTo(CarbonImmutable::parse('2026-12-16 05:00:00', 'UTC'));
    $this->tenant = Tenant::factory()->create();
    $this->tenant->settings()->updateOrCreate([], ['timezone' => 'Asia/Jakarta']);
    $role = Role::query()->create(['tenant_id' => $this->tenant->id, 'code' => 'admin', 'name' => 'Administrator', 'is_system' => true]);
    $this->admin = User::factory()->create(['tenant_id' => $this->tenant->id]);
    $this->admin->roles()->attach($role->id);
    $this->actingAs($this->admin);
    Filament::setCurrentPanel(Filament::getPanel('ssb'));
});

/** @param array<string, mixed> $attributes */
function ssbProfile(Tenant $tenant, array $attributes = []): TenantCmsProfile
{
    return TenantCmsProfile::query()->create(['tenant_id' => $tenant->id, 'status' => CmsPublicationStatus::Draft, ...$attributes]);
}

test('the create form rejects incomplete or impossible input with clear messages', function (array $input, string $field): void {
    Livewire::actingAs($this->admin)
        ->test(CreateTenantCmsProfile::class)
        ->fillForm($input)
        ->call('create')
        ->assertHasFormErrors([$field]);

    expect(TenantCmsProfile::query()->where('tenant_id', $this->tenant->id)->exists())->toBeFalse();
})->with([
    'trial without duration' => [['trial_enabled' => true], 'trial_duration_days'],
    'open registration with a past deadline' => [['registration_open' => true, 'registration_deadline' => '2026-12-15'], 'registration_deadline'],
    'curriculum explanation without a name' => [['curriculum_description' => 'Latihan bertahap.'], 'curriculum'],
    'decimal quota' => [['registration_quota' => 1.5], 'registration_quota'],
    'fee above the limit' => [['registration_fee' => 99999999999], 'registration_fee'],
    'negative tuition' => [['monthly_tuition' => -1], 'monthly_tuition'],
]);

test('a document row needs a file', function (): void {
    Livewire::actingAs($this->admin)
        ->test(CreateTenantCmsProfile::class)
        ->fillForm(['documents' => [['title' => 'Brosur', 'file_path' => null]]])
        ->call('create')
        ->assertHasFormErrors();

    expect(TenantCmsProfile::query()->where('tenant_id', $this->tenant->id)->exists())->toBeFalse();
});

test('today is still a valid registration deadline and closed registration may keep an old one', function (): void {
    Livewire::actingAs($this->admin)
        ->test(CreateTenantCmsProfile::class)
        ->fillForm(['registration_open' => true, 'registration_deadline' => '2026-12-16'])
        ->call('create')
        ->assertHasNoFormErrors();

    $profile = TenantCmsProfile::query()->where('tenant_id', $this->tenant->id)->firstOrFail();

    Livewire::actingAs($this->admin)
        ->test(EditTenantCmsProfile::class, ['record' => $profile->getRouteKey()])
        ->fillForm(['registration_open' => false, 'registration_deadline' => '2026-01-01'])
        ->call('save')
        ->assertHasNoFormErrors();
});

test('publishing is refused while the profile has invalid input', function (): void {
    $profile = ssbProfile($this->tenant, ['registration_open' => true, 'registration_deadline' => '2026-12-01']);

    Livewire::actingAs($this->admin)
        ->test(EditTenantCmsProfile::class, ['record' => $profile->getRouteKey()])
        ->callAction('publish')
        ->assertActionNotMounted()
        ->assertHasErrors(['data.registration_deadline'])
        ->assertNotified('Masih ada isian yang perlu diperbaiki');

    expect($profile->fresh()->status)->toBe(CmsPublicationStatus::Draft);
});

test('the registration deadline follows the SSB calendar', function (): void {
    $profile = ssbProfile($this->tenant, ['registration_open' => true, 'registration_deadline' => '2026-12-16']);

    expect($profile->isRegistrationWindowOpen($this->tenant))->toBeTrue()
        ->and(app(TenantSsbPageData::class)->build($this->tenant, $profile)['registration']['deadline_badge'])->toBe('Hari Terakhir');

    $this->travelTo(CarbonImmutable::parse('2026-12-16 18:00:00', 'UTC'));

    expect($profile->isRegistrationWindowOpen($this->tenant))->toBeFalse();
});

test('documents and facilities damaged by the old autosave are still readable', function (): void {
    $path = 'tenant-cms/documents/' . $this->tenant->id . '/brosur.pdf';
    Storage::disk('s3')->put($path, 'pdf');
    $profile = ssbProfile($this->tenant);
    DB::table('tenant_cms_profiles')->where('id', $profile->id)->update([
        'documents' => json_encode(['a1' => ['title' => 'Brosur', 'file_path' => ['b2' => $path]]]),
        'facilities' => json_encode(['c3' => ['name' => 'Lapangan'], 'd4' => ['name' => null, 'desc' => 'tanpa nama']]),
    ]);

    $page = app(TenantSsbPageData::class)->build($this->tenant, $profile->fresh());

    expect($profile->fresh()->documents)->toBe([['title' => 'Brosur', 'file_path' => $path]])
        ->and($page['documents'])->toHaveCount(1)
        ->and($page['facilities'])->toBe([['name' => 'Lapangan', 'desc' => '']]);

    Livewire::actingAs($this->admin)
        ->test(EditTenantCmsProfile::class, ['record' => $profile->getRouteKey()])
        ->set('data.vision', 'Visi')
        ->assertHasNoErrors();

    Storage::disk('s3')->assertExists($path);
});

test('the create page stays usable until it redirects, without allowing a second profile', function (): void {
    $page = Livewire::actingAs($this->admin)
        ->test(CreateTenantCmsProfile::class)
        ->fillForm(['vision' => 'Visi akademi'])
        ->call('create')
        ->assertHasNoFormErrors()
        ->assertRedirect();

    $page->call('$refresh')->assertOk();
    $page->set('isCreating', false)->call('create');

    expect(TenantCmsProfile::query()->where('tenant_id', $this->tenant->id)->count())->toBe(1);

    Livewire::actingAs($this->admin)->test(CreateTenantCmsProfile::class)->assertForbidden();
});

test('fees typed with thousands separators are stored as whole rupiah', function (): void {
    Livewire::actingAs($this->admin)
        ->test(CreateTenantCmsProfile::class)
        ->fillForm(['registration_fee' => '400.000', 'monthly_tuition' => '1.250.000'])
        ->call('create')
        ->assertHasNoFormErrors();

    $profile = TenantCmsProfile::query()->where('tenant_id', $this->tenant->id)->firstOrFail();

    expect($profile->registration_fee)->toBe(400000)
        ->and($profile->monthly_tuition)->toBe(1250000);

    $page = Livewire::actingAs($this->admin)
        ->test(EditTenantCmsProfile::class, ['record' => $profile->getRouteKey()])
        ->set('data.registration_fee', '550.000')
        ->set('data.monthly_tuition', '2.000.000.000');

    expect($profile->fresh()->registration_fee)->toBe(550000)
        ->and($profile->fresh()->monthly_tuition)->toBe(1250000);

    $page->call('save')->assertHasFormErrors(['monthly_tuition']);

    $page->set('data.monthly_tuition', '300.000')->call('save')->assertHasNoFormErrors();

    expect($profile->fresh()->monthly_tuition)->toBe(300000);
});
