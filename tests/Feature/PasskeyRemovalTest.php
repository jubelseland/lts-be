<?php

use Illuminate\Support\Facades\Schema;

test('endpoint passkey tidak lagi tersedia', function (string $method, string $uri): void {
    $this->json($method, $uri)->assertNotFound();
})->with([
    'login options' => ['POST', '/api/v1/auth/passkeys/login/options'],
    'login' => ['POST', '/api/v1/auth/passkeys/login'],
    'register options' => ['POST', '/api/v1/auth/passkeys/register/options'],
    'register' => ['POST', '/api/v1/auth/passkeys/register'],
    'daftar' => ['GET', '/api/v1/auth/passkeys'],
    'hapus' => ['DELETE', '/api/v1/auth/passkeys/1'],
]);

test('tabel passkeys tidak ada setelah migrasi', function (): void {
    expect(Schema::hasTable('passkeys'))->toBeFalse();
});

test('login password tetap terdaftar', function (): void {
    $this->postJson('/api/v1/auth/login', [])->assertUnprocessable();
});
