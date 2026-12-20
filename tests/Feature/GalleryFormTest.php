<?php

use App\Enums\CmsPublicationStatus;
use App\Filament\App\Resources\Galleries\Pages\CreateGallery;
use App\Filament\App\Resources\Galleries\Pages\EditGallery;
use App\Filament\App\Resources\Galleries\Pages\ListGalleries;
use App\Models\Gallery;
use App\Models\GalleryItem;
use App\Models\Role;
use App\Models\Tenant;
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
    $this->admin = User::factory()->create(['tenant_id' => $this->tenant->id]);
    $this->admin->roles()->attach(Role::query()->where('tenant_id', $this->tenant->id)->where('code', 'admin')->value('id'));
    $this->actingAs($this->admin);
});

/** @return array<string, array<string, mixed>> */
function galleryPhoto(?string $title = 'Latihan pagi'): array
{
    return ['photo' => [
        'image' => [UploadedFile::fake()->image('foto.jpg', 800, 600)],
        'alt_text' => $title,
        'caption' => null,
    ]];
}

test('a gallery can be created with a photo without a photo title', function (): void {
    Livewire::test(CreateGallery::class)
        ->fillForm(['items' => []])
        ->fillForm([
            'title' => 'Turnamen',
            'status' => CmsPublicationStatus::Published,
            'items' => galleryPhoto(null),
        ])
        ->call('create')
        ->assertHasNoFormErrors();

    $item = GalleryItem::query()->sole();

    expect($item->alt_text)->toBe('')
        ->and($item->getFirstMedia('image')?->mime_type)->toBe('image/webp');
});

test('publishing needs at least one photo but a draft does not', function (): void {
    Livewire::test(CreateGallery::class)
        ->fillForm(['title' => 'Kosong', 'status' => CmsPublicationStatus::Published, 'items' => []])
        ->call('create')
        ->assertHasFormErrors(['items']);

    Livewire::test(CreateGallery::class)
        ->fillForm(['title' => 'Kosong', 'status' => CmsPublicationStatus::Draft, 'items' => []])
        ->call('create')
        ->assertHasNoFormErrors();

    expect(Gallery::query()->count())->toBe(1);
});

test('a photo entry without a file is rejected', function (): void {
    Livewire::test(CreateGallery::class)
        ->fillForm(['items' => []])
        ->fillForm([
            'title' => 'Tanpa berkas',
            'status' => CmsPublicationStatus::Draft,
            'items' => ['photo' => ['image' => [], 'alt_text' => 'Foto', 'caption' => null]],
        ])
        ->call('create')
        ->assertHasFormErrors(['items.photo.image']);

    expect(Gallery::query()->count())->toBe(0);
});

test('galleries with the same title get different web addresses', function (): void {
    Gallery::factory()->create(['tenant_id' => $this->tenant->id, 'title' => 'Latihan', 'slug' => 'latihan']);

    Livewire::test(CreateGallery::class)
        ->fillForm(['title' => 'Latihan', 'status' => CmsPublicationStatus::Draft, 'items' => []])
        ->assertSchemaStateSet(['slug' => 'latihan-2'])
        ->call('create')
        ->assertHasNoFormErrors();

    expect(Gallery::query()->where('slug', 'latihan-2')->exists())->toBeTrue();
});

test('a published gallery can be edited and keeps its web address', function (): void {
    Livewire::test(CreateGallery::class)
        ->fillForm(['items' => []])
        ->fillForm(['title' => 'Juara', 'status' => CmsPublicationStatus::Published, 'items' => galleryPhoto()])
        ->call('create')
        ->assertHasNoFormErrors();
    $gallery = Gallery::query()->sole();

    Livewire::test(EditGallery::class, ['record' => $gallery->getRouteKey()])
        ->assertSee('Foto tersimpan')
        ->assertSee($gallery->items()->sole()->getFirstMedia('image')->file_name, escape: false)
        ->fillForm(['title' => 'Juara Satu'])
        ->call('save')
        ->assertHasNoFormErrors();

    expect($gallery->fresh()->title)->toBe('Juara Satu')
        ->and($gallery->fresh()->slug)->toBe('juara')
        ->and($gallery->items()->sole()->getFirstMedia('image'))->not->toBeNull();
});

test('a future schedule is labelled as scheduled in the list', function (): void {
    $gallery = Gallery::factory()->create([
        'tenant_id' => $this->tenant->id,
        'status' => CmsPublicationStatus::Published,
        'published_at' => now()->addWeek(),
    ]);

    Livewire::test(ListGalleries::class)
        ->assertTableColumnFormattedStateSet('status', 'Terjadwal', $gallery)
        ->assertTableFilterExists('status');
});
