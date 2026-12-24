<?php

namespace App\Models\Concerns;

use App\Support\RichEditorStorage;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Arr;

trait ManagesRichEditorAttachments
{
    /** @var list<string> */
    protected array $richEditorAttachmentPathsPendingDeletion = [];

    protected static function bootManagesRichEditorAttachments(): void
    {
        static::updating(function (Model $model): void {
            foreach ($model->richEditorAttachmentAttributes() as $attribute) {
                if (! $model->isDirty($attribute)) {
                    continue;
                }

                $oldPaths = RichEditorStorage::pathsInContent($model->getRawOriginal($attribute));
                $newPaths = RichEditorStorage::pathsInContent($model->getAttribute($attribute));
                $model->richEditorAttachmentPathsPendingDeletion = array_merge(
                    $model->richEditorAttachmentPathsPendingDeletion,
                    array_diff($oldPaths, $newPaths),
                );
            }
        });

        static::updated(function (Model $model): void {
            RichEditorStorage::deletePaths($model->richEditorAttachmentPathsPendingDeletion);
            $model->richEditorAttachmentPathsPendingDeletion = [];
        });

        static::deleted(function (Model $model): void {
            $paths = collect($model->richEditorAttachmentAttributes())
                ->flatMap(fn (string $attribute): array => RichEditorStorage::pathsInContent($model->getRawOriginal($attribute)))
                ->all();

            RichEditorStorage::deletePaths($paths);
        });
    }

    /** Whether the stored content already uses this image, at any depth. */
    public function hasRichEditorAttachment(string $path): bool
    {
        foreach (static::richEditorAttachmentAttributes() as $attribute) {
            $content = $this->getRawOriginal($attribute);
            $decoded = is_string($content) ? json_decode($content, true) : $content;

            if (in_array($path, Arr::flatten(Arr::wrap($decoded)), true) || in_array($path, RichEditorStorage::pathsInContent($content), true)) {
                return true;
            }
        }

        return false;
    }

    /** @return list<string> */
    protected static function richEditorAttachmentAttributes(): array
    {
        return [];
    }
}
