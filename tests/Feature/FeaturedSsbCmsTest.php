<?php

use App\Filament\Lts\Resources\Cms\FeaturedSsbs\Pages\ManageFeaturedSsbs as LtsManageFeaturedSsbs;
use App\Filament\Platform\Resources\FeaturedSsbs\Pages\ManageFeaturedSsbs as PlatformManageFeaturedSsbs;
use App\Models\FeaturedSsb;
use App\Models\LtsPermission;
use App\Models\LtsRole;
use App\Models\LtsUser;
use App\Models\PaymentMethod;
use App\Models\PlatformUser;
use App\Models\Tenant;
use App\Services\FeaturedSsbPreview;
use App\Services\LtsAuthorizationSynchronizer;
use App\Support\LtsPermissionCatalog;
use App\Support\TenantInitials;
use Database\Seeders\BinaBanuaSsbSeeder;
use Filament\Facades\Filament;
use Illuminate\Support\Facades\Cache;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;

function featuredSsbLtsActor(string $permission): LtsUser
{
    app(LtsAuthorizationSynchronizer::class)->sync();

    $actor = LtsUser::factory()->create();
    $role = LtsRole::factory()->create();
    $role->permissions()->attach(LtsPermission::query()->where('key', $permission)->value('id'));
    $actor->roles()->attach($role->getKey());

    return $actor;
}

/** @return list<string> */
function featuredSsbLandingSlugs(): array
{
    Cache::flush();

    return collect(test()->get('/')->assertOk()->viewData('ssbList'))
        ->where('is_featured', true)
        ->pluck('slug')
        ->all();
}

test('the landing page lists active SSBs automatically while none is curated', function (): void {
    Tenant::factory()->create(['slug' => 'ssb-otomatis', 'status' => 'active']);

    $response = $this->get('/')->assertOk();

    expect(collect($response->viewData('ssbList'))->pluck('slug'))->toContain('ssb-otomatis')
        ->and(collect($response->viewData('ssbList'))->where('is_featured', true))->toBeEmpty();
});

test('curated SSBs are flagged and ordered first on the landing page', function (): void {
    $first = Tenant::factory()->create(['slug' => 'ssb-pertama', 'status' => 'active']);
    $second = Tenant::factory()->create(['slug' => 'ssb-kedua', 'status' => 'active']);
    Tenant::factory()->create(['slug' => 'ssb-tidak-dipilih', 'status' => 'active']);
    FeaturedSsb::factory()->create(['tenant_id' => $second->getKey(), 'sort_order' => 1]);
    FeaturedSsb::factory()->create(['tenant_id' => $first->getKey(), 'sort_order' => 2]);

    Cache::flush();
    $slugs = collect($this->get('/')->assertOk()->viewData('ssbList'));

    expect($slugs->pluck('slug')->take(2)->all())->toBe(['ssb-kedua', 'ssb-pertama'])
        ->and($slugs->where('is_featured', true)->pluck('slug')->all())->toBe(['ssb-kedua', 'ssb-pertama'])
        ->and($slugs->pluck('slug'))->toContain('ssb-tidak-dipilih')
        ->and($slugs->pluck('slug'))->not->toContain('bina-banua');
});

test('inactive, expired, upcoming and suspended entries are not featured', function (): void {
    $live = Tenant::factory()->create(['slug' => 'ssb-tayang', 'status' => 'active']);
    FeaturedSsb::factory()->create(['tenant_id' => $live->getKey()]);
    FeaturedSsb::factory()->create(['tenant_id' => Tenant::factory()->create(['slug' => 'ssb-mati', 'status' => 'active'])->getKey(), 'is_active' => false]);
    FeaturedSsb::factory()->create(['tenant_id' => Tenant::factory()->create(['slug' => 'ssb-lewat', 'status' => 'active'])->getKey(), 'ends_at' => now()->subDay()]);
    FeaturedSsb::factory()->create(['tenant_id' => Tenant::factory()->create(['slug' => 'ssb-nanti', 'status' => 'active'])->getKey(), 'starts_at' => now()->addDay()]);
    FeaturedSsb::factory()->create(['tenant_id' => Tenant::factory()->create(['slug' => 'ssb-ditangguhkan', 'status' => 'suspended'])->getKey()]);

    expect(featuredSsbLandingSlugs())->toBe(['ssb-tayang']);
});

test('the landing page falls back to automatic listing when every curated entry is hidden', function (): void {
    Tenant::factory()->create(['slug' => 'ssb-otomatis', 'status' => 'active']);
    FeaturedSsb::factory()->create(['is_active' => false]);

    expect(featuredSsbLandingSlugs())->toBe([]);
});

test('curation changes reach the landing page without waiting for the list cache', function (): void {
    $tenant = Tenant::factory()->create(['slug' => 'ssb-baru-dipilih', 'status' => 'active']);
    expect(featuredSsbLandingSlugs())->toBe([]);

    $this->get('/');
    FeaturedSsb::factory()->create(['tenant_id' => $tenant->getKey()]);

    expect(collect($this->get('/')->viewData('ssbList'))->where('is_featured', true)->pluck('slug')->all())->toBe(['ssb-baru-dipilih']);
});

test('the landing page passes the display limit to the directory', function (): void {
    $this->get('/')->assertOk()->assertViewHas('ssbLimit', FeaturedSsb::LANDING_LIMIT);
});

function featuredSsbManageModal(): Testable
{
    return Livewire::test(LtsManageFeaturedSsbs::class)->mountAction('manageSsbs');
}

test('the modal opens with every featured SSB in its saved order and its boxes ticked', function (): void {
    $this->actingAs(featuredSsbLtsActor('cms.featured-ssbs.manage'), 'lts');
    Filament::setCurrentPanel(Filament::getPanel('lts'));
    $second = FeaturedSsb::factory()->create(['sort_order' => 2]);
    $first = FeaturedSsb::factory()->create(['sort_order' => 1]);

    $component = featuredSsbManageModal();

    expect(array_values($component->get('mountedActions.0.data.featured')))->toBe([$first->tenant_id, $second->tenant_id])
        ->and(array_values($component->get('mountedActions.0.data.tenant_ids')))->toBe([$first->tenant_id, $second->tenant_id]);
});

test('the header button says Tambah SSB while empty and Ubah once there is data', function (): void {
    $this->actingAs(featuredSsbLtsActor('cms.featured-ssbs.manage'), 'lts');
    Filament::setCurrentPanel(Filament::getPanel('lts'));

    Livewire::test(LtsManageFeaturedSsbs::class)
        ->assertActionHasLabel('manageSsbs', 'Tambah SSB');

    FeaturedSsb::factory()->create();

    Livewire::test(LtsManageFeaturedSsbs::class)
        ->assertActionHasLabel('manageSsbs', 'Ubah');
});

test('ticking SSBs saves them straight away at the bottom of the list in name order', function (): void {
    $existing = FeaturedSsb::factory()->create(['sort_order' => 5]);
    $budi = Tenant::factory()->create(['name' => 'SSB Budi', 'status' => 'active']);
    $andi = Tenant::factory()->create(['name' => 'SSB Andi', 'status' => 'active']);
    $this->actingAs(featuredSsbLtsActor('cms.featured-ssbs.manage'), 'lts');
    Filament::setCurrentPanel(Filament::getPanel('lts'));

    $component = featuredSsbManageModal()
        ->set('mountedActions.0.data.tenant_ids', [$existing->tenant_id, $budi->getKey(), $andi->getKey()]);

    expect(FeaturedSsb::query()->orderBy('sort_order')->pluck('tenant_id')->all())
        ->toBe([$existing->tenant_id, $andi->getKey(), $budi->getKey()])
        ->and(FeaturedSsb::query()->orderBy('sort_order')->pluck('sort_order')->all())->toBe([5, 6, 7])
        ->and(array_values($component->get('mountedActions.0.data.featured')))->toBe([$existing->tenant_id, $andi->getKey(), $budi->getKey()]);
});

test('unticking an SSB removes it from the list and the others keep their order', function (): void {
    $this->actingAs(featuredSsbLtsActor('cms.featured-ssbs.manage'), 'lts');
    Filament::setCurrentPanel(Filament::getPanel('lts'));
    $first = FeaturedSsb::factory()->create(['sort_order' => 1]);
    $removed = FeaturedSsb::factory()->create(['sort_order' => 2]);
    $last = FeaturedSsb::factory()->create(['sort_order' => 3]);

    featuredSsbManageModal()->set('mountedActions.0.data.tenant_ids', [$first->tenant_id, $last->tenant_id]);

    expect(FeaturedSsb::query()->orderBy('sort_order')->pluck('tenant_id')->all())->toBe([$first->tenant_id, $last->tenant_id])
        ->and(Tenant::query()->whereKey($removed->tenant_id)->exists())->toBeTrue();
});

test('dragging a card saves the new order straight away and the landing page follows it', function (): void {
    $this->actingAs(featuredSsbLtsActor('cms.featured-ssbs.manage'), 'lts');
    Filament::setCurrentPanel(Filament::getPanel('lts'));
    $first = FeaturedSsb::factory()->create(['sort_order' => 1, 'tenant_id' => Tenant::factory()->create(['slug' => 'ssb-satu', 'status' => 'active'])->getKey()]);
    $second = FeaturedSsb::factory()->create(['sort_order' => 2, 'tenant_id' => Tenant::factory()->create(['slug' => 'ssb-dua', 'status' => 'active'])->getKey()]);
    $third = FeaturedSsb::factory()->create(['sort_order' => 3, 'tenant_id' => Tenant::factory()->create(['slug' => 'ssb-tiga', 'status' => 'active'])->getKey()]);

    featuredSsbManageModal()->set('mountedActions.0.data.featured', [$third->tenant_id, $first->tenant_id, $second->tenant_id]);

    expect(FeaturedSsb::query()->orderBy('sort_order')->pluck('id')->all())
        ->toBe([$third->getKey(), $first->getKey(), $second->getKey()])
        ->and(featuredSsbLandingSlugs())->toBe(['ssb-tiga', 'ssb-satu', 'ssb-dua']);
});

test('clicking the cross on a card removes only that SSB and unticks its box', function (): void {
    $this->actingAs(featuredSsbLtsActor('cms.featured-ssbs.manage'), 'lts');
    Filament::setCurrentPanel(Filament::getPanel('lts'));
    $removed = FeaturedSsb::factory()->create(['sort_order' => 1]);
    $kept = FeaturedSsb::factory()->create(['sort_order' => 2]);

    $component = featuredSsbManageModal()->set('mountedActions.0.data.featured', [$kept->tenant_id]);

    expect(FeaturedSsb::query()->pluck('id')->all())->toBe([$kept->getKey()])
        ->and(FeaturedSsb::query()->value('sort_order'))->toBe(1)
        ->and(array_values($component->get('mountedActions.0.data.tenant_ids')))->toBe([$kept->tenant_id])
        ->and(Tenant::query()->whereKey($removed->tenant_id)->exists())->toBeTrue();
});

test('removing every card empties the list so the landing falls back to automatic listing', function (): void {
    $this->actingAs(featuredSsbLtsActor('cms.featured-ssbs.manage'), 'lts');
    Filament::setCurrentPanel(Filament::getPanel('lts'));
    FeaturedSsb::factory()->count(2)->create();

    featuredSsbManageModal()->set('mountedActions.0.data.featured', []);

    expect(FeaturedSsb::query()->count())->toBe(0);
});

test('dragging never creates rows it does not know and ticking refuses suspended SSBs', function (): void {
    $featured = FeaturedSsb::factory()->create(['sort_order' => 1]);
    $suspended = Tenant::factory()->create(['status' => 'suspended']);
    $stranger = Tenant::factory()->create(['status' => 'active']);
    $this->actingAs(featuredSsbLtsActor('cms.featured-ssbs.manage'), 'lts');
    Filament::setCurrentPanel(Filament::getPanel('lts'));

    featuredSsbManageModal()->set('mountedActions.0.data.featured', [$stranger->getKey(), $featured->tenant_id]);

    expect(FeaturedSsb::query()->pluck('tenant_id')->all())->toBe([$featured->tenant_id]);

    featuredSsbManageModal()->set('mountedActions.0.data.tenant_ids', [$featured->tenant_id, $suspended->getKey()]);

    expect(FeaturedSsb::query()->pluck('tenant_id')->all())->toBe([$featured->tenant_id]);
});

test('ticking another SSB keeps a suspended featured SSB on the list until it is removed with its cross', function (): void {
    $suspended = Tenant::factory()->create(['status' => 'suspended']);
    $inactiveRow = FeaturedSsb::factory()->create(['tenant_id' => $suspended->getKey(), 'sort_order' => 1]);
    $fresh = Tenant::factory()->create(['status' => 'active']);
    $this->actingAs(featuredSsbLtsActor('cms.featured-ssbs.manage'), 'lts');
    Filament::setCurrentPanel(Filament::getPanel('lts'));

    featuredSsbManageModal()->set('mountedActions.0.data.tenant_ids', [$fresh->getKey()]);

    expect(FeaturedSsb::query()->orderBy('sort_order')->pluck('tenant_id')->all())->toBe([$suspended->getKey(), $fresh->getKey()]);

    featuredSsbManageModal()->set('mountedActions.0.data.featured', [$fresh->getKey()]);

    expect(FeaturedSsb::query()->pluck('tenant_id')->all())->toBe([$fresh->getKey()])
        ->and(FeaturedSsb::query()->whereKey($inactiveRow->getKey())->exists())->toBeFalse();
});

test('a viewer cannot see the manage action', function (): void {
    $this->actingAs(featuredSsbLtsActor('cms.view'), 'lts');
    Filament::setCurrentPanel(Filament::getPanel('lts'));
    $record = FeaturedSsb::factory()->create();

    Livewire::test(LtsManageFeaturedSsbs::class)->assertActionHidden('manageSsbs');

    expect(FeaturedSsb::query()->whereKey($record->getKey())->exists())->toBeTrue();
});

test('the table is a read-only ordered list without drag handles or row actions', function (): void {
    $this->actingAs(featuredSsbLtsActor('cms.featured-ssbs.manage'), 'lts');
    Filament::setCurrentPanel(Filament::getPanel('lts'));
    $second = FeaturedSsb::factory()->create(['sort_order' => 2]);
    $first = FeaturedSsb::factory()->create(['sort_order' => 1]);

    Livewire::test(LtsManageFeaturedSsbs::class)
        ->assertCanSeeTableRecords([$first, $second], inOrder: true)
        ->assertSet('isTableReordering', false)
        ->assertDontSee('Hapus');
});

test('the preview lists the featured SSBs in the given order with their landing slot', function (): void {
    $a = Tenant::factory()->create(['name' => 'SSB A', 'status' => 'active']);
    $b = Tenant::factory()->create(['name' => 'SSB B', 'status' => 'active']);
    FeaturedSsb::factory()->create(['tenant_id' => $a->getKey(), 'sort_order' => 1]);
    FeaturedSsb::factory()->create(['tenant_id' => $b->getKey(), 'sort_order' => 2]);

    $saved = app(FeaturedSsbPreview::class)->build();
    $reordered = app(FeaturedSsbPreview::class)->build([$b->getKey(), $a->getKey()]);

    expect(collect($saved['items'])->pluck('name')->all())->toBe(['SSB A', 'SSB B'])
        ->and(collect($reordered['items'])->pluck('name')->all())->toBe(['SSB B', 'SSB A'])
        ->and(collect($reordered['items'])->pluck('position')->all())->toBe([1, 2])
        ->and($reordered['hidden_count'])->toBe(0);
});

test('the preview flags cards beyond the landing limit', function (): void {
    foreach (range(1, FeaturedSsb::LANDING_LIMIT + 1) as $position) {
        FeaturedSsb::factory()->create(['sort_order' => $position]);
    }

    $preview = app(FeaturedSsbPreview::class)->build(FeaturedSsb::query()->orderBy('sort_order')->pluck('tenant_id')->all());

    expect(collect($preview['items'])->last()['on_landing'])->toBeFalse()
        ->and($preview['hidden_count'])->toBe(1)
        ->and(view('filament.featured-ssbs.preview', ['preview' => $preview])->render())->toContain('di luar ' . FeaturedSsb::LANDING_LIMIT . ' teratas');
});

test('the preview explains the automatic fallback while nothing is chosen', function (): void {
    expect(view('filament.featured-ssbs.preview', ['preview' => app(FeaturedSsbPreview::class)->build()])->render())->toContain('menampilkan SSB terbaru secara otomatis');
});

test('the interactive preview renders draggable cards with a remove button wired to the form state', function (): void {
    $a = Tenant::factory()->create(['name' => 'SSB Kartu A', 'status' => 'active']);
    $b = Tenant::factory()->create(['name' => 'SSB Kartu B', 'status' => 'active']);
    FeaturedSsb::factory()->create(['tenant_id' => $a->getKey(), 'sort_order' => 1]);
    FeaturedSsb::factory()->create(['tenant_id' => $b->getKey(), 'sort_order' => 2]);

    $preview = app(FeaturedSsbPreview::class)->build([$b->getKey(), $a->getKey()]);
    $html = view('filament.featured-ssbs.preview', ['preview' => $preview, 'statePath' => 'mountedActions.0.data.featured'])->render();

    expect($html)
        ->toContain('x-sortable')
        ->toContain('x-sortable-handle')
        ->toContain('x-sortable-item="' . $b->getKey() . '"')
        ->toContain('mountedActions.0.data.featured')
        ->toContain('sortable.toArray()')
        ->toContain('Hapus SSB Kartu A dari landing')
        ->and(strpos($html, 'SSB Kartu B'))->toBeLessThan(strpos($html, 'SSB Kartu A'));

    expect(view('filament.featured-ssbs.preview', ['preview' => $preview])->render())->not->toContain('x-sortable');
});

test('the preview keeps inactive featured SSBs visible but outside the landing slots', function (): void {
    $active = Tenant::factory()->create(['name' => 'SSB Aktif', 'status' => 'active']);
    $suspended = Tenant::factory()->create(['name' => 'SSB Ditangguhkan', 'status' => 'suspended']);

    $preview = app(FeaturedSsbPreview::class)->build([$suspended->getKey(), $active->getKey()]);

    expect(collect($preview['items'])->pluck('position')->all())->toBe([null, 1])
        ->and(collect($preview['items'])->pluck('on_landing')->all())->toBe([false, true])
        ->and(view('filament.featured-ssbs.preview', ['preview' => $preview, 'statePath' => 'x'])->render())->toContain('Nonaktif');
});

test('an SSB without a logo gets its initials instead of another academy logo', function (): void {
    $tenant = Tenant::factory()->create(['name' => 'SSB Satria Muda Semarang', 'status' => 'active', 'logo_path' => null]);
    FeaturedSsb::factory()->create(['tenant_id' => $tenant->getKey()]);

    $preview = app(FeaturedSsbPreview::class)->build();
    $html = view('filament.featured-ssbs.preview', ['preview' => $preview])->render();

    expect($preview['items'][0]['logo'])->toBeNull()
        ->and($preview['items'][0]['initials'])->toBe('SM')
        ->and($html)->toContain('>SM</span>')->not->toContain('bb-logo');
});

test('initials skip the generic SSB prefix and fall back to a single letter', function (): void {
    expect(TenantInitials::from('SSB Satria Muda'))->toBe('SM')
        ->and(TenantInitials::from('Garuda Muda Jakarta'))->toBe('GM')
        ->and(TenantInitials::from('  ssb   bintang '))->toBe('B')
        ->and(TenantInitials::from('SSB'))->toBe('S')
        ->and(TenantInitials::from(null))->toBe('S');
});

test('the landing list gives an SSB without a logo its initials rather than a borrowed logo', function (): void {
    Cache::flush();
    $tenant = Tenant::factory()->create(['name' => 'SSB Elang Putih', 'status' => 'active', 'logo_path' => null]);

    $entry = collect($this->get('/')->assertOk()->viewData('ssbList'))->firstWhere('id', $tenant->getKey());

    expect($entry['logo'])->toBeNull()
        ->and($entry['initials'])->toBe('EP');
});

test('the list marks which rows reach the landing page', function (): void {
    $this->actingAs(featuredSsbLtsActor('cms.view'), 'lts');
    Filament::setCurrentPanel(Filament::getPanel('lts'));

    foreach (range(1, FeaturedSsb::LANDING_LIMIT + 1) as $position) {
        FeaturedSsb::factory()->create(['sort_order' => $position]);
    }

    FeaturedSsb::factory()->create(['sort_order' => 99, 'tenant_id' => Tenant::factory()->create(['status' => 'suspended'])->getKey()]);

    Livewire::test(LtsManageFeaturedSsbs::class)
        ->assertSee('Tampil di landing')
        ->assertSee('Di luar ' . FeaturedSsb::LANDING_LIMIT . ' teratas')
        ->assertSee('Tidak tampil (SSB nonaktif)');
});

test('a CMS viewer sees the list but cannot change it', function (): void {
    $this->actingAs(featuredSsbLtsActor('cms.view'), 'lts');
    Filament::setCurrentPanel(Filament::getPanel('lts'));
    $record = FeaturedSsb::factory()->create();

    Livewire::test(LtsManageFeaturedSsbs::class)
        ->assertCanSeeTableRecords([$record])
        ->assertActionHidden('manageSsbs');
});

test('a CMS viewer can open the LTS page', function (): void {
    $this->actingAs(featuredSsbLtsActor('cms.view'), 'lts')->get('/lts/cms/featured-ssbs')->assertOk();
});

test('an operator without any CMS permission cannot open the LTS page', function (): void {
    $this->actingAs(featuredSsbLtsActor('clubs.view'), 'lts')->get('/lts/cms/featured-ssbs')->assertForbidden();
});

test('Platform operators manage the same curated list as LTS', function (): void {
    $tenant = Tenant::factory()->create(['name' => 'SSB Dari Platform', 'status' => 'active']);
    $existing = FeaturedSsb::factory()->create();
    $this->actingAs(PlatformUser::factory()->create(), 'platform')->get('/platform/featured-ssbs')->assertOk();
    Filament::setCurrentPanel(Filament::getPanel('platform'));

    Livewire::test(PlatformManageFeaturedSsbs::class)
        ->assertCanSeeTableRecords([$existing])
        ->mountAction('manageSsbs')
        ->set('mountedActions.0.data.tenant_ids', [$existing->tenant_id, $tenant->getKey()]);

    expect(FeaturedSsb::query()->where('tenant_id', $tenant->getKey())->exists())->toBeTrue();

    Filament::setCurrentPanel(Filament::getPanel('lts'));
    $this->actingAs(featuredSsbLtsActor('cms.view'), 'lts');

    Livewire::test(LtsManageFeaturedSsbs::class)
        ->assertCanSeeTableRecords(FeaturedSsb::query()->get());
});

test('the manage permission is in the catalog and granted to the content admin role', function (): void {
    expect(array_column(LtsPermissionCatalog::permissions(), 'key'))->toContain('cms.featured-ssbs.manage')
        ->and(LtsPermissionCatalog::roles()['content-admin']['permissions'])->toContain('cms.featured-ssbs.manage');
});

test('the Bina Banua seeder registers an active SSB whose landing card links to its own website', function (): void {
    $this->seed(BinaBanuaSsbSeeder::class);
    $this->seed(BinaBanuaSsbSeeder::class);

    $tenant = Tenant::withLandingOnly()->where('slug', 'bina-banua')->sole();

    expect(Tenant::withLandingOnly()->where('slug', 'bina-banua')->count())->toBe(1)
        ->and($tenant->status)->toBe('active')
        ->and($tenant->external_url)->toBe('https://binnabanuafc.com/')
        ->and($tenant->logo_path)->toContain('bb-logo');

    Cache::flush();
    $entry = collect($this->get('/')->assertOk()->viewData('ssbList'))->firstWhere('slug', 'bina-banua');

    expect($entry['external_url'])->toBe('https://binnabanuafc.com/')
        ->and($entry['id'])->toBe((string) $tenant->getKey())
        ->and($entry['logo'])->toContain('bb-logo');
});

test('Bina Banua leads the automatic list and can be picked in the CMS like any other SSB', function (): void {
    Tenant::factory()->create(['slug' => 'ssb-lain', 'status' => 'active']);
    $this->seed(BinaBanuaSsbSeeder::class);
    $bina = Tenant::withLandingOnly()->where('slug', 'bina-banua')->sole();

    Cache::flush();
    expect(collect($this->get('/')->assertOk()->viewData('ssbList'))->first()['slug'])->toBe('bina-banua');

    $this->actingAs(featuredSsbLtsActor('cms.featured-ssbs.manage'), 'lts');
    Filament::setCurrentPanel(Filament::getPanel('lts'));

    featuredSsbManageModal()->set('mountedActions.0.data.tenant_ids', [$bina->getKey()]);

    expect(featuredSsbLandingSlugs())->toBe(['bina-banua']);
});

test('the seeder puts a newly registered Bina Banua first in an existing curated list without reordering it later', function (): void {
    $other = FeaturedSsb::factory()->create(['sort_order' => 1]);

    $this->seed(BinaBanuaSsbSeeder::class);
    $bina = Tenant::withLandingOnly()->where('slug', 'bina-banua')->sole();

    expect(FeaturedSsb::query()->orderBy('sort_order')->pluck('tenant_id')->all())->toBe([$bina->getKey(), $other->tenant_id]);

    FeaturedSsb::query()->where('tenant_id', $bina->getKey())->delete();
    $this->seed(BinaBanuaSsbSeeder::class);

    expect(FeaturedSsb::query()->where('tenant_id', $bina->getKey())->exists())->toBeFalse();
});

test('the seeder leaves an empty curated list empty so the landing keeps listing SSBs automatically', function (): void {
    $this->seed(BinaBanuaSsbSeeder::class);

    expect(FeaturedSsb::query()->count())->toBe(0);
});

test('Bina Banua is a showcase SSB hidden from every feature except the landing page and its CMS', function (): void {
    Tenant::factory()->create(['status' => 'active']);
    $this->seed(BinaBanuaSsbSeeder::class);
    $bina = Tenant::withLandingOnly()->where('slug', 'bina-banua')->sole();

    expect($bina->is_landing_only)->toBeTrue()
        ->and(Tenant::query()->where('slug', 'bina-banua')->exists())->toBeFalse()
        ->and(Tenant::query()->count())->toBe(1)
        ->and(Tenant::query()->find($bina->getKey()))->toBeNull()
        ->and(PaymentMethod::query()->where('tenant_id', $bina->getKey())->exists())->toBeFalse();

    $this->actingAs(featuredSsbLtsActor('cms.featured-ssbs.manage'), 'lts');
    Filament::setCurrentPanel(Filament::getPanel('lts'));

    $component = featuredSsbManageModal()->set('mountedActions.0.data.tenant_ids', [$bina->getKey()]);

    expect(FeaturedSsb::query()->where('tenant_id', $bina->getKey())->exists())->toBeTrue()
        ->and(featuredSsbLandingSlugs())->toBe(['bina-banua']);

    Livewire::test(LtsManageFeaturedSsbs::class)->assertCanSeeTableRecords(FeaturedSsb::query()->get());
});
