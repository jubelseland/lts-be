<?php

test('ssb detail page renders young tigers profile successfully with all required sections', function (): void {
    $response = $this->get('/ssb/young-tigers');

    $response->assertSuccessful()
        ->assertSee('Young Tigers Football Club')
        ->assertSee('Sport Center BSD City')
        ->assertSee('Daftar Akademi')
        ->assertSee('Tentang Akademi')
        ->assertSee('Status Pendaftaran')
        ->assertSee('Jadwal Latihan')
        ->assertSee('Informasi Biaya Transparan')
        ->assertSee('Galeri')
        ->assertSee('Dokumen Pendaftaran');
});

test('ssb detail page renders bina taruna profile successfully with stadium and metadata', function (): void {
    $response = $this->get('/ssb/bina-taruna');

    $response->assertSuccessful()
        ->assertSee('Bina Taruna Football Academy')
        ->assertSee('Stadion Bea Cukai Rawamangun')
        ->assertSee('Daftar Akademi')
        ->assertSee('Tentang Akademi')
        ->assertSee('Status Pendaftaran')
        ->assertSee('Jadwal Latihan')
        ->assertSee('Informasi Biaya Transparan')
        ->assertSee('Galeri')
        ->assertSee('Dokumen Pendaftaran');
});

test('ssb detail page supports slug aliases gracefully', function (): void {
    $response = $this->get('/ssb/young-tigers-football-club');

    $response->assertSuccessful()
        ->assertSee('Young Tigers Football Club');
});

test('bina banua or bina bennua redirects directly to staging ssb url', function (): void {
    $responseBanua = $this->get('/ssb/bina-banua');
    $responseBanua->assertRedirect('https://staging-ssb.jubelse.com/');

    $responseBennua = $this->get('/ssb/bina-bennua');
    $responseBennua->assertRedirect('https://staging-ssb.jubelse.com/');

    $responseBanuaFc = $this->get('/ssb/bina-banua-fc');
    $responseBanuaFc->assertRedirect('https://staging-ssb.jubelse.com/');
});
