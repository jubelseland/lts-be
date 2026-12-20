<?php

use App\Enums\CmsPublicationStatus;
use App\Filament\App\Resources\TenantCmsProfiles\Pages\CreateTenantCmsProfile;
use App\Filament\App\Resources\TenantCmsProfiles\Pages\EditTenantCmsProfile;
use App\Filament\App\Resources\TenantCmsProfiles\TenantCmsProfileResource;
use App\Models\Role;
use App\Models\Tenant;
use App\Models\TenantCmsProfile;
use App\Models\User;
use Filament\Facades\Filament;
use Filament\Forms\Components\FileUpload;
use Livewire\Livewire;

beforeEach(function (): void {
    $this->tenant = Tenant::factory()->create();
    $adminRole = Role::query()->create([
        'tenant_id' => $this->tenant->id,
        'code' => 'admin',
        'name' => 'Administrator',
        'is_system' => true,
    ]);
    $this->admin = User::factory()->create(['tenant_id' => $this->tenant->id]);
    $this->admin->roles()->attach($adminRole->id);

    $this->actingAs($this->admin);
    Filament::setCurrentPanel(Filament::getPanel('ssb'));
});

test('tenant admin can create a complete CMS profile as a draft', function (): void {
    Livewire::actingAs($this->admin)
        ->test(CreateTenantCmsProfile::class)
        ->assertFormFieldExists('vision')
        ->assertFormFieldExists('missions')
        ->assertFormFieldExists('curriculum')
        ->assertFormFieldExists('registration_fee')
        ->assertFormFieldExists('monthly_tuition')
        ->assertFormFieldExists('trial_enabled')
        ->assertFormFieldExists('trial_duration_days')
        ->assertFormFieldExists('homebase_image_path', fn (FileUpload $field): bool => $field->getDiskName() === 's3'
            && $field->getVisibility() === 'public'
            && ! $field->isPreviewable()
            && $field->shouldFetchFileInformation())
        ->assertFormFieldExists('documents')
        ->fillForm([
            'vision' => 'Membina pemain muda dengan gembira dan disiplin.',
            'missions' => [['text' => 'Latihan aman sesuai kelompok usia.']],
            'curriculum' => 'Grassroots bertahap',
            'registration_open' => true,
            'registration_quota' => 30,
            'trial_enabled' => true,
            'trial_duration_days' => 7,
            'registration_fee' => 1000000,
            'monthly_tuition' => 300000,
        ])
        ->call('create')
        ->assertHasNoFormErrors();

    $profile = TenantCmsProfile::query()->where('tenant_id', $this->tenant->id)->firstOrFail();

    expect($profile->vision)->toBe('Membina pemain muda dengan gembira dan disiplin.')
        ->and($profile->missions)->toBe([['text' => 'Latihan aman sesuai kelompok usia.']])
        ->and($profile->registration_fee)->toBe(1000000)
        ->and($profile->trial_enabled)->toBeTrue()
        ->and($profile->trial_duration_days)->toBe(7)
        ->and($profile->monthly_tuition)->toBe(300000)
        ->and($profile->status)->toBe(CmsPublicationStatus::Draft)
        ->and($profile->published_at)->toBeNull()
        ->and($profile->tenant_id)->toBe($this->tenant->id);
});

test('editing a published profile keeps it published and applies changes only when saved', function (): void {
    $profile = TenantCmsProfile::query()->create([
        'tenant_id' => $this->tenant->id,
        'vision' => 'Visi lama',
        'status' => CmsPublicationStatus::Published,
        'published_at' => now()->subDay(),
    ]);

    Livewire::actingAs($this->admin)
        ->test(EditTenantCmsProfile::class, ['record' => $profile->getRouteKey()])
        ->set('data.vision', 'Visi yang diperbarui')
        ->tap(fn () => expect($profile->fresh()->vision)->toBe('Visi lama'))
        ->call('save')
        ->assertHasNoFormErrors()
        ->assertNotified('Perubahan tersimpan dan sudah tampil di halaman publik');

    expect($profile->fresh()->vision)->toBe('Visi yang diperbarui')
        ->and($profile->fresh()->status)->toBe(CmsPublicationStatus::Published)
        ->and($profile->fresh()->published_at)->not->toBeNull();

    $this->followingRedirects()->get(route('ssb.detail', ['slug' => $this->tenant->slug]))
        ->assertOk()
        ->assertSee('Visi yang diperbarui');
});

test('a published profile can be turned back into a draft, which autosaves again', function (): void {
    $profile = TenantCmsProfile::query()->create([
        'tenant_id' => $this->tenant->id,
        'vision' => 'Visi tayang',
        'status' => CmsPublicationStatus::Published,
        'published_at' => now()->subDay(),
    ]);

    Livewire::actingAs($this->admin)
        ->test(EditTenantCmsProfile::class, ['record' => $profile->getRouteKey()])
        ->assertActionHidden('publish')
        ->callAction('unpublish')
        ->assertActionVisible('publish')
        ->set('data.vision', 'Visi draf');

    expect($profile->fresh()->status)->toBe(CmsPublicationStatus::Draft)
        ->and($profile->fresh()->published_at)->toBeNull()
        ->and($profile->fresh()->vision)->toBe('Visi draf');

    $this->followingRedirects()->get(route('ssb.detail', ['slug' => $this->tenant->slug]))
        ->assertOk()
        ->assertDontSee('Visi draf');
});

test('an invalid change to a published profile is rejected and the public content stays', function (): void {
    $profile = TenantCmsProfile::query()->create([
        'tenant_id' => $this->tenant->id,
        'trial_enabled' => true,
        'trial_duration_days' => 7,
        'status' => CmsPublicationStatus::Published,
        'published_at' => now()->subDay(),
    ]);

    Livewire::actingAs($this->admin)
        ->test(EditTenantCmsProfile::class, ['record' => $profile->getRouteKey()])
        ->set('data.trial_duration_days', null)
        ->call('save')
        ->assertHasFormErrors(['trial_duration_days']);

    expect($profile->fresh()->trial_duration_days)->toBe(7)
        ->and($profile->fresh()->status)->toBe(CmsPublicationStatus::Published);
});

test('draft profile is available in owner preview but hidden from public page and other tenants', function (): void {
    $profile = TenantCmsProfile::query()->create([
        'tenant_id' => $this->tenant->id,
        'vision' => 'Visi rahasia draft',
        'status' => CmsPublicationStatus::Draft,
    ]);

    $this->followingRedirects()->get(route('ssb.detail', ['slug' => $this->tenant->slug]))
        ->assertOk()
        ->assertDontSee('Visi rahasia draft');

    $this->get(route('ssb.preview', ['slug' => $this->tenant->slug]))
        ->assertOk()
        ->assertSee('Visi rahasia draft')
        ->assertSee('Draft tenant ini hanya terlihat oleh Anda');

    $otherTenant = Tenant::factory()->create();
    $otherAdminRole = Role::query()->create([
        'tenant_id' => $otherTenant->id,
        'code' => 'admin',
        'name' => 'Administrator',
        'is_system' => true,
    ]);
    $otherAdmin = User::factory()->create(['tenant_id' => $otherTenant->id]);
    $otherAdmin->roles()->attach($otherAdminRole->id);
    $otherProfile = TenantCmsProfile::query()->create([
        'tenant_id' => $otherTenant->id,
        'vision' => 'Visi tenant lain',
        'status' => CmsPublicationStatus::Draft,
    ]);

    $this->actingAs($otherAdmin)
        ->get(route('ssb.preview', ['slug' => $this->tenant->slug]))
        ->assertNotFound();

    $this->actingAs($this->admin)
        ->get(TenantCmsProfileResource::getUrl('edit', ['record' => $otherProfile]))
        ->assertNotFound();

    expect($profile->fresh()->status)->toBe(CmsPublicationStatus::Draft);
});

test('publishing a profile makes its latest content available on the public SSB page', function (): void {
    $profile = TenantCmsProfile::query()->create([
        'tenant_id' => $this->tenant->id,
        'vision' => 'Visi siap tayang',
        'status' => CmsPublicationStatus::Draft,
    ]);

    Livewire::actingAs($this->admin)
        ->test(EditTenantCmsProfile::class, ['record' => $profile->getRouteKey()])
        ->callAction('publish')
        ->assertHasNoFormErrors();

    expect($profile->fresh()->status)->toBe(CmsPublicationStatus::Published)
        ->and($profile->fresh()->published_at)->not->toBeNull();

    $this->followingRedirects()->get(route('ssb.detail', ['slug' => $this->tenant->slug]))
        ->assertOk()
        ->assertSee('Visi siap tayang');
});
