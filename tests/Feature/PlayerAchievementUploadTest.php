<?php

use App\Filament\App\Resources\PlayerAchievements\PlayerAchievementResource;
use App\Support\ImageStorage;
use Filament\Forms\Components\FileUpload;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

test('achievement certificate upload uses the private s3 webp image pipeline', function (): void {
    Storage::fake('s3');

    $certificate = collect(PlayerAchievementResource::formComponents())
        ->first(fn (object $component): bool => $component->getName() === 'certificate_path');

    $path = ImageStorage::storeWithVisibility(
        UploadedFile::fake()->image('certificate.png'),
        'students/certificates',
        'private',
    );

    expect($certificate)
        ->toBeInstanceOf(FileUpload::class)
        ->and($certificate?->getDiskName())->toBe('s3')
        ->and($certificate?->isPreviewable())->toBeFalse()
        ->and($certificate?->shouldFetchFileInformation())->toBeTrue()
        ->and($certificate?->getAcceptedFileTypes())->toBe(ImageStorage::acceptedMimeTypes())
        ->and($path)->toStartWith('students/certificates/')->toEndWith('.webp');

    Storage::disk('s3')->assertExists($path);
    expect(Storage::disk('s3')->mimeType($path))->toBe('image/webp');
});
