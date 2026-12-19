<?php

use App\Enums\CmsPublicationStatus;
use App\Models\NewsArticle;
use App\Models\NewsCategory;
use App\Models\Tenant;
use App\Models\TenantCmsProfile;

test('robots.txt hides the admin panels and points to the sitemap', function (): void {
    $this->get('/robots.txt')
        ->assertOk()
        ->assertHeader('Content-Type', 'text/plain; charset=UTF-8')
        ->assertSee('Disallow: /app')
        ->assertSee('Disallow: /lts')
        ->assertSee('Disallow: /platform')
        ->assertSee('Sitemap: ' . route('sitemap'), false);
});

test('the sitemap lists public pages, published news, and published SSB pages only', function (): void {
    $category = NewsCategory::factory()->create();
    $published = NewsArticle::factory()->for($category)->create([
        'status' => CmsPublicationStatus::Published,
        'published_at' => now()->subMinute(),
    ]);
    $draft = NewsArticle::factory()->for($category)->create([
        'status' => CmsPublicationStatus::Draft,
        'published_at' => now()->subMinute(),
    ]);

    $publicTenant = Tenant::factory()->create(['slug' => 'ssb-publik', 'status' => 'active']);
    TenantCmsProfile::query()->create([
        'tenant_id' => $publicTenant->getKey(),
        'status' => CmsPublicationStatus::Published,
        'published_at' => now(),
    ]);
    $hiddenTenant = Tenant::factory()->create(['slug' => 'ssb-tersembunyi', 'status' => 'active']);

    $this->get('/sitemap.xml')
        ->assertOk()
        ->assertHeader('Content-Type', 'application/xml; charset=UTF-8')
        ->assertSee(route('home'), false)
        ->assertSee(route('news.index'), false)
        ->assertSee(route('news.detail', ['slug' => $published->slug]), false)
        ->assertDontSee(route('news.detail', ['slug' => $draft->slug]), false)
        ->assertSee(route('ssb.detail', ['slug' => 'ssb-publik']), false)
        ->assertDontSee(route('ssb.detail', ['slug' => $hiddenTenant->slug]), false);
});

test('marketing pages declare a default social image and only preload hero images on the landing page', function (): void {
    $this->get(route('home'))
        ->assertOk()
        ->assertSee('property="og:image"', false)
        ->assertSee('name="twitter:card"', false);

    $this->get(route('news.index'))
        ->assertOk()
        ->assertDontSee('rel="preload" href="' . asset('images/lts/bg.webp') . '"', false)
        ->assertDontSee('rel="prefetch" href="' . asset('images/lts/lapangan-1.jpeg') . '"', false);
});
