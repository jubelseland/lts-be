<?php

test('landing page wires lenis and fade reveals onto each section', function (): void {
    $html = $this->get(route('home'))
        ->assertSuccessful()
        ->getContent();

    expect($html)
        ->toContain('data-landing')
        ->toMatch('/(resources\/js\/landing\.js|build\/assets\/landing)/')
        ->toContain('js-landing')
        ->toContain('data-landing-reveal')
        ->toContain('id="fitur"')
        ->toContain('id="temukan-ssb"')
        ->toContain('id="turnamen"')
        ->toContain('id="news"');

    expect(substr_count($html, 'data-landing-reveal'))->toBeGreaterThanOrEqual(5)
        ->and(file_exists(base_path('resources/js/landing.js')))->toBeTrue()
        ->and(file_exists(base_path('resources/js/landing/smooth-scroll.js')))->toBeTrue()
        ->and(file_exists(base_path('resources/js/landing/section-reveal.js')))->toBeTrue()
        ->and(file_get_contents(base_path('resources/js/landing/smooth-scroll.js')))->toContain('mountSmoothScroll')
        ->and(file_get_contents(base_path('vite.config.js')))->toContain('resources/js/landing.js');
});

test('landing page renders complete 10 features ecosystem section placed after temukan ssb', function (): void {
    $response = $this->get(route('home'))->assertSuccessful();
    $html = $response->getContent();

    // Verify headlines
    expect($html)
        ->toContain('Ekosistem Digital')
        ->toContain('Sepak Bola Terlengkap')
        ->toContain('Nikmati kemudahan layanan manajemen sepak bola terpadu');

    // Verify all 10 features and their categories
    $features = [
        ['RAPOR DIGITAL', 'Pembinaan'],
        ['AKADEMI SSB', 'Administrasi'],
        ['TURNAMEN RESMI', 'Kompetisi'],
        ['SPP & KASIR', 'Operasional'],
        ['ANTAR SSB', 'Uji Coba'],
        ['SEPAK BOLA', 'Edukasi'],
        ['ABSENSI DIGITAL', 'Presensi'],
        ['FAIR PLAY', 'Karakter'],
        ['AWARDS SSB', 'Prestasi'],
        ['MERCHANDISE', 'Store'],
    ];

    $decodedHtml = html_entity_decode($html);

    foreach ($features as [$title, $category]) {
        expect($decodedHtml)
            ->toContain($title)
            ->toContain($category);
    }

    // Verify sequence: #temukan-ssb comes before #fitur
    $fiturPos = strpos($html, 'id="fitur"');
    $temukanSsbPos = strpos($html, 'id="temukan-ssb"');

    expect($fiturPos)->not->toBeFalse()
        ->and($temukanSsbPos)->not->toBeFalse()
        ->and($temukanSsbPos)->toBeLessThan($fiturPos);
});

test('landing page renders tournaments section with 3 statuses, age badges, and correct sequence', function (): void {
    $response = $this->get(route('home'))->assertSuccessful();
    $html = $response->getContent();
    $decodedHtml = html_entity_decode($html);

    // Verify headlines
    expect($decodedHtml)
        ->toContain('KOMPETISI & TURNAMEN')
        ->toContain('USIA DINI')
        ->toContain('Ikuti berbagai pilihan kompetisi resmi. Daftarkan tim SSB Anda, tingkatkan jam terbang pemain, dan raih prestasi di tingkat regional hingga nasional.');

    // Verify 3 tournament statuses
    expect($decodedHtml)
        ->toContain('Pendaftaran Terbuka')
        ->toContain('Sedang Berlangsung')
        ->toContain('Turnamen Selesai');

    // Verify age badges
    expect($decodedHtml)
        ->toContain('KU U-12 & U-14')
        ->toContain('KU U-10 & U-12')
        ->toContain('KU U-8 s/d U-16');

    // Verify tournament names
    expect($decodedHtml)
        ->toContain('Liga TopSkor National Championship 2026')
        ->toContain('Piala Menpora Grassroots Youth Cup 2026')
        ->toContain('Festival Sepak Bola Merdeka Cup Usia Dini');

    // Verify dates and locations
    expect($decodedHtml)
        ->toContain('Stadion Madya GBK & Lapangan C Senayan, Jakarta')
        ->toContain('Stadion Bea Cukai Rawamangun, Jakarta Timur')
        ->toContain('Sport Center BSD City, Tangerang Selatan');

    // Verify sequence: #temukan-ssb and #fitur come before #turnamen
    $temukanSsbPos = strpos($html, 'id="temukan-ssb"');
    $fiturPos = strpos($html, 'id="fitur"');
    $turnamenPos = strpos($html, 'id="turnamen"');

    expect($temukanSsbPos)->not->toBeFalse()
        ->and($fiturPos)->not->toBeFalse()
        ->and($turnamenPos)->not->toBeFalse()
        ->and($temukanSsbPos)->toBeLessThan($fiturPos)
        ->and($fiturPos)->toBeLessThan($turnamenPos);
});

test('landing page renders drifting cloud animations in hero and section headlines', function (): void {
    $response = $this->get(route('home'))->assertSuccessful();
    $html = $response->getContent();

    // Verify clouds and sky assets are loaded
    expect($html)
        ->toContain('clouds-photo.jpg')
        ->toContain('sky-hero.jpg');

    // Verify cloud animation classes in CSS
    $css = file_get_contents(base_path('resources/css/app.css'));
    expect($css)
        ->toContain('.landing-cloud-strip')
        ->toContain('.landing-cloud-strip-header')
        ->toContain('.landing-cloud-strip-header-slow')
        ->toContain('.landing-cloud-sky-canopy')
        ->toContain('sky-drift');

    // Verify clouds component exists and is used full-width in sections
    expect(file_exists(base_path('resources/views/components/marketing/headline-clouds.blade.php')))->toBeTrue();
    expect(substr_count($html, 'landing-cloud-strip'))->toBeGreaterThanOrEqual(6);
    expect(substr_count($html, 'landing-cloud-sky-canopy'))->toBeGreaterThanOrEqual(3);
});

test('landing page renders news section and navbar news link', function (): void {
    $response = $this->get(route('home'))->assertSuccessful();
    $html = $response->getContent();
    $decodedHtml = html_entity_decode($html);

    expect($html)
        ->toContain('href="#news"')
        ->toContain('News')
        ->toContain('id="news"');

    expect($decodedHtml)
        ->toContain('BERITA & ARTIKEL')
        ->toContain('SEPAK BOLA TERBARU')
        ->toContain('Liga TopSkor National Championship 2026: Pendaftaran Resmi Dibuka')
        ->toContain('Pola Latihan & Nutrisi Optimal bagi Pemain Grassroots di Masa Pertumbuhan')
        ->toContain('Modernisasi Akademi: Mengapa Rapor Digital Menjadi Standar Baru Pembinaan');
});

test('landing page renders top banner slide carousel with banner.png and banner-1.png at the very beginning', function (): void {
    $response = $this->get(route('home'))->assertSuccessful();
    $html = $response->getContent();

    expect($html)
        ->toContain('id="home-banner"')
        ->toContain('images/lts/banner.png')
        ->toContain('images/lts/banner-1.png')
        ->toContain('aria-roledescription="carousel"')
        ->toContain('aria-label="Slide sebelumnya"')
        ->toContain('aria-label="Slide berikutnya"');

    // Verify it is placed at the very top of main content (before #fitur and before Platform Digital hero text)
    $bannerPos = strpos($html, 'id="home-banner"');
    $heroTextPos = strpos($html, 'Platform Digital');
    $fiturPos = strpos($html, 'id="fitur"');

    expect($bannerPos)->not->toBeFalse()
        ->and($heroTextPos)->not->toBeFalse()
        ->and($bannerPos)->toBeLessThan($heroTextPos)
        ->and($bannerPos)->toBeLessThan($fiturPos);
});

test('landing page renders ecosystem showcase slider with pwa and dashboard mockups and descriptions after 10 feature cards', function (): void {
    $response = $this->get(route('home'))->assertSuccessful();
    $html = $response->getContent();
    $decodedHtml = html_entity_decode($html);

    // Assert images exist
    expect($html)
        ->toContain('images/lts/pwa.png')
        ->toContain('images/lts/dashboard.png');

    // Assert PWA copy matches user prompt
    expect($decodedHtml)
        ->toContain('PWA PELATIH & ORANG TUA')
        ->toContain('Pantau perkembangan anak dari HP.')
        ->toContain('Jadwal, absensi, rapor skill, tagihan, dan hasil turnamen ada di genggaman — sesuai peran masing-masing.')
        ->toContain('Jadwal latihan yang selalu sama dengan panel admin.')
        ->toContain('Absensi dan penilaian skill dari lapangan, bukan dari ingatan.')
        ->toContain('Tagihan SPP dan notifikasi penting sampai ke orang tua.')
        ->not->toContain('Unduh aplikasi');

    // Assert Dashboard copy
    expect($decodedHtml)
        ->toContain('PANEL WEB ADMIN & PENGELOLA SSB')
        ->toContain('Kendali penuh manajemen SSB dalam satu layar.')
        ->not->toContain('Akses Panel Admin');

    // Assert position sequence: comes after 10th feature card (MERCHANDISE)
    $merchandisePos = strpos($decodedHtml, 'MERCHANDISE');
    $pwaPos = strpos($decodedHtml, 'Pantau perkembangan anak dari HP.');

    expect($merchandisePos)->not->toBeFalse()
        ->and($pwaPos)->not->toBeFalse()
        ->and($pwaPos)->toBeGreaterThan($merchandisePos)
        ->and($decodedHtml)->not->toContain('Siap Mengembangkan Akademi Sepak Bola Anda?');
});
