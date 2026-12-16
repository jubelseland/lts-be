<?php

namespace App\Support;

use App\Enums\CmsPublicationStatus;
use App\Models\LtsUser;
use App\Models\NewsArticle;
use App\Models\NewsCategory;
use Carbon\CarbonImmutable;
use Illuminate\Support\Arr;
use Illuminate\Support\Str;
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

        if ($title === '' || mb_strlen($title) > NewsArticleLimits::TITLE) {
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
        ];

        if ($isNew) {
            $attributes['author_id'] = $author->getKey();
        }

        $slugValue = $state['slug'] ?? '';
        $slug = is_string($slugValue) ? trim($slugValue) : '';

        if ($slug === '' && $isNew) {
            $slug = app(CmsSlugGenerator::class)->generateUnique(new NewsArticle, $title);
        }

        if (preg_match('/^[a-z0-9]+(?:-[a-z0-9]+)*$/', $slug) === 1 && mb_strlen($slug) <= NewsArticleLimits::SLUG) {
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

        if (isset($state['author_id']) && is_string($state['author_id']) && Str::isUuid($state['author_id'])) {
            if (LtsUser::query()->whereKey($state['author_id'])->exists()) {
                $attributes['author_id'] = $state['author_id'];
            }
        } elseif (! $isNew && array_key_exists('author_id', $state) && $state['author_id'] === null) {
            $attributes['author_id'] = null;
        }

        foreach ([
            'excerpt' => NewsArticleLimits::EXCERPT,
            'author_display_name' => NewsArticleLimits::AUTHOR_NAME,
            'author_role' => NewsArticleLimits::AUTHOR_ROLE,
            'hero_alt_text' => NewsArticleLimits::HERO_ALT_TEXT,
            'hero_caption' => NewsArticleLimits::HERO_CAPTION,
        ] as $field => $maxLength) {
            if (! array_key_exists($field, $state) || (! is_string($state[$field]) && $state[$field] !== null)) {
                continue;
            }

            if ($state[$field] === null || mb_strlen(trim($state[$field])) <= $maxLength) {
                $attributes[$field] = blank($state[$field]) ? null : trim($state[$field]);
            }
        }

        if (array_key_exists('content', $state) && (is_array($state['content']) || $state['content'] === null)) {
            $attributes['content'] = $state['content'];
        }

        foreach ([
            'content_sections' => $this->sections(...),
            'stats' => $this->stats(...),
            'key_takeaways' => $this->takeaways(...),
            'tags' => $this->tags(...),
        ] as $field => $normalize) {
            if (array_key_exists($field, $state) && (is_array($state[$field]) || $state[$field] === null)) {
                $attributes[$field] = $normalize($state[$field] ?? []);
            }
        }

        if (array_key_exists('published_at', $state) && (is_string($state['published_at']) || $state['published_at'] === null)) {
            try {
                $attributes['published_at'] = filled($state['published_at'])
                    ? CarbonImmutable::parse($state['published_at'], TenantTimezone::DEFAULT)->utc()
                    : null;
            } catch (Throwable) {
                // Keep the last valid date while the user is editing the field.
            }
        }

        $article->fill(Arr::only($attributes, $article->getFillable()));
        $article->save();

        return $article;
    }

    /**
     * @param  array<mixed>  $sections
     * @return array<int, array{heading: string, body: array<string, mixed>|null, quote_text: ?string, quote_author: ?string}>
     */
    private function sections(array $sections): array
    {
        return collect($sections)
            ->filter(fn (mixed $section): bool => is_array($section) && is_string($section['heading'] ?? null) && trim($section['heading']) !== '')
            ->take(NewsArticleLimits::SECTIONS)
            ->map(fn (array $section): array => [
                'heading' => $this->limit($section['heading'], NewsArticleLimits::SECTION_HEADING),
                'body' => is_array($section['body'] ?? null) ? $section['body'] : null,
                'quote_text' => $this->optionalText($section['quote_text'] ?? null, NewsArticleLimits::QUOTE_TEXT),
                'quote_author' => $this->optionalText($section['quote_author'] ?? null, NewsArticleLimits::QUOTE_AUTHOR),
            ])
            ->values()
            ->all();
    }

    /**
     * @param  array<mixed>  $stats
     * @return array<int, array{value: string, label: string}>
     */
    private function stats(array $stats): array
    {
        return collect($stats)
            ->filter(fn (mixed $stat): bool => is_array($stat) && is_string($stat['value'] ?? null) && is_string($stat['label'] ?? null)
                && trim($stat['value']) !== '' && trim($stat['label']) !== '')
            ->take(NewsArticleLimits::STATS)
            ->map(fn (array $stat): array => [
                'value' => $this->limit($stat['value'], NewsArticleLimits::STAT_VALUE),
                'label' => $this->limit($stat['label'], NewsArticleLimits::STAT_LABEL),
            ])
            ->values()
            ->all();
    }

    /**
     * @param  array<mixed>  $points
     * @return array<int, string>
     */
    private function takeaways(array $points): array
    {
        return collect($points)
            ->map(fn (mixed $point): mixed => is_array($point) ? ($point['point'] ?? null) : $point)
            ->filter(fn (mixed $point): bool => is_string($point) && trim($point) !== '')
            ->take(NewsArticleLimits::TAKEAWAYS)
            ->map(fn (string $point): string => $this->limit($point, NewsArticleLimits::TAKEAWAY))
            ->values()
            ->all();
    }

    /**
     * @param  array<mixed>  $tags
     * @return array<int, string>
     */
    private function tags(array $tags): array
    {
        return collect($tags)
            ->filter(fn (mixed $tag): bool => is_string($tag) && trim($tag) !== '')
            ->map(fn (string $tag): string => $this->limit($tag, NewsArticleLimits::TAG))
            ->unique()
            ->take(NewsArticleLimits::TAGS)
            ->values()
            ->all();
    }

    private function optionalText(mixed $value, int $maxLength): ?string
    {
        return is_string($value) && trim($value) !== '' ? $this->limit($value, $maxLength) : null;
    }

    private function limit(string $value, int $maxLength): string
    {
        return mb_substr(trim($value), 0, $maxLength);
    }
}
