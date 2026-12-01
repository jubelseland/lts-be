<?php

use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

test('landing page wires lenis and fade reveals onto each section', function (): void {
    $html = $this->get(route('home'))
        ->assertSuccessful()
        ->getContent();

    expect($html)
        ->toContain('data-landing')
        ->toContain('/build/assets/landing-')
        ->toContain('images/landing/logo-lts.png')
        ->toContain('js-landing')
        ->toContain('data-landing-reveal')
        ->toContain('id="fitur"')
        ->toContain('id="temukan-ssb"')
        ->toContain('id="news"')
        ->toContain('href="' . url('/app/login') . '"')
        ->toContain('Daftar Sekarang');

    expect(substr_count($html, 'data-landing-reveal'))->toBeGreaterThanOrEqual(5)
        ->and(substr_count($html, 'href="#temukan-ssb"'))->toBeGreaterThanOrEqual(1)
        ->and(file_exists(base_path('resources/js/landing.js')))->toBeTrue()
        ->and(file_exists(base_path('resources/js/landing/smooth-scroll.js')))->toBeTrue()
        ->and(file_exists(base_path('resources/js/landing/section-reveal.js')))->toBeTrue()
        ->and(file_get_contents(base_path('resources/js/landing/smooth-scroll.js')))->toContain('new Lenis')
        ->and(file_get_contents(base_path('vite.config.js')))->toContain('resources/js/landing.js');
});

test('landing page keeps the canonical LTS login link in production', function (): void {
    $this->app->detectEnvironment(fn (): string => 'production');

    $html = $this->get(route('home'))
        ->assertSuccessful()
        ->getContent();

    expect($html)
        ->toContain('href="' . url('/app/login') . '"')
        ->not->toContain('app.binnabanuafc.com/auth');
});
