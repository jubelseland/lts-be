<?php

namespace App\Support;

use Filament\Forms\Components\RichEditor;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use League\Flysystem\UnableToCheckFileExistence;
use Livewire\Component;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;

final class RichEditorStorage
{
    public static function configure(RichEditor $editor, string $directory, ?string $guidance = null): RichEditor
    {
        return $editor
            ->fileAttachmentsDisk('s3')
            ->fileAttachmentsDirectory($directory)
            ->fileAttachmentsVisibility('public')
            ->fileAttachmentsAcceptedFileTypes(ImageStorage::acceptedMimeTypes())
            ->fileAttachmentsMaxSize(ImageStorage::MAX_SIZE_KB)
            ->helperText(trim(ImageStorage::uploadHelperText() . ' ' . ($guidance ?? '')))
            ->saveUploadedFileAttachmentUsing(fn (TemporaryUploadedFile $file, Component $livewire): string => self::storeUpload($file, $directory, $livewire))
            ->getFileAttachmentUrlUsing(fn (mixed $file): ?string => self::url($file, $directory))
            ->preventFileAttachmentPathTampering(allowFilePathUsing: fn (string $file, ?Model $record): bool => self::isStoredOnRecord($file, $directory, $record));
    }

    /** A page that autosaves already stored the upload once, so the final save reuses that file. */
    private static function storeUpload(TemporaryUploadedFile $file, string $directory, Component $livewire): string
    {
        if (! property_exists($livewire, 'storedRichEditorUploads')) {
            return self::store($file, $directory);
        }

        return $livewire->storedRichEditorUploads[$file->getFilename()] ??= self::store($file, $directory);
    }

    /** Filament only looks at the column named after the field, which misses editors nested inside a repeater. */
    private static function isStoredOnRecord(string $file, string $directory, ?Model $record): bool
    {
        return $record !== null
            && self::isSafePath($file, $directory)
            && method_exists($record, 'hasRichEditorAttachment')
            && $record->hasRichEditorAttachment($file);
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

        if (self::isSafePath($file, $directory)) {
            return ImageStorage::publicUrl($file);
        }

        if (! self::isLegacyPublicPath($file)) {
            return null;
        }

        try {
            return Storage::disk('public')->exists($file)
                ? Storage::disk('public')->url($file)
                : null;
        } catch (UnableToCheckFileExistence) {
            return null;
        }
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

        $decoded = json_decode($content, true);

        if (is_array($decoded)) {
            return self::pathsInContent($decoded);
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

    private static function isLegacyPublicPath(string $path): bool
    {
        return preg_match('/^[A-Za-z0-9_-][A-Za-z0-9._-]{0,254}$/', $path) === 1
            && ! Str::contains($path, '..')
            && preg_match('/[\x00-\x1F\x7F]/', $path) !== 1;
    }
}
