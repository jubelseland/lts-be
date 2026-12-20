<?php

use App\Enums\CmsPublicationStatus;
use App\Filament\Lts\Resources\Cms\NewsArticles\Pages\CreateNewsArticle;
use App\Models\Banner;
use App\Models\EcosystemPartner;
use App\Models\LtsPermission;
use App\Models\LtsRole;
use App\Models\LtsUser;
use App\Models\NewsArticle;
use App\Models\NewsCategory;
use App\Models\Page;
use App\Rules\ReservedCmsPageSlug;
use App\Services\CmsEditorialWorkflow;
use App\Services\LtsAuthorizationSynchronizer;
use App\Support\CmsMediaPolicy;
use App\Support\CmsSeoMetadata;
use Filament\Facades\Filament;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Symfony\Component\HttpKernel\Exception\HttpException;

test('published CMS records are visible only after their publication time', function (): void {
    $category = NewsCategory::factory()->create();

    $draft = NewsArticle::factory()->for($category)->create([
        'status' => CmsPublicationStatus::Draft,
        'published_at' => now()->subMinute(),
    ]);
    $future = NewsArticle::factory()->for($category)->create([
        'status' => CmsPublicationStatus::Published,
        'published_at' => now()->addDay(),
    ]);
    $published = NewsArticle::factory()->for($category)->create([
        'status' => CmsPublicationStatus::Published,
        'published_at' => now()->subMinute(),
    ]);
    $archived = NewsArticle::factory()->for($category)->create([
        'status' => CmsPublicationStatus::Archived,
        'published_at' => now()->subMinute(),
    ]);

    expect(NewsArticle::query()->published()->pluck('id')->all())
        ->toBe([$published->getKey()])
        ->not->toContain($draft->getKey(), $future->getKey(), $archived->getKey());
});

test('published pages use the same time-aware publication contract', function (): void {
    $publishedPage = Page::factory()->create([
        'status' => CmsPublicationStatus::Published,
        'published_at' => now()->subMinute(),
    ]);
    $futurePage = Page::factory()->create([
        'status' => CmsPublicationStatus::Published,
        'published_at' => now()->addDay(),
    ]);
    expect(Page::query()->published()->pluck('id')->all())->toBe([$publishedPage->getKey()])
        ->and(Page::query()->published()->pluck('id')->all())->not->toContain($futurePage->getKey());
});

test('application route slugs remain reserved for CMS pages', function (string $slug): void {
    $validator = Validator::make(['slug' => $slug], ['slug' => [new ReservedCmsPageSlug]]);

    expect($validator->fails())->toBeTrue();
})->with(['news', 'berita', 'competitions', 'matches', 'clubs', 'lts', 'platform', 'app', 'login', 'api', 'storage', 'ssb']);

test('about and contact are available as CMS page slugs without explicit route conflicts', function (string $slug): void {
    $validator = Validator::make(['slug' => $slug], ['slug' => [new ReservedCmsPageSlug]]);

    expect($validator->passes())->toBeTrue();
})->with(['about', 'contact']);

test('a non-reserved page slug is accepted by the shared validation rule', function (): void {
    $validator = Validator::make(['slug' => 'regulations'], ['slug' => [new ReservedCmsPageSlug]]);

    expect($validator->passes())->toBeTrue();
});

test('category, article, and page slugs are unique at the database boundary', function (): void {
    foreach ([NewsCategory::class, NewsArticle::class, Page::class] as $modelClass) {
        $modelClass::factory()->create(['slug' => 'shared-cms-slug']);

        expect(fn () => DB::transaction(fn () => $modelClass::factory()->create(['slug' => 'shared-cms-slug'])))
            ->toThrow(QueryException::class);
    }
});

test('CMS SEO metadata is generated from the title, excerpt, and content', function (): void {
    $article = NewsArticle::factory()->create([
        'title' => 'Article title', 'excerpt' => 'Editor supplied excerpt',
        'seo_title' => null, 'seo_description' => null,
    ]);
    $customPage = Page::factory()->create([
        'title' => 'Page title', 'excerpt' => 'Page excerpt',
        'seo_title' => 'Custom SEO title', 'seo_description' => 'Custom SEO description',
    ]);
    $contentFallbackPage = Page::factory()->create([
        'title' => 'Fallback page', 'excerpt' => null,
        'content' => ['type' => 'doc', 'content' => [['type' => 'paragraph', 'content' => [['type' => 'text', 'text' => 'Generated from page content']]]]],
    ]);

    expect(app(CmsSeoMetadata::class)->title($article))->toBe('Article title')
        ->and(app(CmsSeoMetadata::class)->description($article))->toBe('Editor supplied excerpt')
        ->and(app(CmsSeoMetadata::class)->title($customPage))->toBe('Page title')
        ->and(app(CmsSeoMetadata::class)->description($customPage))->toBe('Page excerpt')
        ->and(app(CmsSeoMetadata::class)->description($contentFallbackPage))->toBe('Generated from page content');
});

test('CMS editorial workflow publishes valid content and preserves a future schedule', function (): void {
    app(LtsAuthorizationSynchronizer::class)->sync();
    $actor = cmsActorWithPermission('cms.news.manage');
    $article = NewsArticle::factory()->create(['published_at' => now()->addDay()]);

    app(CmsEditorialWorkflow::class)->publish($article, $actor);

    expect($article->fresh()->status)->toBe(CmsPublicationStatus::Published)
        ->and($article->fresh()->published_at->greaterThan(now()))->toBeTrue()
        ->and(NewsArticle::query()->published()->whereKey($article->getKey())->exists())->toBeFalse();
});

test('CMS editorial workflow rejects incomplete content and requires LTS permissions', function (): void {
    app(LtsAuthorizationSynchronizer::class)->sync();
    $actor = cmsActorWithPermission('cms.news.manage');
    $article = NewsArticle::factory()->create(['content' => null]);

    expect(fn () => app(CmsEditorialWorkflow::class)->publish($article, $actor))
        ->toThrow(ValidationException::class);

    $unauthorized = LtsUser::factory()->create();
    expect(fn () => app(CmsEditorialWorkflow::class)->publish($article, $unauthorized))
        ->toThrow(HttpException::class);
});

test('banner and ecosystem partner visibility respects active state and scheduled boundaries', function (): void {
    $visible = Banner::factory()->create(['starts_at' => now()->subHour(), 'ends_at' => now()->addHour()]);
    $future = Banner::factory()->create(['starts_at' => now()->addHour()]);
    $inactive = EcosystemPartner::factory()->create(['is_active' => false]);
    $activePartner = EcosystemPartner::factory()->create();

    expect(Banner::query()->visible()->pluck('id')->all())->toContain($visible->getKey())->not->toContain($future->getKey())
        ->and(EcosystemPartner::query()->visible()->pluck('id')->all())->toContain($activePartner->getKey())->not->toContain($inactive->getKey());
});

test('CMS image uploads use the explicit public disk, size cap, and safe raster MIME allow-list', function (): void {
    expect(CmsMediaPolicy::STORAGE_DISK)->toBe('s3')
        ->and(CmsMediaPolicy::MAX_SIZE_KB)->toBe(5120)
        ->and(CmsMediaPolicy::MIME_TYPES)->toBe(['image/jpeg', 'image/png', 'image/webp'])
        ->not->toContain('image/svg+xml', 'image/gif');
});

test('CMS content routes are registered only inside LTS and are permission gated', function (): void {
    app(LtsAuthorizationSynchronizer::class)->sync();
    $editor = cmsActorWithPermission('cms.news.manage');
    $category = NewsCategory::factory()->create();
    NewsArticle::factory()->for($category)->create([
        'status' => CmsPublicationStatus::Published,
        'published_at' => now()->addDay(),
    ]);

    $this->actingAs($editor, 'lts')->get('/lts/cms/news-articles')->assertOk()->assertSee('Terjadwal');
    $this->actingAs($editor, 'lts')->get('/lts/cms/pages')->assertForbidden();
    $this->actingAs($editor, 'lts')->get('/platform/cms/news-articles')->assertNotFound();
    $this->actingAs($editor, 'lts')->get('/app/cms/news-articles')->assertNotFound();
});

test('LTS Super Admin can render each CMS creation form', function (): void {
    app(LtsAuthorizationSynchronizer::class)->sync();
    $superAdmin = LtsUser::factory()->create();
    $superAdmin->roles()->attach(LtsRole::query()->where('key', 'superadmin')->value('id'));
    $this->actingAs($superAdmin, 'lts');

    $this->get('/lts/cms/news-articles/create')->assertOk();
    $this->get('/lts/cms/pages/create')->assertOk();
    $this->get('/lts/cms/banners/create')->assertOk();
    $this->get('/lts/cms/ecosystem-partners/create')->assertOk();
    $this->get('/lts/cms/news-categories/create')->assertOk();

});

test('news created through the CMS is attributed to the current LTS user', function (): void {
    app(LtsAuthorizationSynchronizer::class)->sync();
    $actor = cmsActorWithPermission('cms.news.manage');
    $category = NewsCategory::factory()->create();
    $this->actingAs($actor, 'lts');
    Filament::setCurrentPanel(Filament::getPanel('lts'));

    Livewire::test(CreateNewsArticle::class)
        ->fillForm([
            'news_category_id' => $category->getKey(),
            'title' => 'Editorial author test',
            'slug' => 'editorial-author-test',
            'excerpt' => 'Short test summary.',
            'content_sections' => [[
                'heading' => 'Test section',
                'body' => ['type' => 'doc', 'content' => [['type' => 'paragraph', 'content' => [['type' => 'text', 'text' => 'Test content']]]]],
            ]],
        ])
        ->call('create')
        ->assertHasNoFormErrors();

    $article = NewsArticle::query()->where('slug', 'editorial-author-test')->firstOrFail();
    expect($article->author)->toBeInstanceOf(LtsUser::class)
        ->and($article->author_id)->toBe($actor->getKey());
});

test('cms view permission grants lists while leaving creation unavailable', function (): void {
    app(LtsAuthorizationSynchronizer::class)->sync();
    $viewer = cmsActorWithPermission('cms.view');

    $this->actingAs($viewer, 'lts')->get('/lts/cms/news-articles')->assertOk();
    $this->actingAs($viewer, 'lts')->get('/lts/cms/news-articles/create')->assertForbidden();
});

function cmsActorWithPermission(string $permissionKey): LtsUser
{
    $actor = LtsUser::factory()->create();
    $role = LtsRole::factory()->create();
    $permission = LtsPermission::query()->where('key', $permissionKey)->firstOrFail();
    $role->permissions()->attach($permission->getKey());
    $actor->roles()->attach($role->getKey());

    return $actor;
}
