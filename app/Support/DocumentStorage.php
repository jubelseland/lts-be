<?php

namespace App\Support;

use App\Exceptions\ApiException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;
use Throwable;

final class DocumentStorage
{
    public const MAX_SIZE_KB = 10240;

    /** @var array<int, string> */
    private const MIME_TYPES = [
        'application/pdf',
        'image/jpeg',
        'image/png',
        'image/webp',
        'application/msword',
        'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
        'application/vnd.ms-excel',
        'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
    ];

    /** @return array<int, string> */
    public static function acceptedMimeTypes(): array
    {
        return self::MIME_TYPES;
    }

    public static function store(UploadedFile $file, string $directory): string
    {
        if (! self::isValid($file)) {
            throw new ApiException('UPLOAD_FILE_INVALID', 'Format atau ukuran dokumen tidak valid', 422);
        }

        $realPath = $file->getRealPath();

        if ($realPath === false) {
            throw new RuntimeException('Dokumen tidak dapat dibaca.');
        }

        $isImage = ImageStorage::isImage($file);
        $contents = $isImage
            ? ImageOptimizer::optimizeToWebp($realPath)
            : file_get_contents($realPath);

        if ($contents === false) {
            throw new RuntimeException('Dokumen tidak dapat dibaca.');
        }

        $extension = $isImage ? 'webp' : ($file->guessExtension() ?: 'bin');
        $path = trim($directory, '/') . '/' . (string) Str::uuid() . '.' . $extension;
        $mimeType = $isImage
            ? 'image/webp'
            : ($file->getMimeType() ?: $file->getClientMimeType() ?: 'application/octet-stream');

        try {
            $stored = Storage::disk('s3')->put($path, $contents, [
                'visibility' => 'private',
                'ContentType' => $mimeType,
                'ContentDisposition' => 'attachment',
            ]);
        } catch (Throwable $e) {
            Log::warning('Dokumen gagal disimpan ke S3, mencoba fallback ke disk local: ' . $e->getMessage());

            try {
                $stored = Storage::disk('local')->put($path, $contents);
            } catch (Throwable $fallbackError) {
                Log::error('Fallback ke disk local juga gagal: ' . $fallbackError->getMessage());

                throw new RuntimeException('Dokumen gagal disimpan: ' . $fallbackError->getMessage(), 0, $fallbackError);
            }
        }

        if (! $stored) {
            throw new RuntimeException('Dokumen gagal disimpan.');
        }

        return $path;
    }

    /** @return array{mime_type: string, file_size: int|null} */
    public static function storedFileMetadata(UploadedFile $file, string $path): array
    {
        return [
            'mime_type' => ImageStorage::isImage($file)
                ? 'image/webp'
                : ($file->getMimeType() ?: $file->getClientMimeType() ?: 'application/octet-stream'),
            'file_size' => Storage::disk('s3')->size($path),
        ];
    }

    /** @return array{mime_type: string|null, file_size: int|null} */
    public static function metadata(string $path): array
    {
        if (! self::exists($path)) {
            return [
                'mime_type' => null,
                'file_size' => null,
            ];
        }

        return [
            'mime_type' => Storage::disk('s3')->mimeType($path),
            'file_size' => Storage::disk('s3')->size($path),
        ];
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
            throw new ApiException('UPLOAD_FILE_INVALID', 'Lokasi dokumen tidak valid', 422);
        }
    }

    public static function temporaryUrl(?string $path, ?string $downloadName = null, ?string $mimeType = null): ?string
    {
        if (blank($path)) {
            return null;
        }

        self::assertSafePath($path);
        $safeDownloadName = filled($downloadName)
            ? str_replace(["\r", "\n", '"'], '_', $downloadName)
            : null;
        $options = array_filter([
            'ResponseContentDisposition' => filled($safeDownloadName) ? 'inline; filename="' . addslashes($safeDownloadName) . '"' : null,
            'ResponseContentType' => $mimeType,
        ]);

        try {
            return Storage::disk('s3')->temporaryUrl($path, now()->addMinutes(10), $options);
        } catch (Throwable) {
            return Storage::disk('s3')->url($path);
        }
    }

    public static function download(string $path, ?string $downloadName = null, ?string $mimeType = null): mixed
    {
        self::assertSafePath($path);
        $headers = $mimeType === null ? [] : ['Content-Type' => $mimeType];

        return Storage::disk('s3')->download($path, self::safeDownloadName($downloadName ?: basename($path)), $headers);
    }

    public static function exists(?string $path): bool
    {
        if (blank($path)) {
            return false;
        }

        self::assertSafePath($path);

        return Storage::disk('s3')->exists($path);
    }

    public static function delete(?string $path): void
    {
        if (filled($path)) {
            self::assertSafePath($path);
            Storage::disk('s3')->delete($path);
        }
    }

    private static function safeDownloadName(string $name): string
    {
        return str_replace(["\r", "\n", '"'], '_', $name);
    }

    private static function assertSafePath(string $path): void
    {
        if (Str::startsWith($path, ['/'])
            || Str::contains($path, ['..', '\\'])
            || preg_match('/[\x00-\x1F\x7F]/', $path) === 1) {
            throw new ApiException('UPLOAD_FILE_INVALID', 'Lokasi dokumen tidak valid', 422);
        }
    }
}
