<?php

use App\Enums\CmsPublicationStatus;
use App\Filament\App\Resources\Announcements\Pages\ManageAnnouncements;
use App\Filament\App\Resources\Announcements\Pages\ViewAnnouncement;
use App\Filament\App\Resources\Galleries\Pages\CreateGallery;
use App\Filament\App\Resources\TenantCmsProfiles\Pages\EditTenantCmsProfile;
use App\Models\Announcement;
use App\Models\Gallery;
use App\Models\Role;
use App\Models\Tenant;
use App\Models\TenantCmsProfile;
use App\Models\User;
use Filament\Facades\Filament;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;

beforeEach(function (): void {
    Storage::fake('s3');
    $this->seed();
    Filament::setCurrentPanel(Filament::getPanel('ssb'));
    $this->tenant = Tenant::query()->where('slug', 'development')->firstOrFail();
    $this->tenant->settings()->updateOrCreate([], ['timezone' => 'Asia/Jakarta']);
    $this->admin = User::factory()->create(['tenant_id' => $this->tenant->id]);
    $this->admin->roles()->attach(Role::query()->where('tenant_id', $this->tenant->id)->where('code', 'admin')->value('id'));
    $this->actingAs($this->admin);
});

test('profile autosave keeps document paths as strings and repeaters as lists', function (): void {
    $path = 'tenant-cms/documents/' . $this->tenant->id . '/brosur.pdf';
    Storage::disk('s3')->put($path, 'pdf');
    $profile = TenantCmsProfile::query()->create([
        'tenant_id' => $this->tenant->id,
        'missions' => [['text' => 'Misi satu']],
        'documents' => [['title' => 'Brosur', 'description' => null, 'file_path' => $path]],
        'status' => CmsPublicationStatus::Draft,
    ]);

    Livewire::actingAs($this->admin)
        ->test(EditTenantCmsProfile::class, ['record' => $profile->getRouteKey()])
        ->set('data.vision', 'Visi baru');

    expect($profile->fresh()->vision)->toBe('Visi baru')
        ->and($profile->fresh()->documents)->toBe([['title' => 'Brosur', 'description' => null, 'file_path' => $path]])
        ->and($profile->fresh()->missions)->toBe([['text' => 'Misi satu']]);

    Storage::disk('s3')->assertExists($path);
});

test('profile autosave stores blanks as null and ignores invalid numbers', function (): void {
    $profile = TenantCmsProfile::query()->create([
        'tenant_id' => $this->tenant->id,
        'registration_quota' => 20,
        'registration_fee' => 500000,
        'status' => CmsPublicationStatus::Draft,
    ]);

    Livewire::actingAs($this->admin)
        ->test(EditTenantCmsProfile::class, ['record' => $profile->getRouteKey()])
        ->set('data.registration_quota', '')
        ->set('data.registration_fee', '-5000')
        ->set('data.monthly_tuition', '99999999999')
        ->set('data.registration_deadline', '');

    $profile->refresh();

    expect($profile->registration_quota)->toBeNull()
        ->and($profile->registration_fee)->toBe(500000)
        ->and($profile->monthly_tuition)->toBeNull()
        ->and($profile->getRawOriginal('registration_deadline'))->toBeNull();
});

test('gallery schedule is entered in tenant time and the gallery can carry a photo', function (): void {
    Livewire::actingAs($this->admin)
        ->test(CreateGallery::class)
        ->fillForm(['items' => []])
        ->fillForm([
            'title' => 'Latihan',
            'slug' => 'latihan',
            'status' => CmsPublicationStatus::Published,
            'published_at' => '2026-12-20 10:00:00',
            'items' => ['photo' => ['image' => [UploadedFile::fake()->image('foto.jpg')], 'alt_text' => null, 'caption' => null]],
        ])
        ->call('create')
        ->assertHasNoFormErrors();

    expect(Gallery::query()->firstOrFail()->published_at->format('Y-m-d H:i'))->toBe('2026-12-20 03:00');
});

test('a gallery published without a schedule is visible immediately', function (): void {
    Livewire::actingAs($this->admin)
        ->test(CreateGallery::class)
        ->fillForm(['items' => []])
        ->fillForm([
            'title' => 'Turnamen',
            'slug' => 'turnamen',
            'status' => CmsPublicationStatus::Published,
            'items' => ['photo' => ['image' => [UploadedFile::fake()->image('foto.jpg')], 'alt_text' => null, 'caption' => null]],
        ])
        ->call('create')
        ->assertHasNoFormErrors();

    expect(Gallery::query()->visible()->count())->toBe(1);
});

test('changing a gallery title does not overwrite a custom slug', function (): void {
    Livewire::actingAs($this->admin)
        ->test(CreateGallery::class)
        ->fillForm(['title' => 'Latihan Pagi'])
        ->assertSchemaStateSet(['slug' => 'latihan-pagi'])
        ->fillForm(['slug' => 'alamat-khusus'])
        ->fillForm(['title' => 'Latihan Sore'])
        ->assertSchemaStateSet(['slug' => 'alamat-khusus']);
});

test('an expired announcement can still be edited without moving its expiry into the past', function (): void {
    $announcement = Announcement::query()->create([
        'tenant_id' => $this->tenant->id,
        'created_by' => $this->admin->id,
        'title_id' => 'Lama',
        'content_id' => '<p>Isi</p>',
        'status' => 'published',
        'published_at' => now()->subMonth(),
        'expires_at' => now()->subWeek(),
    ]);
    $announcement->targets()->create(['tenant_id' => $this->tenant->id, 'target_type' => 'all', 'created_at' => now()]);

    Livewire::actingAs($this->admin)
        ->test(ViewAnnouncement::class, ['record' => $announcement->getKey()])
        ->fillForm(['title_id' => 'Diperbarui'])
        ->call('save')
        ->assertHasNoFormErrors();

    expect($announcement->fresh()->translated('title'))->toBe('Diperbarui');

    Livewire::actingAs($this->admin)
        ->test(ViewAnnouncement::class, ['record' => $announcement->getKey()])
        ->fillForm(['expires_at' => now()->subMonths(2)->format('Y-m-d H:i:s')])
        ->call('save')
        ->assertHasFormErrors(['expires_at']);
});

test('an announcement needs at least one target', function (): void {
    Livewire::actingAs($this->admin)
        ->test(ManageAnnouncements::class)
        ->callAction('createAnnouncement', ['title_id' => 'Tanpa target', 'content_id' => '<p>Isi</p>', 'targets' => []])
        ->assertHasActionErrors(['targets']);

    expect(Announcement::query()->where('tenant_id', $this->tenant->id)->where('title->id', 'Tanpa target')->exists())->toBeFalse();
});
