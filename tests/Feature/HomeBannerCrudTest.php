<?php

use App\Filament\App\Resources\HomeBanners\Pages\ManageHomeBanners;
use App\Models\HomeBanner;
use App\Models\Permission;
use App\Models\Role;
use App\Models\Tenant;
use App\Models\User;
use Filament\Actions\Testing\TestAction;
use Filament\Facades\Filament;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;

beforeEach(function (): void {
    Storage::fake('s3');
    $this->seed();
    Filament::setCurrentPanel(Filament::getPanel('ssb'));
});

function homeBannerUser(string $roleCode = 'admin', array $permissions = []): User
{
    $tenant = Tenant::query()->where('slug', 'development')->firstOrFail();
    $user = User::factory()->create(['tenant_id' => $tenant->id]);

    if ($permissions === []) {
        $user->roles()->attach(Role::query()->where('tenant_id', $tenant->id)->where('code', $roleCode)->value('id'));

        return $user;
    }

    $role = Role::factory()->create(['tenant_id' => $tenant->id, 'code' => $roleCode]);
    $role->permissions()->attach(Permission::query()->whereIn('code', $permissions)->pluck('id')->all());
    $user->roles()->attach($role->id);

    return $user;
}

/** @param array<string, mixed> $attributes */
function homeBannerFor(User $user, array $attributes = []): HomeBanner
{
    $path = 'home-banners/' . fake()->uuid() . '.webp';
    Storage::disk('s3')->put($path, 'image');

    return HomeBanner::factory()->create(['tenant_id' => $user->tenant_id, 'image_path' => $path, ...$attributes]);
}

test('a banner can be created with an uploaded image and is scoped to the tenant', function (): void {
    $admin = homeBannerUser();

    Livewire::actingAs($admin)
        ->test(ManageHomeBanners::class)
        ->callAction('create', [
            'image_path' => [UploadedFile::fake()->image('banner.jpg', 1200, 400)],
            'description_id' => '<p>Pendaftaran dibuka.</p>',
            'sort_order' => 2,
            'is_active' => true,
        ])
        ->assertHasNoActionErrors();

    $banner = HomeBanner::query()->where('tenant_id', $admin->tenant_id)->firstOrFail();

    expect($banner->image_path)->toStartWith('home-banners/')->toEndWith('.webp')
        ->and($banner->description_id)->toContain('Pendaftaran dibuka.')
        ->and($banner->sort_order)->toBe(2);
});

test('the image is required when creating a banner', function (): void {
    Livewire::actingAs(homeBannerUser())
        ->test(ManageHomeBanners::class)
        ->callAction('create', ['sort_order' => 0])
        ->assertHasActionErrors(['image_path' => 'required']);
});

test('editing a banner prefills and keeps its description', function (): void {
    $admin = homeBannerUser();
    $banner = homeBannerFor($admin, ['description' => '<p>Deskripsi lama.</p>']);

    $component = Livewire::actingAs($admin)
        ->test(ManageHomeBanners::class)
        ->mountAction(TestAction::make('edit')->table($banner));

    expect(json_encode($component->instance()->mountedActions[0]['data']['description_id'] ?? null))
        ->toContain('Deskripsi lama.');

    $component->callMountedAction()->assertHasNoActionErrors();

    expect($banner->refresh()->description_id)->toContain('Deskripsi lama.');
});

test('an emptied display order falls back to zero instead of failing', function (): void {
    $admin = homeBannerUser();
    $banner = homeBannerFor($admin, ['sort_order' => 5]);

    Livewire::actingAs($admin)
        ->test(ManageHomeBanners::class)
        ->callAction(TestAction::make('edit')->table($banner), ['sort_order' => null])
        ->assertHasNoActionErrors();

    expect($banner->refresh()->sort_order)->toBe(0);
});

test('the display order rejects values outside the allowed range', function (mixed $value): void {
    $admin = homeBannerUser();
    $banner = homeBannerFor($admin);

    Livewire::actingAs($admin)
        ->test(ManageHomeBanners::class)
        ->callAction(TestAction::make('edit')->table($banner), ['sort_order' => $value])
        ->assertHasActionErrors(['sort_order']);
})->with([-1, 10000, 3000000000]);

test('the display order column can be sorted in both directions', function (): void {
    $admin = homeBannerUser();
    $first = homeBannerFor($admin, ['sort_order' => 1]);
    $last = homeBannerFor($admin, ['sort_order' => 9]);

    Livewire::actingAs($admin)
        ->test(ManageHomeBanners::class)
        ->assertCanSeeTableRecords([$first, $last], inOrder: true)
        ->sortTable('sort_order', 'desc')
        ->assertCanSeeTableRecords([$last, $first], inOrder: true);
});

test('a user who may only view banners cannot change or delete them', function (): void {
    $viewer = homeBannerUser('banner-viewer', ['home_banner.view']);
    $banner = homeBannerFor($viewer);

    Livewire::actingAs($viewer)
        ->test(ManageHomeBanners::class)
        ->assertCanSeeTableRecords([$banner])
        ->assertActionHidden('create')
        ->assertActionHidden(TestAction::make('edit')->table($banner))
        ->assertActionHidden(TestAction::make('delete')->table($banner))
        ->assertActionHidden(TestAction::make('delete')->table()->bulk())
        ->assertActionHidden(TestAction::make('activateBanners')->table()->bulk());
});

test('an admin cannot see banners that belong to another tenant', function (): void {
    $admin = homeBannerUser();
    $foreign = HomeBanner::factory()->create(['tenant_id' => Tenant::factory()]);

    Livewire::actingAs($admin)
        ->test(ManageHomeBanners::class)
        ->assertCanNotSeeTableRecords([$foreign]);
});
