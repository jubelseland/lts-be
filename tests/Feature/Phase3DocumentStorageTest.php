<?php

use App\Exceptions\ApiException;
use App\Support\DocumentStorage;
use App\Support\ImageStorage;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

test('documents are stored on s3 with a generated safe filename', function (): void {
    Storage::fake('s3');

    $path = DocumentStorage::store(
        UploadedFile::fake()->create('report.pdf', 100, 'application/pdf'),
        'students/reports',
    );

    expect($path)->toStartWith('students/reports/')->toEndWith('.pdf');
    Storage::disk('s3')->assertExists($path);
});

test('document images are converted to private webp objects on s3', function (): void {
    Storage::fake('s3');

    $path = DocumentStorage::store(
        UploadedFile::fake()->image('report.jpg'),
        'students/reports',
    );

    expect($path)->toStartWith('students/reports/')->toEndWith('.webp');
    Storage::disk('s3')->assertExists($path);
    expect(Storage::disk('s3')->mimeType($path))->toBe('image/webp');
});

test('sensitive images are stored on s3 as private webp objects', function (): void {
    Storage::fake('s3');

    $path = ImageStorage::storeWithVisibility(
        UploadedFile::fake()->image('selfie.png'),
        'attendance/selfies',
        'private',
    );

    expect($path)->toStartWith('attendance/selfies/')->toEndWith('.webp');
    Storage::disk('s3')->assertExists($path);
});

test('storage path guards reject paths outside the managed directory', function (): void {
    expect(function (): void {
        DocumentStorage::assertManagedPath('other/secret.pdf', 'students/documents');
    })
        ->toThrow(ApiException::class, 'Lokasi dokumen tidak valid');

    expect(function (): void {
        ImageStorage::assertManagedPath('students/photos/../secret.webp', 'students/photos');
    })
        ->toThrow(ApiException::class, 'Lokasi gambar tidak valid');
});

test('document storage guard returns valid state and rejects unmanaged state', function (): void {
    expect(DocumentStorage::guardPath('students/documents/report.pdf', 'students/documents'))
        ->toBe('students/documents/report.pdf');

    expect(fn (): mixed => DocumentStorage::guardPath('other/secret.pdf', 'students/documents'))
        ->toThrow(ApiException::class, 'Lokasi dokumen tidak valid');
});

test('document storage rejects unsupported mime types', function (): void {
    Storage::fake('s3');

    expect(fn (): string => DocumentStorage::store(
        UploadedFile::fake()->create('script.txt', 100, 'text/plain'),
        'students/documents',
    ))->toThrow(ApiException::class, 'Format atau ukuran dokumen tidak valid');
});

test('upload guidance matches the enforced image and document limits', function (): void {
    expect(ImageStorage::uploadHelperText())
        ->toContain('maksimal 5 MB')
        ->toContain('JPG, JPEG, PNG, GIF, WEBP');

    expect(DocumentStorage::uploadHelperText())
        ->toContain('maksimal 10 MB')
        ->toContain('PDF, JPG, JPEG, PNG, WEBP, DOC, DOCX, XLS, XLSX');
});
