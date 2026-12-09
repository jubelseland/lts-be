<?php

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Validator;

test('application locale defaults to Indonesian', function (): void {
    expect(config('app.locale'))->toBe('id')
        ->and(config('app.fallback_locale'))->toBe('id');
});

test('default validation rules produce Indonesian messages using the field label', function (): void {
    $validator = Validator::make(
        ['email' => 'bukan-email', 'age' => 'abc', 'code' => 'ab', 'status' => 'x'],
        [
            'proof_file' => ['required'],
            'email' => ['email'],
            'age' => ['integer'],
            'code' => ['min:5'],
            'status' => ['in:a,b'],
        ],
        [],
        ['proof_file' => 'foto bukti pembayaran', 'age' => 'usia', 'code' => 'kode', 'status' => 'status'],
    );

    $validator->passes();
    $errors = $validator->errors();

    expect($errors->first('proof_file'))->toBe('Foto bukti pembayaran wajib diisi.')
        ->and($errors->first('email'))->toBe('Email harus berupa alamat email yang valid.')
        ->and($errors->first('age'))->toBe('Usia harus berupa bilangan bulat.')
        ->and($errors->first('code'))->toBe('Kode minimal terdiri dari 5 karakter.')
        ->and($errors->first('status'))->toBe('Status yang dipilih tidak valid.');
});

test('file and size validation messages are Indonesian', function (): void {
    $file = UploadedFile::fake()->create('bukti.pdf', 6000, 'application/pdf');

    $validator = Validator::make(
        ['proof_file' => $file],
        ['proof_file' => ['file', 'mimes:jpg,png,webp', 'max:5120']],
        [],
        ['proof_file' => 'foto bukti pembayaran'],
    );

    $validator->passes();
    $messages = $validator->errors()->get('proof_file');

    expect($messages)->toContain('Foto bukti pembayaran harus berupa berkas dengan tipe: jpg, png, webp.')
        ->toContain('Ukuran foto bukti pembayaran tidak boleh lebih dari 5120 kilobyte.');
});

test('validation attribute names fall back to Indonesian labels for common fields', function (): void {
    $validator = Validator::make([], ['phone' => ['required'], 'birth_date' => ['required']]);

    $validator->passes();

    expect($validator->errors()->first('phone'))->toBe('Nomor telepon wajib diisi.')
        ->and($validator->errors()->first('birth_date'))->toBe('Tanggal lahir wajib diisi.');
});
