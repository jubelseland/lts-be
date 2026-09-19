<?php

namespace App\Support;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

final class StudentPhotoStorage
{
    public static function store(UploadedFile $file): string
    {
        return ImageStorage::storeWithVisibility($file, 'students/photos', 'private');
    }

    public static function url(?string $path): ?string
    {
        if (blank($path)) {
            return null;
        }

        ImageStorage::assertManagedPath($path, 'students/photos');

        return ImageStorage::temporaryUrl($path);
    }

    public static function delete(?string $path): void
    {
        if (filled($path) && ! Str::startsWith($path, ['http://', 'https://', 'data:'])) {
            ImageStorage::assertManagedPath($path, 'students/photos');
            Storage::disk('s3')->delete($path);
        }
    }
}
