<?php

use App\Filament\Lts\Resources\Cms\Banners\Pages\CreateBanner;
use App\Filament\Lts\Resources\Cms\Banners\Pages\EditBanner;
use App\Filament\Lts\Resources\Cms\EcosystemPartners\Pages\CreateEcosystemPartner;
use App\Filament\Lts\Resources\Cms\EcosystemPartners\Pages\EditEcosystemPartner;
use App\Filament\Lts\Resources\Cms\NewsArticles\Pages\ListNewsArticles;
use App\Filament\Lts\Resources\Cms\Pages\Pages\EditPage;
use App\Models\Banner;
use App\Models\EcosystemPartner;
use App\Models\LtsPermission;
use App\Models\LtsRole;
use App\Models\LtsUser;
use App\Models\NewsArticle;
use App\Models\NewsCategory;
use App\Models\Page;
use App\Services\LtsAuthorizationSynchronizer;
use Carbon\CarbonImmutable;
use Filament\Facades\Filament;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;

function signInToCmsWith(string ...$permissions): void
{
    Storage::fake('s3');
    app(LtsAuthorizationSynchronizer::class)->sync();

    $actor = LtsUser::factory()->create();
    $role = LtsRole::factory()->create();

    foreach ($permissions as $permission) {
        $role->permissions()->attach(LtsPermission::query()->where('key', $permission)->value('id'));
    }

    $actor->roles()->attach($role->getKey());
    test()->actingAs($actor, 'lts');
    Filament::setCurrentPanel(Filament::getPanel('lts'));
}

function utc(?CarbonImmutable $moment): ?string
{
    return $moment?->utc()->format('Y-m-d H:i');
}

it('stores a banner window typed in WIB as the same moment in UTC', function (): void {
    signInToCmsWith('cms.banners.manage');

    Livewire::test(CreateBanner::class)
        ->fillForm([
            'title' => 'Banner WIB',
            'image' => UploadedFile::fake()->image('banner.jpg', 1600, 600),
            'alt_text' => 'Banner uji',
            'is_active' => true,
            'starts_at' => '2026-12-20 08:00:00',
            'ends_at' => '2026-12-31 23:30:00',
        ])
        ->call('create')
        ->assertHasNoFormErrors();

    $banner = Banner::query()->where('title', 'Banner WIB')->firstOrFail();

    expect(utc($banner->starts_at))->toBe('2026-12-20 01:00')
        ->and(utc($banner->ends_at))->toBe('2026-12-31 16:30');
});

it('shows a stored banner window back in WIB when editing', function (): void {
    signInToCmsWith('cms.banners.manage');
    $banner = Banner::factory()->create(['starts_at' => '2026-12-20 01:00:00', 'ends_at' => '2026-12-31 16:30:00']);

    Livewire::test(EditBanner::class, ['record' => $banner->getKey()])
        ->assertSet('data.starts_at', '2026-12-20 08:00')
        ->assertSet('data.ends_at', '2026-12-31 23:30');
});

it('stores an ecosystem partner window typed in WIB as the same moment in UTC', function (): void {
    signInToCmsWith('cms.ecosystem-partners.manage');

    Livewire::test(CreateEcosystemPartner::class)
        ->fillForm([
            'name' => 'Mitra WIB',
            'logo' => UploadedFile::fake()->image('logo.png', 600, 200),
            'is_active' => true,
            'starts_at' => '2026-12-20 08:00:00',
            'ends_at' => '2026-12-31 23:30:00',
        ])
        ->call('create')
        ->assertHasNoFormErrors();

    $partner = EcosystemPartner::query()->where('name', 'Mitra WIB')->firstOrFail();

    expect(utc($partner->starts_at))->toBe('2026-12-20 01:00')
        ->and(utc($partner->ends_at))->toBe('2026-12-31 16:30');

    Livewire::test(EditEcosystemPartner::class, ['record' => $partner->getKey()])
        ->assertSet('data.starts_at', '2026-12-20 08:00')
        ->assertSet('data.ends_at', '2026-12-31 23:30');
});

it('rejects an end before the start in the same WIB frame', function (): void {
    signInToCmsWith('cms.ecosystem-partners.manage');

    Livewire::test(CreateEcosystemPartner::class)
        ->fillForm([
            'name' => 'Mitra Terbalik',
            'logo' => UploadedFile::fake()->image('logo.png', 600, 200),
            'starts_at' => '2026-12-20 08:00:00',
            'ends_at' => '2026-12-20 07:00:00',
        ])
        ->call('create')
        ->assertHasFormErrors(['ends_at']);
});

it('stores a page schedule typed in WIB, also through autosave', function (): void {
    signInToCmsWith('cms.pages.manage');
    $page = Page::factory()->create();

    $component = Livewire::test(EditPage::class, ['record' => $page->getKey()])
        ->set('data.published_at', '2026-12-20 09:00:00');

    expect(utc($page->refresh()->published_at))->toBe('2026-12-20 02:00');

    $component->call('save')->assertHasNoFormErrors();

    expect(utc($page->refresh()->published_at))->toBe('2026-12-20 02:00');
});

it('filters the news list by WIB calendar days', function (): void {
    signInToCmsWith('cms.news.manage');
    $category = NewsCategory::factory()->create();
    // 21 Dec 05:00 WIB is still 20 Dec 22:00 in UTC.
    $earlyMorningWib = NewsArticle::factory()->for($category, 'category')->create(['published_at' => '2026-12-20 22:00:00']);
    $previousEvening = NewsArticle::factory()->for($category, 'category')->create(['published_at' => '2026-12-20 16:59:00']);
    $nextMorning = NewsArticle::factory()->for($category, 'category')->create(['published_at' => '2026-12-21 17:00:00']);

    Livewire::test(ListNewsArticles::class)
        ->filterTable('published_between', ['from' => '2026-12-21', 'until' => '2026-12-21'])
        ->assertCanSeeTableRecords([$earlyMorningWib])
        ->assertCanNotSeeTableRecords([$previousEvening, $nextMorning]);
});

it('shows the publication date on the public pages in WIB', function (): void {
    $category = NewsCategory::factory()->create();
    // 05:00 WIB on 11 December, still 10 December in UTC.
    $article = NewsArticle::factory()->for($category, 'category')->create([
        'status' => 'published',
        'published_at' => '2026-12-10 22:00:00',
        'slug' => 'tanggal-wib',
        'content_sections' => [['heading' => 'Bagian', 'body' => ['type' => 'doc', 'content' => [['type' => 'paragraph', 'content' => [['type' => 'text', 'text' => 'Isi']]]]]]],
    ]);

    $this->get('/news/' . $article->slug)->assertOk()->assertSee('11 Desember 2026')->assertDontSee('10 Desember 2026');
    $this->get('/news')->assertOk()->assertSee('11 Des 2026')->assertDontSee('10 Des 2026');
});
