<?php

use App\Enums\CmsPublicationStatus;
use App\Filament\App\Pages\TenantProfile;
use App\Filament\App\Resources\Galleries\GalleryResource;
use App\Filament\App\Resources\Galleries\Pages\CreateGallery;
use App\Filament\App\Resources\Galleries\Pages\ListGalleries;
use App\Filament\App\Resources\TenantCmsProfiles\TenantCmsProfileResource;
use App\Models\Gallery;
use App\Models\GalleryItem;
use App\Models\Permission;
use App\Models\Role;
use App\Models\Tenant;
use App\Models\TenantCmsProfile;
use App\Models\TrainingScheduleTemplate;
use App\Models\User;
use Filament\Actions\Testing\TestAction;
use Filament\Facades\Filament;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;

beforeEach(function (): void {
    Storage::fake('s3');
    $this->seed();
    Filament::setCurrentPanel(Filament::getPanel('ssb'));
    $this->tenant = Tenant::query()->where('slug', 'development')->firstOrFail();
    $this->admin = User::factory()->create(['tenant_id' => $this->tenant->id]);
    $this->admin->roles()->attach(Role::query()->where('tenant_id', $this->tenant->id)->where('code', 'admin')->value('id'));
    $this->actingAs($this->admin);
    Filament::setTenant($this->tenant);
});

/**
 * @param  array<int, string>  $permissions
 */
function userWithPermissions(Tenant $tenant, array $permissions = ['dashboard.view']): User
{
    $user = User::factory()->create(['tenant_id' => $tenant->id]);
    $role = Role::query()->create([
        'tenant_id' => $tenant->id,
        'code' => 'staf-' . fake()->unique()->numerify('####'),
        'name' => 'Staf uji',
        'is_system' => false,
    ]);
    $user->roles()->attach($role->id);

    foreach ($permissions as $code) {
        $role->permissions()->attach(
            Permission::query()->firstOrCreate(['code' => $code], ['module' => strtok($code, '.'), 'action' => 'uji'])->getKey(),
        );
    }

    return $user;
}

function publishedGalleryWithPhoto(Tenant $tenant, string $title, ?DateTimeInterface $publishedAt = null): Gallery
{
    $gallery = Gallery::factory()->create([
        'tenant_id' => $tenant->id,
        'title' => $title,
        'status' => CmsPublicationStatus::Published,
        'published_at' => $publishedAt ?? now()->subDay(),
    ]);
    $item = GalleryItem::factory()->create(['gallery_id' => $gallery->id, 'alt_text' => "Foto {$title}"]);
    $item->addMedia(UploadedFile::fake()->image('foto.jpg', 640, 480))->toMediaCollection('image');

    return $gallery;
}

function publishedProfile(Tenant $tenant): TenantCmsProfile
{
    return TenantCmsProfile::query()->create([
        'tenant_id' => $tenant->id,
        'vision' => 'Visi publik akademi',
        'status' => CmsPublicationStatus::Published,
        'published_at' => now()->subDay(),
    ]);
}

test('58: the academy profile and settings page opens for the SSB admin', function (): void {
    $this->actingAs($this->admin)
        ->get(TenantProfile::getUrl())
        ->assertOk()
        ->assertSee('Profil Akademi')
        ->assertSee('Pengaturan Absensi')
        ->assertSee('Pengaturan Umum');
});

test('58: saving the academy profile tab stores the changes', function (): void {
    $this->actingAs($this->admin);

    Livewire::test(TenantProfile::class)
        ->fillForm([
            'name' => 'Akademi Uji Manual',
            'owner_name' => 'Pak Ketua',
            'short_name' => 'AUM',
            'description' => 'Deskripsi akademi hasil uji.',
        ])
        ->callAction(TestAction::make('saveAcademyProfile')->schemaComponent(true, 'form'))
        ->assertNotified('Profil Akademi berhasil disimpan.');

    $tenant = $this->tenant->fresh();

    expect($tenant->name)->toBe('Akademi Uji Manual')
        ->and($tenant->owner_name)->toBe('Pak Ketua')
        ->and($tenant->short_name)->toBe('AUM');
});

test('58: a user without any profile or settings permission cannot open the page', function (): void {
    $this->actingAs(userWithPermissions($this->tenant))
        ->get(TenantProfile::getUrl())
        ->assertNotFound();
});

test('58: a user with only the view permission sees the page but has no save button', function (): void {
    $this->actingAs(userWithPermissions($this->tenant, ['tenant.profile.view']))
        ->get(TenantProfile::getUrl())
        ->assertOk()
        ->assertDontSee('Simpan Profil Akademi');
});

test('59: the public SSB profile list and edit pages open for the admin', function (): void {
    $profile = publishedProfile($this->tenant);

    $this->actingAs($this->admin)
        ->get(TenantCmsProfileResource::getUrl('index'))
        ->assertOk()
        ->assertSee('Profil SSB Publik');

    $this->actingAs($this->admin)
        ->get(TenantCmsProfileResource::getUrl('edit', ['record' => $profile]))
        ->assertOk();
});

test('59: the public SSB page shows the published profile to a guest', function (): void {
    publishedProfile($this->tenant);

    $this->get(route('ssb.detail', ['slug' => $this->tenant->slug]))
        ->assertOk()
        ->assertSee('Visi publik akademi')
        ->assertSee($this->tenant->name);
});

test('59: the public SSB page opens when a training schedule has no Indonesian focus', function (): void {
    publishedProfile($this->tenant);
    TrainingScheduleTemplate::factory()->create(['tenant_id' => $this->tenant->id, 'training_focus' => null]);
    TrainingScheduleTemplate::factory()->create(['tenant_id' => $this->tenant->id, 'training_focus' => ['id' => null, 'en' => 'Passing drills']]);

    $this->get(route('ssb.detail', ['slug' => $this->tenant->slug]))
        ->assertOk()
        ->assertSee('Sesi latihan reguler')
        ->assertSee('Passing drills');
});

test('59: an unknown or inactive SSB slug is not served', function (): void {
    $this->get(route('ssb.detail', ['slug' => 'slug-tidak-ada']))->assertNotFound();

    $inactive = Tenant::factory()->create(['status' => 'inactive']);
    publishedProfile($inactive);

    $this->get(route('ssb.detail', ['slug' => $inactive->slug]))->assertNotFound();
});

test('59: the preview page needs login', function (): void {
    publishedProfile($this->tenant);
    auth()->logout();

    $this->get(route('ssb.preview', ['slug' => $this->tenant->slug]))->assertRedirect();
});

test('60: only published galleries with a photo reach the public SSB page', function (): void {
    publishedProfile($this->tenant);
    publishedGalleryWithPhoto($this->tenant, 'Galeri Terbit');

    $draft = Gallery::factory()->create(['tenant_id' => $this->tenant->id, 'title' => 'Galeri Konsep', 'status' => CmsPublicationStatus::Draft]);
    GalleryItem::factory()->create(['gallery_id' => $draft->id]);

    publishedGalleryWithPhoto($this->tenant, 'Galeri Terjadwal', now()->addWeek());

    $otherTenant = Tenant::factory()->create();
    publishedGalleryWithPhoto($otherTenant, 'Galeri Milik SSB Lain');

    $this->get(route('ssb.detail', ['slug' => $this->tenant->slug]))
        ->assertOk()
        ->assertSee('Galeri Terbit')
        ->assertDontSee('Galeri Konsep')
        ->assertDontSee('Galeri Terjadwal')
        ->assertDontSee('Galeri Milik SSB Lain');
});

test('60: the public SSB page shows an empty state when no gallery is published', function (): void {
    publishedProfile($this->tenant);

    $this->get(route('ssb.detail', ['slug' => $this->tenant->slug]))
        ->assertOk()
        ->assertSee('Belum ada galeri terbit untuk akademi ini.');
});

test('60: deleting a gallery removes its photos and files', function (): void {
    $gallery = publishedGalleryWithPhoto($this->tenant, 'Akan Dihapus');
    $item = $gallery->items()->sole();
    $mediaId = $item->getFirstMedia('image')->getKey();

    $this->actingAs($this->admin);

    Livewire::test(ListGalleries::class)
        ->assertCanSeeTableRecords([$gallery])
        ->callAction(TestAction::make('delete')->table($gallery));

    expect(Gallery::query()->count())->toBe(0)
        ->and(GalleryItem::query()->count())->toBe(0)
        ->and(DB::table('media')->where('id', $mediaId)->exists())->toBeFalse();
});

test('60: the gallery list shows only this SSB galleries and can be searched', function (): void {
    $mine = publishedGalleryWithPhoto($this->tenant, 'Latihan Pagi');
    $other = publishedGalleryWithPhoto($this->tenant, 'Turnamen Akhir Tahun');
    $foreign = publishedGalleryWithPhoto(Tenant::factory()->create(), 'Galeri Orang Lain');

    $this->actingAs($this->admin);

    Livewire::test(ListGalleries::class)
        ->assertCanSeeTableRecords([$mine, $other])
        ->assertCanNotSeeTableRecords([$foreign])
        ->searchTable('Latihan')
        ->assertCanSeeTableRecords([$mine])
        ->assertCanNotSeeTableRecords([$other, $foreign]);
});

test('60: another SSB gallery cannot be edited', function (): void {
    $foreign = publishedGalleryWithPhoto(Tenant::factory()->create(), 'Galeri Orang Lain');

    $this->actingAs($this->admin)
        ->get(GalleryResource::getUrl('edit', ['record' => $foreign]))
        ->assertNotFound();
});

test('60: the gallery pages open for the admin', function (): void {
    $this->get(GalleryResource::getUrl('index'))
        ->assertOk()
        ->assertSee('Galeri');

    $this->get(GalleryResource::getUrl('create'))->assertOk();
});

test('60: the gallery pages are closed to a user without the gallery permission', function (): void {
    $this->actingAs(userWithPermissions($this->tenant))
        ->get(GalleryResource::getUrl('index'))
        ->assertForbidden();
});

test('60: the gallery pages open for a user with the gallery permissions', function (): void {
    $this->actingAs(userWithPermissions($this->tenant, ['dashboard.view', 'gallery.view', 'gallery.create']))
        ->get(GalleryResource::getUrl('index'))
        ->assertOk();
});

test('60: a gallery title is required', function (): void {
    Livewire::test(CreateGallery::class)
        ->fillForm(['title' => '', 'status' => CmsPublicationStatus::Draft, 'items' => []])
        ->call('create')
        ->assertHasFormErrors(['title' => 'required']);

    expect(Gallery::query()->count())->toBe(0);
});

test('60: the edit page opens for a gallery with several photos', function (): void {
    $gallery = publishedGalleryWithPhoto($this->tenant, 'Dua Foto');
    $extra = GalleryItem::factory()->create(['gallery_id' => $gallery->id]);
    $extra->addMedia(UploadedFile::fake()->image('dua.jpg', 640, 480))->toMediaCollection('image');

    $this->get(GalleryResource::getUrl('edit', ['record' => $gallery]))->assertOk();

    expect($gallery->items()->count())->toBe(2);
});
