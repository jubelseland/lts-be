<?php

use App\Enums\CmsPublicationStatus;
use App\Models\NewsArticle;
use App\Models\Tenant;
use App\Models\TenantCmsProfile;

test('landing page renders the marketing news section', function (): void {
    Tenant::factory()->create([
        'name' => 'Akademi Contoh',
        'slug' => 'akademi-contoh',
    ]);

    $this->get('/')
        ->assertOk()
        ->assertSee('Platform Digital')
        ->assertSee('BERITA & ARTIKEL', false)
        ->assertSee('Akademi Contoh')
        ->assertSee('akademi-contoh')
        ->assertSee('id="news"', false);
});

test('SSB cards show trial information only when the published profile enables it', function (): void {
    $tenant = Tenant::factory()->create([
        'name' => 'Akademi Trial Contoh',
        'slug' => 'akademi-trial-contoh',
    ]);
    TenantCmsProfile::query()->create([
        'tenant_id' => $tenant->getKey(),
        'registration_open' => true,
        'trial_enabled' => true,
        'trial_duration_days' => 7,
        'status' => CmsPublicationStatus::Published,
        'published_at' => now(),
    ]);

    $this->get('/')
        ->assertOk()
        ->assertSee('&quot;trial_enabled&quot;:true', false)
        ->assertSee('&quot;trial_duration_days&quot;:7', false)
        ->assertSee('ssb.trial_enabled ? \'Daftar Trial\' : \'Daftar Akademi\'', false);
});

test('SSB cards keep the academy CTA when trial duration is not configured', function (): void {
    $tenant = Tenant::factory()->create(['slug' => 'akademi-trial-belum-diatur']);
    TenantCmsProfile::query()->create([
        'tenant_id' => $tenant->getKey(),
        'trial_enabled' => true,
        'trial_duration_days' => null,
        'status' => CmsPublicationStatus::Published,
        'published_at' => now(),
    ]);

    $this->get('/')
        ->assertOk()
        ->assertSee('&quot;trial_enabled&quot;:false', false)
        ->assertSee('&quot;trial_duration_days&quot;:null', false)
        ->assertSee('ssb.trial_enabled ? \'Daftar Trial\' : \'Daftar Akademi\'', false);
});

test('SSB cards show a closed registration state even when trial was configured', function (): void {
    $tenant = Tenant::factory()->create(['slug' => 'akademi-pendaftaran-tutup']);
    TenantCmsProfile::query()->create([
        'tenant_id' => $tenant->getKey(),
        'registration_open' => false,
        'trial_enabled' => true,
        'trial_duration_days' => 7,
        'status' => CmsPublicationStatus::Published,
        'published_at' => now(),
    ]);

    $this->get('/')
        ->assertOk()
        ->assertSee('&quot;registration_available&quot;:false', false)
        ->assertSee('&quot;trial_enabled&quot;:false', false)
        ->assertSee('Pendaftaran Ditutup', false)
        ->assertSee('Lihat Akademi', false);
});

test('news details render the selected article', function (): void {
    $article = NewsArticle::factory()->create([
        'title' => 'Berita Liga TopSkor untuk Pengujian',
        'slug' => 'berita-liga-topskor-pengujian',
        'status' => CmsPublicationStatus::Published,
        'published_at' => now(),
    ]);

    $this->get(route('news.detail', ['slug' => $article->slug]))
        ->assertOk()
        ->assertSee($article->title);
});

test('ssb details resolve the current tenant by slug', function (): void {
    $tenant = Tenant::factory()->create([
        'name' => 'Akademi Contoh',
        'slug' => 'akademi-contoh',
    ]);

    $this->get('/ssb/akademi-contoh')
        ->assertOk()
        ->assertSee($tenant->name);
});

test('tenant login uses the Liga TopSkor login artwork and branding', function (): void {
    Tenant::factory()->create();

    $this->get('/app/login')
        ->assertOk()
        ->assertSee('images/lts/lapangan-1.jpeg')
        ->assertSee('images/landing/logo-lts.png')
        ->assertSee('favicon.ico');
});

test('tenant sidebar uses the source brand marks', function (): void {
    $sidebarLogo = view('filament.ssb.logo')->render();

    expect($sidebarLogo)
        ->toContain('images/landing/logo-lts.png');
});
