<?php

namespace App\Support;

use App\Models\NewsArticle;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;

class NewsArticlePopularity
{
    public function recordView(NewsArticle $article, ?string $sessionId): void
    {
        if (blank($sessionId)) {
            return;
        }

        $visitorHash = hash('sha256', $sessionId);
        $recentlyViewed = $article->views()
            ->where('visitor_hash', $visitorHash)
            ->where('viewed_at', '>=', now()->subMinutes(30))
            ->exists();

        if ($recentlyViewed) {
            return;
        }

        $article->views()->create([
            'visitor_hash' => $visitorHash,
            'viewed_at' => now(),
        ]);
    }

    /** @return Collection<int, NewsArticle> */
    public function topStories(int $limit = 3): Collection
    {
        return $this->publishedArticles()
            ->withCount([
                'views as recent_views_count' => fn (Builder $query): Builder => $query->where('viewed_at', '>=', now()->subDay()),
            ])
            ->orderByDesc('recent_views_count')
            ->orderByDesc('published_at')
            ->limit($limit)
            ->get();
    }

    /** @return Collection<int, NewsArticle> */
    public function popular(int $limit = 5): Collection
    {
        $periodStart = now()->subDays(7);

        return $this->publishedArticles()
            ->whereHas('views', fn (Builder $query): Builder => $query->where('viewed_at', '>=', $periodStart))
            ->withCount([
                'views as recent_views_count' => fn (Builder $query): Builder => $query->where('viewed_at', '>=', $periodStart),
            ])
            ->orderByDesc('recent_views_count')
            ->orderByDesc('published_at')
            ->limit($limit)
            ->get();
    }

    /**
     * @return Builder<NewsArticle>
     */
    private function publishedArticles(): Builder
    {
        return NewsArticle::query()
            ->published()
            ->with(['category', 'author', 'media']);
    }
}
