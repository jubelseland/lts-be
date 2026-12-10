<?php

namespace App\Support;

use App\Enums\CmsPublicationStatus;
use App\Models\LtsUser;
use App\Models\NewsArticle;
use App\Models\NewsCategory;
use Carbon\CarbonImmutable;
use Illuminate\Support\Arr;
use Throwable;

class NewsArticleDraftAutosaver
{
    /**
     * Persist valid form values to a draft without running full form validation.
     *
     * @param  array<string, mixed>  $state
     */
    public function save(array $state, LtsUser $author, ?NewsArticle $article = null): ?NewsArticle
    {
        if ($article !== null) {
            $article->refresh();

            if ($article->status !== CmsPublicationStatus::Draft) {
                return null;
            }
        }

        $categoryId = $state['news_category_id'] ?? $article?->news_category_id;
        $titleValue = $state['title'] ?? $article?->title ?? '';

        if (! is_string($categoryId) || ! is_string($titleValue)) {
            return null;
        }

        $title = trim($titleValue);

        $categoryQuery = NewsCategory::query()->whereKey($categoryId);

        if ($article === null || $categoryId !== $article->news_category_id) {
            $categoryQuery->where('is_active', true);
        }

        if (! $categoryQuery->exists()) {
            return null;
        }

        if ($title === '' || mb_strlen($title) > 220) {
            return null;
        }

        $isNew = $article === null;
        $article ??= new NewsArticle;

        if ($isNew) {
            $article->status = CmsPublicationStatus::Draft;
        }

        $attributes = [
            'news_category_id' => $categoryId,
            'title' => $title,
            'author_id' => $author->getKey(),
        ];

        $slugValue = $state['slug'] ?? '';
        $slug = is_string($slugValue) ? trim($slugValue) : '';

        if ($slug === '' && $isNew) {
            $slug = app(CmsSlugGenerator::class)->generateUnique(new NewsArticle, $title);
        }

        if (preg_match('/^[a-z0-9]+(?:-[a-z0-9]+)*$/', $slug) === 1 && mb_strlen($slug) <= 220) {
            $slugQuery = NewsArticle::query()->where('slug', $slug);

            if ($article->exists) {
                $slugQuery->where('id', '<>', $article->getKey());
            }

            if (! $slugQuery->exists()) {
                $attributes['slug'] = $slug;
            } elseif ($isNew) {
                $attributes['slug'] = app(CmsSlugGenerator::class)->generateUnique(new NewsArticle, $title);
            }
        } elseif ($isNew) {
            $attributes['slug'] = app(CmsSlugGenerator::class)->generateUnique(new NewsArticle, $title);
        }

        if (isset($state['author_id']) && (is_string($state['author_id']) || is_numeric($state['author_id']))) {
            if (LtsUser::query()->whereKey($state['author_id'])->exists()) {
                $attributes['author_id'] = $state['author_id'];
            }
        }

        foreach ([
            'excerpt' => 1000,
            'author_display_name' => 180,
            'author_role' => 180,
            'hero_alt_text' => 255,
            'hero_caption' => 500,
        ] as $field => $maxLength) {
            if (! array_key_exists($field, $state) || (! is_string($state[$field]) && $state[$field] !== null)) {
                continue;
            }

            if ($state[$field] === null || mb_strlen($state[$field]) <= $maxLength) {
                $attributes[$field] = blank($state[$field]) ? null : $state[$field];
            }
        }

        foreach (['content', 'content_sections', 'stats', 'key_takeaways', 'tags'] as $field) {
            if (array_key_exists($field, $state) && (is_array($state[$field]) || $state[$field] === null)) {
                $attributes[$field] = $state[$field];
            }
        }

        if (array_key_exists('published_at', $state) && (is_string($state['published_at']) || $state['published_at'] === null)) {
            try {
                $attributes['published_at'] = filled($state['published_at'])
                    ? CarbonImmutable::parse($state['published_at'])
                    : null;
            } catch (Throwable) {
                // Keep the last valid date while the user is editing the field.
            }
        }

        $article->fill(Arr::only($attributes, $article->getFillable()));
        $article->save();

        return $article;
    }
}
