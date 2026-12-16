<?php

namespace App\Support;

use App\Enums\CmsPublicationStatus;
use App\Models\Page;
use App\Rules\ReservedCmsPageSlug;
use Carbon\CarbonImmutable;
use Throwable;

class PageDraftAutosaver
{
    /**
     * Persist valid page fields to a draft while the editor is being filled.
     *
     * @param  array<string, mixed>  $state
     */
    public function save(array $state, ?Page $page = null): ?Page
    {
        if ($page !== null) {
            $page->refresh();

            if ($page->status !== CmsPublicationStatus::Draft) {
                return null;
            }
        }

        $titleValue = $state['title'] ?? $page?->title ?? '';

        if (! is_string($titleValue)) {
            return null;
        }

        $title = trim($titleValue);

        if ($title === '' || mb_strlen($title) > 220) {
            return null;
        }

        $isNew = $page === null;
        $page ??= new Page;
        $slugValue = $state['slug'] ?? $page->slug ?? '';
        $slug = is_string($slugValue) ? trim($slugValue) : '';

        if ($slug === '' && $isNew) {
            $slug = app(CmsSlugGenerator::class)->generateUnique(new Page, $title);
        }

        $attributes = ['title' => $title];

        if (preg_match('/^[a-z0-9]+(?:-[a-z0-9]+)*$/', $slug) === 1 && mb_strlen($slug) <= 220 && ! ReservedCmsPageSlug::isReserved($slug)) {
            $slugQuery = Page::query()->where('slug', $slug);

            if ($page->exists) {
                $slugQuery->whereKeyNot($page->getKey());
            }

            if (! $slugQuery->exists()) {
                $attributes['slug'] = $slug;
            } elseif ($isNew) {
                return null;
            }
        } elseif ($isNew) {
            return null;
        }

        if (array_key_exists('excerpt', $state) && (is_string($state['excerpt']) || $state['excerpt'] === null)) {
            if ($state['excerpt'] === null || mb_strlen($state['excerpt']) <= 1000) {
                $attributes['excerpt'] = blank($state['excerpt']) ? null : $state['excerpt'];
            }
        }

        if (array_key_exists('content', $state) && (is_array($state['content']) || $state['content'] === null)) {
            $attributes['content'] = $state['content'];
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

        if ($isNew) {
            $page->status = CmsPublicationStatus::Draft;
        }

        $page->fill($attributes);
        $page->save();

        return $page;
    }
}
