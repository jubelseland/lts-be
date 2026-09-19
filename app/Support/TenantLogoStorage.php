<?php

namespace App\Support;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

final class TenantLogoStorage
{
    public const DIRECTORY = 'tenants/logos';

    public static function store(UploadedFile $file): string
    {
        return ImageStorage::storeWithVisibility($file, self::DIRECTORY, 'public');
    }

    public static function url(?string $path): ?string
    {
        return ImageStorage::publicUrl($path);
    }

    public static function delete(?string $path): void
    {
        if (blank($path) || Str::startsWith($path, ['http://', 'https://', 'data:'])) {
            return;
        }

        ImageStorage::assertManagedPath($path, self::DIRECTORY);
        Storage::disk('s3')->delete($path);
    }
}
