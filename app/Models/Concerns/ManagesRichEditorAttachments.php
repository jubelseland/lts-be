<?php

namespace App\Models\Concerns;

use App\Support\RichEditorStorage;
use Illuminate\Database\Eloquent\Model;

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

    /** @return list<string> */
    protected static function richEditorAttachmentAttributes(): array
    {
        return [];
    }
}
