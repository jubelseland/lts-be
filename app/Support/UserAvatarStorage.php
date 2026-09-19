<?php

namespace App\Support;

use Illuminate\Support\Str;
use Throwable;

final class UserAvatarStorage
{
    public static function url(?string $path): ?string
    {
        if (blank($path)) {
            return null;
        }

        if (Str::startsWith($path, ['http://', 'https://'])) {
            return $path;
        }

        try {
            return ImageStorage::temporaryUrl($path);
        } catch (Throwable) {
            return null;
        }
    }
}
