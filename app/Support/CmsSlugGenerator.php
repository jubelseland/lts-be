<?php

namespace App\Support;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

class CmsSlugGenerator
{
    public function generateUnique(Model $model, string $source): string
    {
        $baseSlug = Str::slug($source) ?: 'untitled';
        $slug = $baseSlug;
        $suffix = 2;

        while ($this->slugExists($model, $slug)) {
            $slug = $baseSlug . '-' . $suffix;
            $suffix++;
        }

        return $slug;
    }

    private function slugExists(Model $model, string $slug): bool
    {
        $query = $model->newQuery()->where('slug', $slug);

        if ($model->exists) {
            $query->where($model->getQualifiedKeyName(), '<>', $model->getKey());
        }

        return $query->exists();
    }
}
