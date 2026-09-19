<?php

use App\Support\ApiMediaUrl;
use Illuminate\Support\Facades\Storage;

test('converts API media paths to full URLs while preserving field names', function (): void {
    Storage::fake('s3');

    Storage::disk('s3')->put('students/photos/student.webp', 'student');
    Storage::disk('s3')->put('employees/photos/employee.webp', 'employee');
    Storage::disk('s3')->put('coaches/photos/coach.webp', 'coach');
    Storage::disk('s3')->put('tenants/logos/tenant.webp', 'tenant');
    Storage::disk('s3')->put('marketplace-products/product.webp', 'product');
    Storage::disk('s3')->put('student-documents/document.pdf', 'document');
    Storage::disk('s3')->put('attendance/selfies/selfie.webp', 'selfie');

    $payload = ApiMediaUrl::transform([
        'photo_path' => 'students/photos/student.webp',
        'employee' => ['photo_path' => 'employees/photos/employee.webp'],
        'coach' => ['photo_path' => 'coaches/photos/coach.webp'],
        'logo_path' => 'tenants/logos/tenant.webp',
        'image' => 'tenants/logos/tenant.webp',
        'image_path' => 'marketplace-products/product.webp',
        'file_path' => 'student-documents/document.pdf',
        'check_in_selfie_path' => 'attendance/selfies/selfie.webp',
    ]);

    expect($payload)
        ->toHaveKeys([
            'photo_path',
            'employee',
            'coach',
            'logo_path',
            'image',
            'image_path',
            'file_path',
            'check_in_selfie_path',
        ])
        ->and($payload['photo_path'])->toStartWith('http')
        ->and($payload['employee']['photo_path'])->toStartWith('http')
        ->and($payload['coach']['photo_path'])->toStartWith('http')
        ->and($payload['logo_path'])->toStartWith('http')
        ->and($payload['image'])->toStartWith('http')
        ->and($payload['image_path'])->toStartWith('http')
        ->and($payload['file_path'])->toStartWith('http')
        ->and($payload['check_in_selfie_path'])->toStartWith('http');
});

test('does not regenerate existing media URLs', function (): void {
    $payload = ApiMediaUrl::transform([
        'file_path' => 'https://example.test/document.pdf',
        'photo_path' => 'https://example.test/photo.webp',
    ]);

    expect($payload)->toBe([
        'file_path' => 'https://example.test/document.pdf',
        'photo_path' => 'https://example.test/photo.webp',
    ]);
});
