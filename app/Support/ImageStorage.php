<?php

namespace App\Support;

use App\Exceptions\ApiException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;
use Throwable;

final class ImageStorage
{
    public const MAX_SIZE_KB = 5120;

    /** @var array<int, string> */
    private const MIME_TYPES = ['image/jpeg', 'image/png', 'image/gif', 'image/webp'];

    /** @return array<int, string> */
    public static function acceptedMimeTypes(): array
    {
        return self::MIME_TYPES;
    }

    public static function isImage(UploadedFile $file): bool
    {
        $mimeType = $file->getMimeType() ?: $file->getClientMimeType();

        return is_string($mimeType) && Str::startsWith($mimeType, 'image/');
    }

    public static function store(UploadedFile $file, string $directory): string
    {
        return self::storeWithVisibility($file, $directory, 'public');
    }

    public static function storeWithVisibility(UploadedFile $file, string $directory, string $visibility): string
    {
        if (! self::isValid($file)) {
            throw new ApiException('UPLOAD_IMAGE_INVALID', 'Format atau ukuran gambar tidak valid', 422);
        }

        if (! in_array($visibility, ['public', 'private'], true)) {
            throw new ApiException('UPLOAD_IMAGE_INVALID', 'Visibility gambar tidak valid', 422);
        }

        $path = trim($directory, '/') . '/' . (string) Str::uuid() . '.webp';
        $realPath = $file->getRealPath();

        if ($realPath === false) {
            throw new RuntimeException('Gambar tidak dapat dibaca.');
        }

        try {
            $stored = Storage::disk('s3')->put($path, ImageOptimizer::optimizeToWebp($realPath), [
                'visibility' => $visibility,
                'ContentType' => 'image/webp',
            ]);
        } catch (Throwable $e) {
            Log::warning('Gambar gagal disimpan ke S3, mencoba fallback ke disk public: ' . $e->getMessage());

            try {
                $stored = Storage::disk('public')->put($path, ImageOptimizer::optimizeToWebp($realPath));
            } catch (Throwable $fallbackError) {
                Log::error('Fallback ke disk public juga gagal: ' . $fallbackError->getMessage());

                throw new RuntimeException('Gambar gagal disimpan: ' . $fallbackError->getMessage(), 0, $fallbackError);
            }
        }

        if (! $stored) {
            throw new RuntimeException('Gambar gagal disimpan.');
        }

        return $path;
    }

    public static function temporaryUrl(?string $path): ?string
    {
        if (blank($path)) {
            return null;
        }

        try {
            return Storage::disk('s3')->temporaryUrl($path, now()->addMinutes(10), [
                'ResponseContentDisposition' => 'inline',
                'ResponseContentType' => 'image/webp',
            ]);
        } catch (Throwable) {
            return self::publicUrl($path);
        }
    }

    public static function publicUrl(?string $path): ?string
    {
        if (blank($path)) {
            return null;
        }

        if (Str::startsWith($path, ['http://', 'https://', 'data:'])) {
            return $path;
        }

        try {
            $url = Storage::disk('s3')->url($path);
        } catch (Throwable) {
            $url = Storage::disk('public')->url($path);
        }

        return Str::startsWith($url, ['http://', 'https://', 'data:'])
            ? $url
            : url('/' . ltrim($url, '/'));
    }

    public static function delete(?string $path, string $directory): void
    {
        if (blank($path) || Str::startsWith($path, ['http://', 'https://', 'data:'])) {
            return;
        }

        self::assertManagedPath($path, $directory);
        Storage::disk('s3')->delete($path);
    }

    public static function guardPath(mixed $state, string $directory): mixed
    {
        if (is_string($state) && filled($state)) {
            self::assertManagedPath($state, $directory);
        }

        return $state;
    }

    public static function assertManagedPath(string $path, string $directory): void
    {
        $prefix = trim($directory, '/') . '/';

        $relativePath = Str::after($path, $prefix);

        if (! Str::startsWith($path, $prefix)
            || blank($relativePath)
            || Str::contains($relativePath, ['..', '\\', '/'])
            || preg_match('/[\x00-\x1F\x7F]/', $path) === 1) {
            throw new ApiException('UPLOAD_IMAGE_INVALID', 'Lokasi gambar tidak valid', 422);
        }
    }

    public static function isValid(UploadedFile $file): bool
    {
        $size = $file->getSize();
        $mimeType = $file->getMimeType() ?: $file->getClientMimeType();

        return $file->isValid()
            && $size !== false
            && $size <= self::MAX_SIZE_KB * 1024
            && is_string($mimeType)
            && in_array($mimeType, self::MIME_TYPES, true);
    }
}
