<?php

namespace App\Http\Controllers;

use App\Models\LtsUser;
use App\Models\NewsArticle;
use App\Models\NewsCategory;
use App\Models\Page;
use App\Rules\ReservedCmsPageSlug;
use App\Support\CmsContentRenderer;
use App\Support\CmsSeoMetadata;
use App\Support\NewsArticlePopularity;
use App\Support\NewsArticles;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

class PublicCmsController extends Controller
{
    public function newsIndex(NewsArticlePopularity $popularity): View
    {
        $topStories = $popularity->topStories(1);
        $articles = $this->publishedNews()->whereNotIn('id', $topStories->modelKeys())->paginate(4)->withQueryString();
        $categories = NewsCategory::query()->where('is_active', true)->orderBy('name')->get();
        $categoryStories = $this->publishedNews()
            ->whereIn('news_category_id', $categories->modelKeys())
            ->orderByDesc('published_at')
            ->limit(48)
            ->get()
            ->groupBy('news_category_id')
            ->map(fn (Collection $stories): Collection => $stories->take(4));

        return view('news.index', [
            'articles' => $articles,
            'topStories' => $topStories,
            'popularArticles' => $popularity->popular(),
            'categories' => $categories,
            'categoryStories' => $categoryStories,
            'category' => null,
            'metaTitle' => 'Berita Liga TopSkor',
            'metaDescription' => 'Berita dan informasi resmi Liga TopSkor.',
            'canonicalUrl' => route('news.index'),
        ]);
    }

    public function newsCategory(string $slug): View
    {
        $category = NewsCategory::query()->where('is_active', true)->where('slug', $slug)->firstOrFail();
        $articles = $this->publishedNews()->where('news_category_id', $category->getKey())->paginate(9)->withQueryString();

        return view('news.index', [
            'articles' => $articles,
            'topStories' => collect(),
            'popularArticles' => collect(),
            'categories' => NewsCategory::query()->where('is_active', true)->orderBy('name')->get(),
            'category' => $category,
            'metaTitle' => $category->name . ' — Berita Liga TopSkor',
            'metaDescription' => $category->description ?: 'Berita kategori ' . $category->name . ' dari Liga TopSkor.',
            'canonicalUrl' => route('news.category', ['slug' => $category->slug]),
        ]);
    }

    public function newsDetail(
        string $slug,
        CmsSeoMetadata $seo,
        CmsContentRenderer $renderer,
        NewsArticlePopularity $popularity,
        Request $request,
    ): View {
        $article = NewsArticle::query()->published()->with(['category', 'author', 'media'])->where('slug', $slug)->first();

        if ($article !== null) {
            $popularity->recordView($article, $request->hasSession() ? $request->session()->getId() : null);

            return $this->newsArticleView($article, $seo, $renderer);
        }

        if (NewsArticle::query()->where('slug', $slug)->exists()) {
            abort(404);
        }

        $legacyArticle = NewsArticles::find($slug);

        if ($legacyArticle === null) {
            abort(404, 'Artikel berita tidak ditemukan.');
        }

        return view('news-detail', [
            'article' => $legacyArticle,
            'relatedArticles' => NewsArticles::related($legacyArticle['slug'], 2),
            'prevArticle' => null,
            'nextArticle' => null,
            'metaTitle' => $legacyArticle['title'],
            'metaDescription' => $legacyArticle['summary'] ?? null,
            'canonicalUrl' => route('news.detail', ['slug' => $legacyArticle['slug']]),
            'metaImage' => $legacyArticle['image'] ?? null,
        ]);
    }

    public function newsPreview(string $slug, CmsSeoMetadata $seo, CmsContentRenderer $renderer): View
    {
        $actor = auth('lts')->user();
        abort_unless($actor instanceof LtsUser && $actor->is_active && $actor->hasPermission('cms.news.manage'), 403);

        $article = NewsArticle::query()->with(['category', 'author', 'media'])->where('slug', $slug)->firstOrFail();

        return $this->newsArticleView($article, $seo, $renderer, isPreview: true);
    }

    public function legacyNews(string $slug): RedirectResponse
    {
        if (NewsArticle::query()->where('slug', $slug)->exists()) {
            abort_unless(NewsArticle::query()->published()->where('slug', $slug)->exists(), 404);
        } elseif (NewsArticles::find($slug) === null) {
            abort(404);
        }

        return redirect()->route('news.detail', ['slug' => $slug], 301);
    }

    public function page(string $slug, CmsSeoMetadata $seo, CmsContentRenderer $renderer): View
    {
        abort_if(ReservedCmsPageSlug::isReserved($slug), 404);

        $page = Page::query()->published()->where('slug', $slug)->firstOrFail();

        return $this->cmsPageView($page, $seo, $renderer);
    }

    public function pagePreview(string $slug, CmsSeoMetadata $seo, CmsContentRenderer $renderer): View
    {
        $actor = auth('lts')->user();
        abort_unless($actor instanceof LtsUser && $actor->is_active && $actor->hasPermission('cms.pages.manage'), 403);
        abort_if(ReservedCmsPageSlug::isReserved($slug), 404);

        $page = Page::query()->where('slug', $slug)->firstOrFail();

        return $this->cmsPageView($page, $seo, $renderer, isPreview: true);
    }

    private function cmsPageView(Page $page, CmsSeoMetadata $seo, CmsContentRenderer $renderer, bool $isPreview = false): View
    {
        return view('cms-page', [
            'page' => $page,
            'contentHtml' => $renderer->render($page->content),
            'metaTitle' => $seo->title($page),
            'metaDescription' => $seo->description($page),
            'canonicalUrl' => url('/' . $page->slug),
            'isPreview' => $isPreview,
        ]);
    }

    /**
     * @return Builder<NewsArticle>
     */
    private function publishedNews(): Builder
    {
        return NewsArticle::query()
            ->published()
            ->with(['category', 'author', 'media'])
            ->orderByDesc('published_at')
            ->orderByDesc('created_at');
    }

    private function newsArticleView(NewsArticle $article, CmsSeoMetadata $seo, CmsContentRenderer $renderer, bool $isPreview = false): View
    {
        $sections = $this->articleSections($article, $renderer);

        return view('news.show', [
            'article' => $article,
            'contentHtml' => $renderer->render($article->content),
            'sections' => $sections,
            'keyTakeaways' => $this->keyTakeaways($article->key_takeaways),
            'readingTimeMinutes' => $this->readingTime($article->content_sections ?: $article->content),
            'relatedArticles' => $isPreview ? collect() : $this->relatedArticles($article),
            'previousArticle' => $isPreview ? null : $this->adjacentArticle($article, older: true),
            'nextArticle' => $isPreview ? null : $this->adjacentArticle($article, older: false),
            'metaTitle' => $seo->title($article),
            'metaDescription' => $seo->description($article),
            'canonicalUrl' => route('news.detail', ['slug' => $article->slug]),
            'metaImage' => $article->getFirstMediaUrl('hero') ?: null,
            'isPreview' => $isPreview,
        ]);
    }

    /**
     * @return list<array{id: string, heading: string, body: mixed, quote_text: ?string, quote_author: ?string}>
     */
    private function articleSections(NewsArticle $article, CmsContentRenderer $renderer): array
    {
        $sections = $article->content_sections ?? [];

        if ($sections === [] && $article->content !== null) {
            $sections = [[
                'heading' => 'Isi Artikel',
                'body' => $article->content,
            ]];
        }

        $usedIds = [];

        return collect($sections)
            ->filter(fn (mixed $section): bool => is_array($section) && filled($section['heading'] ?? null))
            ->map(function (array $section) use ($renderer, &$usedIds): array {
                $baseId = Str::slug($section['heading']) ?: 'bagian';
                $id = $baseId;
                $suffix = 2;

                while (in_array($id, $usedIds, true)) {
                    $id = $baseId . '-' . $suffix;
                    $suffix++;
                }

                $usedIds[] = $id;

                return [
                    'id' => $id,
                    'heading' => $section['heading'],
                    'body' => $renderer->render(is_array($section['body'] ?? null) ? $section['body'] : null),
                    'quote_text' => filled($section['quote_text'] ?? null) ? $section['quote_text'] : null,
                    'quote_author' => filled($section['quote_author'] ?? null) ? $section['quote_author'] : null,
                ];
            })
            ->values()
            ->all();
    }

    /**
     * @param  array<mixed>|null  $points
     * @return list<string>
     */
    private function keyTakeaways(?array $points): array
    {
        return collect($points ?? [])
            ->map(fn (mixed $point): mixed => is_array($point)
                ? ($point['point'] ?? $point['value'] ?? $point['text'] ?? null)
                : $point)
            ->filter(fn (mixed $point): bool => is_string($point) && filled($point))
            ->values()
            ->all();
    }

    private function readingTime(mixed $content): int
    {
        $words = collect($this->textNodes($content))->implode(' ');
        preg_match_all('/\p{L}+/u', $words, $matches);

        return max(1, (int) ceil(count($matches[0] ?? []) / 200));
    }

    /** @return list<string> */
    private function textNodes(mixed $content): array
    {
        if (! is_array($content)) {
            return [];
        }

        $text = isset($content['text']) && is_string($content['text']) ? [$content['text']] : [];

        foreach ($content as $key => $value) {
            if ($key !== 'text' && is_array($value)) {
                $text = [...$text, ...$this->textNodes($value)];
            }
        }

        return $text;
    }

    /** @return Collection<int, NewsArticle> */
    private function relatedArticles(NewsArticle $article): Collection
    {
        $related = $this->publishedNews()
            ->whereKeyNot($article->getKey())
            ->where('news_category_id', $article->news_category_id)
            ->limit(2)
            ->get();

        if ($related->count() < 2) {
            $fallback = $this->publishedNews()
                ->whereKeyNot($article->getKey())
                ->whereNotIn('id', $related->modelKeys())
                ->limit(2 - $related->count())
                ->get();

            $related = $related->concat($fallback);
        }

        return $related;
    }

    private function adjacentArticle(NewsArticle $article, bool $older): ?NewsArticle
    {
        $operator = $older ? '<' : '>';
        $direction = $older ? 'desc' : 'asc';

        return $this->publishedNews()
            ->whereKeyNot($article->getKey())
            ->where('published_at', $operator, $article->published_at)
            ->orderBy('published_at', $direction)
            ->first();
    }
}
