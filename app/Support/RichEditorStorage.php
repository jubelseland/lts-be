<?php

namespace App\Support;

use Filament\Forms\Components\RichEditor;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;

final class RichEditorStorage
{
    public static function configure(RichEditor $editor, string $directory): RichEditor
    {
        return $editor
            ->formatStateUsing(function (mixed $state): ?string {
                if (is_array($state)) {
                    $state = $state['id'] ?? $state['en'] ?? null;
                }

                if (is_string($state) && str_starts_with(trim($state), '{')) {
                    $decoded = json_decode($state, true);
                    if (is_array($decoded) && (isset($decoded['id']) || isset($decoded['en']))) {
                        $state = $decoded['id'] ?? $decoded['en'] ?? null;
                    }
                }

                return is_string($state) ? $state : null;
            })
            ->dehydrateStateUsing(function (mixed $state): ?string {
                if (is_array($state)) {
                    $state = $state['id'] ?? $state['en'] ?? null;
                }

                return is_string($state) ? $state : null;
            })
            ->fileAttachmentsDisk('s3')
            ->fileAttachmentsDirectory($directory)
            ->fileAttachmentsVisibility('public')
            ->fileAttachmentsAcceptedFileTypes(ImageStorage::acceptedMimeTypes())
            ->fileAttachmentsMaxSize(ImageStorage::MAX_SIZE_KB)
            ->saveUploadedFileAttachmentUsing(fn (TemporaryUploadedFile $file): string => self::store($file, $directory))
            ->getFileAttachmentUrlUsing(fn (mixed $file): ?string => self::url($file, $directory))
            ->preventFileAttachmentPathTampering();
    }

    public static function store(UploadedFile $file, string $directory): string
    {
        return ImageStorage::storeWithVisibility($file, $directory, 'public');
    }

    public static function url(mixed $file, string $directory): ?string
    {
        if (! is_string($file) || blank($file)) {
            return null;
        }

        if (Str::startsWith($file, ['http://', 'https://'])) {
            return Str::sanitizeUrl($file);
        }

        if (! self::isSafePath($file, $directory)) {
            return null;
        }

        return ImageStorage::publicUrl($file);
    }

    /**
     * Convert rich-editor image paths to URLs and remove unsafe HTML before API output.
     *
     * @param  array<mixed>|string|null  $content
     * @return array<mixed>|string|null
     */
    public static function contentForApi(mixed $content): mixed
    {
        if (is_array($content)) {
            return array_map(self::contentForApi(...), $content);
        }

        if (! is_string($content)) {
            return $content;
        }

        $html = Str::sanitizeHtml($content);

        return preg_replace_callback(
            '/(\bsrc\s*=\s*)(["\'])([^"\']+)\2/i',
            function (array $matches): string {
                $url = self::contentImageUrl($matches[3]);

                return $matches[1] . $matches[2] . ($url ?? '') . $matches[2];
            },
            $html,
        ) ?? $html;
    }

    /** @return list<string> */
    public static function pathsInContent(mixed $content): array
    {
        if (is_string($content) && str_starts_with(trim($content), '{')) {
            $decoded = json_decode($content, true);
            if (is_array($decoded)) {
                $content = $decoded;
            }
        }

        if (is_array($content)) {
            return collect($content)
                ->flatMap(fn (mixed $value): array => self::pathsInContent($value))
                ->unique()
                ->values()
                ->all();
        }

        if (! is_string($content)) {
            return [];
        }

        preg_match_all('/["\'](rich-editor\/[A-Za-z0-9._\/-]+)["\']/', $content, $matches);

        return collect($matches[1] ?? [])
            ->filter(fn (string $path): bool => self::isSafePath($path, 'rich-editor'))
            ->unique()
            ->values()
            ->all();
    }

    /** @param iterable<string> $paths */
    public static function deletePaths(iterable $paths): void
    {
        foreach (collect($paths)->unique() as $path) {
            if (self::isSafePath($path, 'rich-editor')) {
                Storage::disk('s3')->delete($path);
            }
        }
    }

    private static function contentImageUrl(string $value): ?string
    {
        if (Str::startsWith($value, ['http://', 'https://'])) {
            return Str::sanitizeUrl($value);
        }

        if (! Str::startsWith($value, 'rich-editor/')) {
            return null;
        }

        if (! self::isSafePath($value, 'rich-editor')) {
            return null;
        }

        return ImageStorage::publicUrl($value);
    }

    private static function isSafePath(string $path, string $directory): bool
    {
        return Str::startsWith($path, trim($directory, '/') . '/')
            && ! Str::contains($path, ['..', '\\'])
            && preg_match('/[\x00-\x1F\x7F]/', $path) !== 1;
    }
}
