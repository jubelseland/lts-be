<?php

namespace App\Support;

use Illuminate\Support\Collection;
use Illuminate\Support\Str;

final class ApiMediaUrl
{
    /**
     * Convert file and image paths in an API payload to usable URLs.
     */
    public static function transform(mixed $payload): mixed
    {
        if ($payload instanceof Collection) {
            return $payload->map(self::transform(...))->values();
        }

        if (! is_array($payload)) {
            return $payload;
        }

        foreach ($payload as $key => $value) {
            $payload[$key] = self::transform($value);
        }

        if (array_key_exists('photo_path', $payload)) {
            $payload['photo_path'] = self::photoUrl($payload['photo_path']);
        }

        if (array_key_exists('logo_path', $payload)) {
            $payload['logo_path'] = self::publicUrl($payload['logo_path']);
        }

        if (array_key_exists('image', $payload)) {
            $payload['image'] = self::publicUrl($payload['image']);
        }

        if (array_key_exists('image_path', $payload)) {
            $payload['image_path'] = self::publicUrl($payload['image_path']);
        }

        foreach (['attachment_path', 'document_path', 'file_path'] as $key) {
            if (array_key_exists($key, $payload)) {
                $payload[$key] = self::documentUrl(
                    $payload[$key],
                    is_string($payload['original_name'] ?? null) ? $payload['original_name'] : null,
                    is_string($payload['mime_type'] ?? null) ? $payload['mime_type'] : null,
                );
            }
        }

        foreach (['certificate_path', 'check_in_selfie_path', 'check_out_selfie_path', 'photo_qris'] as $key) {
            if (array_key_exists($key, $payload)) {
                $payload[$key] = self::imageUrl($payload[$key]);
            }
        }

        foreach (['content', 'training_focus_description'] as $key) {
            if (array_key_exists($key, $payload)) {
                $payload[$key] = RichEditorStorage::contentForApi($payload[$key]);
            }
        }

        return $payload;
    }

    private static function photoUrl(mixed $value): mixed
    {
        if (! is_string($value) || blank($value) || self::isUrl($value)) {
            return $value;
        }

        return match (true) {
            Str::startsWith($value, 'students/photos/') => StudentPhotoStorage::url($value),
            Str::startsWith($value, 'employees/photos/') => EmployeePhotoStorage::url($value),
            Str::startsWith($value, 'coaches/photos/') => CoachPhotoStorage::url($value),
            default => self::publicUrl($value),
        };
    }

    private static function publicUrl(mixed $value): mixed
    {
        if (! is_string($value) || blank($value) || self::isUrl($value)) {
            return $value;
        }

        if (Str::startsWith($value, '/')) {
            return url($value);
        }

        return ImageStorage::publicUrl($value);
    }

    private static function imageUrl(mixed $value): mixed
    {
        if (! is_string($value) || blank($value) || self::isUrl($value)) {
            return $value;
        }

        return ImageStorage::temporaryUrl($value);
    }

    private static function documentUrl(mixed $value, ?string $downloadName = null, ?string $mimeType = null): mixed
    {
        if (! is_string($value) || blank($value) || self::isUrl($value)) {
            return $value;
        }

        return DocumentStorage::temporaryUrl($value, $downloadName, $mimeType);
    }

    private static function isUrl(string $value): bool
    {
        return Str::startsWith($value, ['http://', 'https://', 'data:']);
    }
}
