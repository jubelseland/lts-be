<?php

use App\Models\Tenant;

test('landing page renders the marketing news section', function (): void {
    Tenant::factory()->create([
        'name' => 'Akademi Contoh',
        'slug' => 'akademi-contoh',
    ]);

    $this->get('/')
        ->assertOk()
        ->assertSee('Liga TopSkor National Championship 2026')
        ->assertSee('Akademi Contoh')
        ->assertSee('akademi-contoh')
        ->assertSee('id="news"', false);
});

test('news details render the selected article', function (): void {
    $this->get('/berita/liga-topskor-national-championship-2026')
        ->assertOk()
        ->assertSee('Liga TopSkor National Championship 2026: Pendaftaran Resmi Dibuka');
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
