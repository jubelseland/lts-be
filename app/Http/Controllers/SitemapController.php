<?php

namespace App\Http\Controllers;

use App\Enums\CmsPublicationStatus;
use App\Models\Competition;
use App\Models\NewsArticle;
use App\Models\Tenant;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Cache;

class SitemapController extends Controller
{
    private const CACHE_KEY = 'sitemap:v1';

    private const CACHE_SECONDS = 3600;

    public function __invoke(): Response
    {
        $xml = Cache::remember(self::CACHE_KEY, self::CACHE_SECONDS, fn (): string => $this->render());

        return response($xml, 200, ['Content-Type' => 'application/xml; charset=UTF-8']);
    }

    private function render(): string
    {
        $entries = [
            ['loc' => route('home')],
            ['loc' => route('tenant-applications.create')],
            ['loc' => route('public.competitions.index')],
            ['loc' => route('public.matches.index')],
            ['loc' => route('news.index')],
        ];

        foreach (Competition::query()->publiclyVisible()->get(['slug', 'updated_at']) as $competition) {
            $entries[] = [
                'loc' => route('public.competitions.show', ['competition' => $competition->slug]),
                'lastmod' => $competition->updated_at?->toAtomString(),
            ];
        }

        foreach (NewsArticle::query()->published()->orderByDesc('published_at')->limit(1000)->get(['slug', 'updated_at']) as $article) {
            $entries[] = [
                'loc' => route('news.detail', ['slug' => $article->slug]),
                'lastmod' => $article->updated_at?->toAtomString(),
            ];
        }

        $tenants = Tenant::query()
            ->where('status', 'active')
            ->whereHas('cmsProfile', fn ($query) => $query->where('status', CmsPublicationStatus::Published->value))
            ->get(['slug', 'updated_at']);

        foreach ($tenants as $tenant) {
            $entries[] = [
                'loc' => route('ssb.detail', ['slug' => $tenant->slug]),
                'lastmod' => $tenant->updated_at?->toAtomString(),
            ];
        }

        $urls = array_map(
            fn (array $entry): string => '<url><loc>' . e($entry['loc']) . '</loc>'
                . (isset($entry['lastmod']) ? '<lastmod>' . e($entry['lastmod']) . '</lastmod>' : '')
                . '</url>',
            $entries,
        );

        return '<?xml version="1.0" encoding="UTF-8"?>'
            . '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">'
            . implode('', $urls)
            . '</urlset>';
    }
}
