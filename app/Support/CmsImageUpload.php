<?php

namespace App\Support;

use Filament\Forms\Components\SpatieMediaLibraryFileUpload;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Arr;
use Illuminate\Support\Str;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;
use RuntimeException;
use Spatie\MediaLibrary\HasMedia;
use Spatie\MediaLibrary\MediaCollections\FileAdder;

final class CmsImageUpload
{
    public static function configure(
        SpatieMediaLibraryFileUpload $upload,
        ?string $aspectRatio = null,
        ?string $guidance = null,
    ): SpatieMediaLibraryFileUpload {
        $upload
            ->image()
            ->previewable(static fn (SpatieMediaLibraryFileUpload $component): bool => self::containsOnlyTemporaryUploads($component->getState()))
            ->imageEditor()
            ->disk(CmsMediaPolicy::STORAGE_DISK)
            ->visibility('public')
            ->acceptedFileTypes(CmsMediaPolicy::MIME_TYPES)
            ->maxSize(CmsMediaPolicy::MAX_SIZE_KB)
            ->imageEditorAspectRatioOptions($aspectRatio === null ? [null] : [$aspectRatio])
            ->helperText(trim(implode(' ', array_filter([
                $guidance,
                'Format JPG, PNG, atau WebP; maksimal 5 MB. Gambar dikonversi ke WebP.',
                $aspectRatio === null
                    ? 'Gunakan editor untuk melihat dan menyesuaikan foto sebelum disimpan.'
                    : 'Editor akan meminta penyesuaian rasio sebelum gambar disimpan.',
            ]))));

        self::saveAsWebp($upload);

        if ($aspectRatio !== null) {
            $upload
                ->imageAspectRatio($aspectRatio)
                ->automaticallyOpenImageEditorForAspectRatio();
        }

        return $upload;
    }

    /** Compresses to WebP before the file is attached to the media collection. */
    public static function saveAsWebp(SpatieMediaLibraryFileUpload $upload): SpatieMediaLibraryFileUpload
    {
        return $upload
            ->saveUploadedFileUsing(static function (
                SpatieMediaLibraryFileUpload $component,
                TemporaryUploadedFile $file,
                ?Model $record,
            ): ?string {
                if (! $record instanceof HasMedia || ! method_exists($record, 'addMediaFromString')) {
                    return null;
                }

                $realPath = $file->getRealPath();

                if ($realPath === false) {
                    throw new RuntimeException('Gambar CMS tidak dapat dibaca.');
                }

                $name = $component->getMediaName($file)
                    ?? pathinfo($file->getClientOriginalName(), PATHINFO_FILENAME);
                $fileName = $component->getUploadedFileNameForStorage($file);
                $webpFileName = pathinfo($fileName, PATHINFO_FILENAME) . '.webp';

                /** @var FileAdder $mediaAdder */
                $mediaAdder = $record->addMediaFromString(ImageOptimizer::optimizeToWebp($realPath));

                $media = $mediaAdder
                    ->addCustomHeaders([
                        'ACL' => 'public-read',
                        'ContentType' => 'image/webp',
                    ])
                    ->usingFileName(Str::limit($webpFileName, 180, ''))
                    ->usingName($name)
                    ->storingConversionsOnDisk($component->getConversionsDisk() ?? '')
                    ->withCustomProperties($component->getCustomProperties($file))
                    ->withManipulations($component->getManipulations())
                    ->withResponsiveImagesIf($component->hasResponsiveImages())
                    ->withProperties($component->getProperties())
                    ->toMediaCollection($component->getCollection() ?? 'default', $component->getDiskName());

                return $media->getAttributeValue('uuid');
            })
            ->saveRelationshipsUsing(static function (SpatieMediaLibraryFileUpload $component): void {
                $component->saveUploadedFiles();

                $uploadedMedia = collect(Arr::wrap($component->getRawState()))
                    ->filter(fn (mixed $uuid): bool => is_string($uuid) && Str::isUuid($uuid))
                    ->mapWithKeys(fn (string $uuid): array => [$uuid => $uuid])
                    ->all();

                $component->rawState($uploadedMedia);
                $component->deleteAbandonedFiles();
            });
    }

    private static function containsOnlyTemporaryUploads(mixed $state): bool
    {
        $files = is_array($state) ? array_values($state) : [$state];

        return $files !== []
            && collect($files)->every(fn (mixed $file): bool => $file instanceof TemporaryUploadedFile);
    }
}
