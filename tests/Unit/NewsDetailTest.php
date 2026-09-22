<?php

use App\Support\NewsArticles;

test('news detail page renders article 1 successfully with editorial elements', function (): void {
    $article = NewsArticles::find(1);

    $response = $this->get(route('news.detail', ['slug' => $article['slug']]))
        ->assertSuccessful();

    $html = $response->getContent();
    $decodedHtml = html_entity_decode($html);

    expect($decodedHtml)
        ->toContain($article['title'])
        ->toContain('Poin Utama Artikel (Key Takeaways)')
        ->toContain('Daftar Isi Artikel')
        ->toContain('Berita Terkait')
        ->toContain('Tim Redaksi Liga TopSkor')
        ->toContain('KU-12 & KU-14')
        ->toContain('Stadion Madya & Lapangan C Senayan');
});

test('news detail page renders article 2 tips and training successfully', function (): void {
    $article = NewsArticles::find(2);

    $response = $this->get(route('news.detail', ['slug' => $article['slug']]))
        ->assertSuccessful();

    $html = $response->getContent();
    $decodedHtml = html_entity_decode($html);

    expect($decodedHtml)
        ->toContain($article['title'])
        ->toContain('Tips & Pelatihan')
        ->toContain('Coach Aditya Pratama')
        ->toContain('Kebutuhan Tidur')
        ->toContain('Pola Piring Makan Atlet Muda');
});

test('news detail page renders article 3 digital report successfully', function (): void {
    $article = NewsArticles::find(3);

    $response = $this->get(route('news.detail', ['slug' => $article['slug']]))
        ->assertSuccessful();

    $html = $response->getContent();
    $decodedHtml = html_entity_decode($html);

    expect($decodedHtml)
        ->toContain($article['title'])
        ->toContain('Inovasi Digital')
        ->toContain('Divisi Riset & Teknologi')
        ->toContain('Rapor digital menggantikan lembar evaluasi kertas manual');
});

test('news detail route works with numeric id and english alias route', function (): void {
    $this->get('/berita/1')->assertSuccessful()->assertSee('Liga TopSkor National Championship 2026');
    $this->get('/berita/2')->assertSuccessful()->assertSee('Pola Latihan & Nutrisi Optimal');
    $this->get('/berita/3')->assertSuccessful()->assertSee('Modernisasi Akademi');

    $this->get('/news/liga-topskor-national-championship-2026')->assertSuccessful()->assertSee('Liga TopSkor National Championship 2026');
});

test('landing page links news cards to news detail page', function (): void {
    $response = $this->get(route('home'))->assertSuccessful();
    $html = $response->getContent();

    expect($html)
        ->toContain(route('news.detail', 'liga-topskor-national-championship-2026'))
        ->toContain(route('news.detail', 'pola-latihan-dan-nutrisi-optimal-grassroots'))
        ->toContain(route('news.detail', 'modernisasi-akademi-rapor-digital-standar-baru'))
        ->toContain('Baca Selengkapnya');
});
