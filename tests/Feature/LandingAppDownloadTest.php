<?php

test('the landing page links to the app between the features and the news', function (): void {
    config(['services.pwa.url' => 'https://app.example.test']);

    $this->get('/')
        ->assertOk()
        ->assertSeeInOrder(['id="fitur"', 'id="unduh-aplikasi"', 'id="news"'], false)
        ->assertSee('href="https://app.example.test"', false)
        ->assertSee('Pasang Aplikasi')
        ->assertSee('images/landing/app-portal-phone.webp', false)
        ->assertSee('src="data:image/svg+xml;base64,', false);
});

test('the app section is hidden when no app address is configured', function (): void {
    config(['services.pwa.url' => '']);

    $this->get('/')
        ->assertOk()
        ->assertDontSee('unduh-aplikasi', false)
        ->assertDontSee('Pasang Aplikasi');
});
