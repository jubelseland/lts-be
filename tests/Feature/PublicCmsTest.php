<?php

use App\Enums\CmsPublicationStatus;
use App\Models\Banner;
use App\Models\EcosystemPartner;
use App\Models\LtsRole;
use App\Models\LtsUser;
use App\Models\NewsArticle;
use App\Models\NewsCategory;
use App\Models\Page;
use App\Services\LtsAuthorizationSynchronizer;
use App\Support\CmsPublicUrl;
use App\Support\NewsArticles;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

function attachCmsTestImage(object $model, string $collection, string $name): void
{
    $file = UploadedFile::fake()->image($name, 200, 120);
    $model->addMedia($file)->usingFileName($name)->toMediaCollection($collection);
}

function makePublishedPublicArticle(array $attributes = []): NewsArticle
{
    $category = NewsCategory::factory()->create();

    return NewsArticle::factory()->for($category)->create(array_merge([
        'title' => 'Verified CMS Article',
        'slug' => 'verified-cms-article',
        'excerpt' => 'CMS supplied description',
        'content' => ['type' => 'doc', 'content' => [['type' => 'paragraph', 'content' => [['type' => 'text', 'text' => 'Rendered CMS body']]]]],
        'status' => CmsPublicationStatus::Published,
        'published_at' => now()->subMinute(),
    ], $attributes));
}

test('public news index and detail read only currently published CMS content', function (): void {
    $article = makePublishedPublicArticle(['seo_title' => 'Search Title']);
    $draft = NewsArticle::factory()->for($article->category)->create(['slug' => 'hidden-draft']);
    $future = NewsArticle::factory()->for($article->category)->create([
        'slug' => 'hidden-future', 'status' => CmsPublicationStatus::Published, 'published_at' => now()->addDay(),
    ]);
    $archived = NewsArticle::factory()->for($article->category)->create([
        'slug' => 'hidden-archived', 'status' => CmsPublicationStatus::Archived, 'published_at' => now()->subDay(),
    ]);

    $this->get('/news')->assertOk()->assertSee('Verified CMS Article')->assertDontSee($draft->title)->assertDontSee($future->title)->assertDontSee($archived->title);
    $this->get('/news/verified-cms-article')->assertOk()
        ->assertSee('<title>Verified CMS Article</title>', false)
        ->assertSee('Rendered CMS body')
        ->assertSee('<link rel="canonical" href="' . url('/news/verified-cms-article') . '">', false)
        ->assertDontSee('script>alert', false);

    foreach ([$draft, $future, $archived] as $hidden) {
        $this->get('/news/' . $hidden->slug)->assertNotFound();
    }
});

test('legacy news URLs redirect only for visible CMS or exact known historical slugs', function (): void {
    makePublishedPublicArticle(['slug' => 'redirected-cms-article']);

    $this->get('/berita/redirected-cms-article')->assertMovedPermanently()->assertRedirect('/news/redirected-cms-article');
    $this->get('/berita/liga-topskor-national-championship-2026')->assertMovedPermanently()->assertRedirect('/news/liga-topskor-national-championship-2026');
    $this->get('/berita/unknown-editorial-slug')->assertNotFound();
    $this->get('/news/unknown-editorial-slug')->assertNotFound();
    expect(NewsArticles::find('unknown-editorial-slug'))->toBeNull();
});

test('active categories are listable while an article remains readable after its category is deactivated', function (): void {
    $activeCategory = NewsCategory::factory()->create(['name' => 'Active News', 'slug' => 'active-news']);
    $inactiveCategory = NewsCategory::factory()->create(['name' => 'Inactive News', 'slug' => 'inactive-news', 'is_active' => false]);
    $activeArticle = NewsArticle::factory()->for($activeCategory)->create([
        'title' => 'Active category story', 'status' => CmsPublicationStatus::Published, 'published_at' => now()->subMinute(),
    ]);
    $historicalArticle = NewsArticle::factory()->for($inactiveCategory)->create([
        'title' => 'Historical category story', 'status' => CmsPublicationStatus::Published, 'published_at' => now()->subMinute(),
    ]);

    $this->get('/news/category/active-news')->assertOk()->assertSee('Active category story');
    $this->get('/news/category/inactive-news')->assertNotFound();
    $this->get('/news/' . $historicalArticle->slug)->assertOk()->assertSee('Historical category story');
    $this->get('/news/' . $activeArticle->slug)->assertOk();
});

test('public page resolver exposes only published pages and leaves reserved routes to the application', function (): void {
    Page::factory()->create([
        'title' => 'About LTS', 'slug' => 'about', 'seo_title' => 'About Liga Top Skor',
        'content' => ['type' => 'doc', 'content' => [['type' => 'paragraph', 'content' => [['type' => 'text', 'text' => 'About page body']]]]],
        'status' => CmsPublicationStatus::Published, 'published_at' => now()->subMinute(),
    ]);
    $draft = Page::factory()->create(['slug' => 'draft-page']);
    Page::factory()->create(['slug' => 'future-page', 'status' => CmsPublicationStatus::Published, 'published_at' => now()->addDay()]);
    Page::factory()->create(['slug' => 'archived-page', 'status' => CmsPublicationStatus::Archived, 'published_at' => now()->subDay()]);

    $this->get('/about')->assertOk()->assertSee('About page body')->assertSee('<title>About LTS</title>', false);
    $this->get('/draft-page')->assertNotFound();
    $this->get('/future-page')->assertNotFound();
    $this->get('/archived-page')->assertNotFound();
    $this->get('/lts')->assertRedirect('/app/login');
});

test('authorized LTS editors can preview draft pages without exposing them to the public', function (): void {
    app(LtsAuthorizationSynchronizer::class)->sync();
    $editor = LtsUser::factory()->create();
    $contentAdminRole = LtsRole::query()->where('key', 'content-admin')->firstOrFail();
    $editor->roles()->attach($contentAdminRole->getKey());
    $page = Page::factory()->create([
        'title' => 'Private draft page',
        'slug' => 'private-draft-page',
        'content' => ['type' => 'doc', 'content' => [['type' => 'paragraph', 'content' => [['type' => 'text', 'text' => 'Draft page preview content']]]]],
        'status' => CmsPublicationStatus::Draft,
        'published_at' => null,
    ]);

    $this->actingAs($editor, 'lts')
        ->get(route('cms.page.preview', ['slug' => $page->slug]))
        ->assertOk()
        ->assertSee('Pratinjau CMS. Halaman ini hanya dapat dibuka oleh tim LTS; draf tidak tampil untuk publik.')
        ->assertSee('<meta name="robots" content="noindex,nofollow">', false)
        ->assertSee('Draft page preview content');

    $this->get('/' . $page->slug)->assertNotFound();
});

test('homepage shows only current banners and ecosystem partners without a gallery or sponsor section', function (): void {
    Storage::fake('public');
    $visibleBanner = Banner::factory()->create(['title' => 'Current CMS banner', 'sort_order' => 1]);
    attachCmsTestImage($visibleBanner, 'image', 'banner.jpg');
    $futureBanner = Banner::factory()->create(['title' => 'Future CMS banner', 'starts_at' => now()->addDay()]);
    attachCmsTestImage($futureBanner, 'image', 'future-banner.jpg');
    $expiredBanner = Banner::factory()->create(['title' => 'Expired CMS banner', 'ends_at' => now()->subDay()]);
    attachCmsTestImage($expiredBanner, 'image', 'expired-banner.jpg');
    $expiredPartner = EcosystemPartner::factory()->create(['name' => 'Expired Partner', 'ends_at' => now()->subDay()]);
    attachCmsTestImage($expiredPartner, 'logo', 'expired-partner.jpg');
    $futurePartner = EcosystemPartner::factory()->create(['name' => 'Future Partner', 'starts_at' => now()->addDay()]);
    attachCmsTestImage($futurePartner, 'logo', 'future-partner.jpg');
    $visiblePartner = EcosystemPartner::factory()->create(['name' => 'Visible Partner']);
    attachCmsTestImage($visiblePartner, 'logo', 'partner.jpg');

    $this->get('/')->assertOk()->assertSee('Current CMS banner')->assertDontSee('Future CMS banner')->assertDontSee('Expired CMS banner')
        ->assertSee('Visible Partner')->assertDontSee('Expired Partner')->assertDontSee('Future Partner')
        ->assertDontSee('Mitra Liga TopSkor')
        ->assertDontSee('Galeri')
        ->assertDontSee('Piala Menpora Grassroots Youth Cup 2026');
});

test('legacy static article lookup does not map arbitrary slugs to an article', function (): void {
    expect(NewsArticles::find('unknown'))->toBeNull()
        ->and(NewsArticles::find('liga-topskor-national-championship-2026')['id'])->toBe(1);
});

test('public rich content is emitted only through the sanitized CMS renderer', function (): void {
    $article = makePublishedPublicArticle([
        'content' => ['type' => 'doc', 'content' => [['type' => 'paragraph', 'content' => [['type' => 'text', 'text' => '<script>alert(1)</script>Safe text']]]]],
    ]);

    $this->get('/news/' . $article->slug)->assertOk()->assertSee('Safe text')->assertDontSee('<script>alert(1)</script>', false)->assertDontSee('onerror=', false);
});

test('CMS metadata is escaped before it reaches the public document head', function (): void {
    $article = makePublishedPublicArticle([
        'title' => '<script>alert(1)</script> & "news"',
        'slug' => 'escaped-cms-metadata',
        'excerpt' => '<script>alert(2)</script> & "description"',
    ]);

    $this->get('/news/' . $article->slug)
        ->assertOk()
        ->assertSee('<title>&lt;script&gt;alert(1)&lt;/script&gt; &amp; &quot;news&quot;</title>', false)
        ->assertSee('<meta name="description" content="&lt;script&gt;alert(2)&lt;/script&gt; &amp; &quot;description&quot;">', false)
        ->assertDontSee('<title><script>alert(1)</script>', false);
});

test('unsafe CMS destinations are not rendered as public links', function (): void {
    $urlPolicy = app(CmsPublicUrl::class);
    expect($urlPolicy->safeHref('javascript:alert(1)'))->toBeNull()
        ->and($urlPolicy->safeHref('//attacker.example'))->toBeNull()
        ->and($urlPolicy->safeHref('/news'))->toBe('/news')
        ->and($urlPolicy->safeHref('https://example.com'))->toBe('https://example.com');
});

test('homepage stays usable when no CMS banners are visible', function (): void {
    $this->get('/')->assertOk()->assertSee('Platform Digital')->assertDontSee('aria-label="Banner Beranda Liga TopSkor"', false);
});
