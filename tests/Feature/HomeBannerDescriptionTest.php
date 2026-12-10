<?php

use App\Filament\App\Resources\HomeBanners\HomeBannerResource;
use App\Filament\App\Resources\HomeBanners\Pages\ManageHomeBanners;
use App\Models\HomeBanner;
use App\Models\Role;
use App\Models\Tenant;
use App\Models\User;
use App\Queries\PwaHomeQuery;
use App\Support\RichEditorStorage;
use Filament\Facades\Filament;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\RichEditor;
use Filament\Schemas\Components\Section;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;

test('banner description is stored and returned with an S3 image URL', function (): void {
    Storage::fake('s3');
    $tenant = Tenant::factory()->create();
    $user = User::factory()->create(['tenant_id' => $tenant->id]);
    $path = 'home-banners/banner.webp';
    Storage::disk('s3')->put($path, 'image');

    HomeBanner::factory()->create([
        'tenant_id' => $tenant->id,
        'image_path' => $path,
        'description' => ['id' => '<p>Informasi pendaftaran siswa baru.</p>', 'en' => '<p>Informasi pendaftaran siswa baru.</p>'],
    ]);

    $banner = app(PwaHomeQuery::class)->bannersFor($user)[0];

    expect($banner)
        ->toMatchArray([
            'image_path' => url(Storage::disk('s3')->url($path)),
            'description' => [
                'id' => '<p>Informasi pendaftaran siswa baru.</p>',
                'en' => '<p>Informasi pendaftaran siswa baru.</p>',
            ],
        ]);
});

test('banner upload uses the same compact path display as the tenant profile', function (): void {
    $upload = collect(HomeBannerResource::formComponents())
        ->flatMap(fn (Section $section): array => $section->getDefaultChildComponents())
        ->first(fn (mixed $component): bool => $component instanceof FileUpload);

    expect($upload)
        ->toBeInstanceOf(FileUpload::class)
        ->and($upload->getPanelLayout())->toBe('compact');
});

test('banner dashboard form provides the installed rich text editor for description', function (): void {
    $sections = collect(HomeBannerResource::formComponents())
        ->filter(fn (mixed $component): bool => $component instanceof Section);

    expect($sections
        ->flatMap(fn (Section $section): array => $section->getDefaultChildComponents())
        ->contains(fn (mixed $component): bool => $component instanceof RichEditor))
        ->toBeTrue();
});

test('banner list supports bulk status actions and organized form sections', function (): void {
    $this->seed();
    $tenant = Tenant::query()->where('slug', 'development')->firstOrFail();
    $admin = User::factory()->create(['tenant_id' => $tenant->id]);
    $admin->roles()->attach(Role::query()->where('tenant_id', $tenant->id)->where('code', 'admin')->value('id'));
    $banners = HomeBanner::factory()->count(2)->create(['tenant_id' => $tenant->id, 'is_active' => true]);

    Filament::setCurrentPanel(Filament::getPanel('ssb'));

    Livewire::actingAs($admin)
        ->test(ManageHomeBanners::class)
        ->assertTableBulkActionExists('activateBanners')
        ->assertTableBulkActionExists('deactivateBanners')
        ->assertTableBulkActionExists('delete')
        ->callTableBulkAction('deactivateBanners', $banners);

    expect(HomeBanner::query()->whereKey($banners->pluck('id'))->where('is_active', true)->count())->toBe(0)
        ->and(collect(HomeBannerResource::formComponents())->filter(fn (mixed $component): bool => $component instanceof Section))->toHaveCount(2);
});

test('banner list filters active and inactive banners', function (): void {
    $this->seed();
    $tenant = Tenant::query()->where('slug', 'development')->firstOrFail();
    $admin = User::factory()->create(['tenant_id' => $tenant->id]);
    $admin->roles()->attach(Role::query()->where('tenant_id', $tenant->id)->where('code', 'admin')->value('id'));
    $activeBanner = HomeBanner::factory()->create(['tenant_id' => $tenant->id, 'is_active' => true]);
    $inactiveBanner = HomeBanner::factory()->create(['tenant_id' => $tenant->id, 'is_active' => false]);

    Filament::setCurrentPanel(Filament::getPanel('ssb'));

    Livewire::actingAs($admin)
        ->test(ManageHomeBanners::class)
        ->assertTableFilterExists('is_active')
        ->filterTable('is_active', '1')
        ->assertCanSeeTableRecords([$activeBanner])
        ->assertCanNotSeeTableRecords([$inactiveBanner])
        ->filterTable('is_active', '0')
        ->assertCanSeeTableRecords([$inactiveBanner])
        ->assertCanNotSeeTableRecords([$activeBanner]);
});

test('banner detail API returns an active banner from the current tenant', function (): void {
    Storage::fake('s3');
    $tenant = Tenant::factory()->create();
    $studentRole = Role::factory()->create(['tenant_id' => $tenant->id, 'code' => 'siswa']);
    $user = User::factory()->create(['tenant_id' => $tenant->id]);
    $studentRole->users()->attach($user->id);
    $path = 'home-banners/detail.webp';
    Storage::disk('s3')->put($path, 'image');
    $banner = HomeBanner::factory()->create([
        'tenant_id' => $tenant->id,
        'image_path' => $path,
        'description' => '<p>Detail banner.</p>',
    ]);

    $this->withToken($user->createToken('banner-detail')->plainTextToken)
        ->getJson('/api/v1/pwa/home/banners/' . $banner->id)
        ->assertOk()
        ->assertJsonPath('data.id', $banner->id)
        ->assertJsonPath('data.description.id', '<p>Detail banner.</p>')
        ->assertJsonPath('data.image_path', url(Storage::disk('s3')->url($path)));
});

test('rich editor images use the shared webp S3 storage pipeline and API content is safe', function (): void {
    Storage::fake('s3');
    $path = RichEditorStorage::store(
        UploadedFile::fake()->image('editor-image.png'),
        'rich-editor/home-banners',
    );

    expect($path)->toStartWith('rich-editor/home-banners/')->toEndWith('.webp');
    Storage::disk('s3')->assertExists($path);
    expect(Storage::disk('s3')->mimeType($path))->toBe('image/webp');

    $content = RichEditorStorage::contentForApi('<script>alert(1)</script><p><img src="' . $path . '"></p>');

    expect($content)
        ->not->toContain('<script>')
        ->toContain(url(Storage::disk('s3')->url($path)));
});

test('removing or deleting a rich editor image removes its S3 object', function (): void {
    Storage::fake('s3');
    $oldPath = 'rich-editor/home-banners/old.webp';
    $newPath = 'rich-editor/home-banners/new.webp';
    Storage::disk('s3')->put($oldPath, 'old image');
    Storage::disk('s3')->put($newPath, 'new image');

    $banner = HomeBanner::factory()->create([
        'description' => '<p><img src="' . url(Storage::disk('s3')->url($oldPath)) . '" data-id="' . $oldPath . '"></p>',
    ]);

    $banner->update([
        'description' => '<p><img src="' . url(Storage::disk('s3')->url($newPath)) . '" data-id="' . $newPath . '"></p>',
    ]);

    Storage::disk('s3')->assertMissing($oldPath);
    Storage::disk('s3')->assertExists($newPath);

    $banner->delete();

    Storage::disk('s3')->assertMissing($newPath);
});
