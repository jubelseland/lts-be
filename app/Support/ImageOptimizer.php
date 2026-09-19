<?php

namespace App\Support;

use Illuminate\Image\ImageManager;
use InvalidArgumentException;
use RuntimeException;

class ImageOptimizer
{
    /**
     * Compress and convert an image file to WEBP format.
     *
     * @param  string  $path  Absolute path to the image file
     * @param  int  $quality  WebP quality (0-100)
     */
    public static function optimizeToWebp(string $path, int $quality = 80): string
    {
        if ($quality < 1 || $quality > 100) {
            throw new InvalidArgumentException('Kualitas foto harus berada di antara 1 dan 100.');
        }

        $contents = file_get_contents($path);

        if ($contents === false) {
            throw new RuntimeException('Foto siswa tidak dapat dibaca.');
        }

        return app(ImageManager::class)
            ->fromBytes($contents)
            ->scale(1200, null)
            ->toWebp()
            ->quality($quality)
            ->toBytes();
    }
}
