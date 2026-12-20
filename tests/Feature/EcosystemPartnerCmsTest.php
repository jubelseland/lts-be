<?php

use App\Filament\Lts\Resources\Cms\EcosystemPartners\Pages\CreateEcosystemPartner;
use App\Models\EcosystemPartner;
use App\Models\LtsPermission;
use App\Models\LtsRole;
use App\Models\LtsUser;
use App\Services\LtsAuthorizationSynchronizer;
use App\Support\LtsPermissionCatalog;
use Filament\Facades\Filament;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Livewire\Livewire;

function ecosystemPartnerActor(string $permission): LtsUser
{
    app(LtsAuthorizationSynchronizer::class)->sync();

    $actor = LtsUser::factory()->create();
    $role = LtsRole::factory()->create();
    $role->permissions()->attach(LtsPermission::query()->where('key', $permission)->value('id'));
    $actor->roles()->attach($role->getKey());

    return $actor;
}

test('an ecosystem partner logo is compressed to WebP on S3 when uploaded', function (): void {
    Storage::fake('s3');
    $this->actingAs(ecosystemPartnerActor('cms.ecosystem-partners.manage'), 'lts');
    Filament::setCurrentPanel(Filament::getPanel('lts'));

    Livewire::test(CreateEcosystemPartner::class)
        ->fillForm([
            'name' => 'Mitra Uji',
            'logo' => UploadedFile::fake()->image('logo.png', 600, 200),
            'is_active' => true,
            'sort_order' => 1,
        ])
        ->call('create')
        ->assertHasNoFormErrors();

    $media = EcosystemPartner::query()->where('name', 'Mitra Uji')->firstOrFail()->getFirstMedia('logo');

    expect($media)->not->toBeNull()
        ->and($media->disk)->toBe('s3')
        ->and($media->mime_type)->toBe('image/webp')
        ->and($media->file_name)->toEndWith('.webp');

    Storage::disk('s3')->assertExists($media->getPathRelativeToRoot());
});

test('an ecosystem partner cannot be saved without a logo', function (): void {
    Storage::fake('s3');
    $this->actingAs(ecosystemPartnerActor('cms.ecosystem-partners.manage'), 'lts');
    Filament::setCurrentPanel(Filament::getPanel('lts'));

    Livewire::test(CreateEcosystemPartner::class)
        ->fillForm(['name' => 'Tanpa Logo'])
        ->call('create')
        ->assertHasFormErrors(['logo' => 'required']);
});

test('a user without the manage permission cannot open the create form', function (): void {
    $this->actingAs(ecosystemPartnerActor('cms.view'), 'lts')->get('/lts/cms/ecosystem-partners/create')->assertForbidden();
});

test('a user with the manage permission can open the create form', function (): void {
    $this->actingAs(ecosystemPartnerActor('cms.ecosystem-partners.manage'), 'lts')->get('/lts/cms/ecosystem-partners/create')->assertOk();
});

test('the retired sponsor permission is gone from the catalog and the content admin role', function (): void {
    $keys = array_column(LtsPermissionCatalog::permissions(), 'key');

    expect($keys)->toContain('cms.ecosystem-partners.manage')->not->toContain('cms.sponsors.manage')
        ->and(LtsPermissionCatalog::roles()['content-admin']['permissions'])->toContain('cms.ecosystem-partners.manage');
});

test('the migration keeps strip sponsors as partners and drops section-only sponsors', function (): void {
    $migration = require database_path('migrations/2026_12_15_062922_replace_sponsors_with_ecosystem_partners.php');
    $migration->down();

    DB::table('sponsors')->insert([
        ['id' => (string) Str::uuid(), 'name' => 'Di Strip', 'is_active' => true, 'show_in_ecosystem_strip' => true, 'show_in_sponsors_section' => false, 'sort_order' => 1, 'created_at' => now(), 'updated_at' => now()],
        ['id' => (string) Str::uuid(), 'name' => 'Hanya Sponsor', 'is_active' => true, 'show_in_ecosystem_strip' => false, 'show_in_sponsors_section' => true, 'sort_order' => 2, 'created_at' => now(), 'updated_at' => now()],
    ]);
    DB::table('lts_permissions')->where('key', 'cms.ecosystem-partners.manage')->delete();
    LtsPermission::query()->create(['key' => 'cms.sponsors.manage', 'label' => 'Manage sponsors', 'permission_group' => 'CMS']);

    $migration->up();

    expect(Schema::hasTable('sponsors'))->toBeFalse()
        ->and(EcosystemPartner::query()->pluck('name')->all())->toBe(['Di Strip'])
        ->and(LtsPermission::query()->where('key', 'cms.sponsors.manage')->exists())->toBeFalse()
        ->and(LtsPermission::query()->where('key', 'cms.ecosystem-partners.manage')->exists())->toBeTrue();
});
