<?php

test('landing page wires lenis and fade reveals onto each section', function (): void {
    $html = $this->get(route('home'))
        ->assertSuccessful()
        ->getContent();

    expect($html)
        ->toContain('data-landing')
        ->toContain('/build/assets/landing-')
        ->toContain('images/landing/bb-logo.png')
        ->toContain('js-landing')
        ->toContain('data-landing-reveal')
        ->toContain('id="fitur"')
        ->toContain('id="untuk-siapa"')
        ->toContain('id="cara-kerja"')
        ->toContain('id="pwa-pelatih-orang-tua"')
        ->toContain('href="#pwa-pelatih-orang-tua"')
        ->toContain('id="pwa-download"')
        ->toContain('href="#pwa-download"')
        ->toContain('href="https://app-dev.binnabanuafc.com/auth"')
        ->toContain('aria-label="Unduh aplikasi PWA"')
        ->toContain('Unduh aplikasi');

    expect(substr_count($html, 'data-landing-reveal'))->toBeGreaterThanOrEqual(8)
        ->and(substr_count($html, 'href="#pwa-pelatih-orang-tua"'))->toBe(1)
        ->and(file_exists(base_path('resources/js/landing.js')))->toBeTrue()
        ->and(file_exists(base_path('resources/js/landing/smooth-scroll.js')))->toBeTrue()
        ->and(file_exists(base_path('resources/js/landing/section-reveal.js')))->toBeTrue()
        ->and(file_get_contents(base_path('resources/js/landing/smooth-scroll.js')))->toContain('new Lenis')
        ->and(file_get_contents(base_path('vite.config.js')))->toContain('resources/js/landing.js');
});

test('landing page links to the production PWA in production', function (): void {
    $this->app->detectEnvironment(fn (): string => 'production');

    $html = $this->get(route('home'))
        ->assertSuccessful()
        ->getContent();

    expect($html)
        ->toContain('href="https://app.binnabanuafc.com/auth"')
        ->not->toContain('href="https://app-dev.binnabanuafc.com/auth"');
});
