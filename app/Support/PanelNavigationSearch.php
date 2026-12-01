<?php

namespace App\Support;

use CharrafiMed\GlobalSearchModal\GlobalSearchResult;
use CharrafiMed\GlobalSearchModal\GlobalSearchResults;
use Filament\Navigation\NavigationItem;
use Illuminate\Contracts\Support\Arrayable;

final class PanelNavigationSearch
{
    public function search(string $query, GlobalSearchResults $results): GlobalSearchResults
    {
        $navigationResults = [];
        $searchTerms = preg_split('/\s+/u', mb_strtolower(trim($query)), flags: PREG_SPLIT_NO_EMPTY) ?: [];

        foreach (filament()->getNavigation() as $group) {
            $this->appendResults($group->getItems(), $group->getLabel() ?? 'Menu', $searchTerms, $navigationResults);
        }

        if ($navigationResults !== []) {
            $results->category('Menu Sidebar', $navigationResults);
        }

        return $results;
    }

    /**
     * @param  array<NavigationItem> | Arrayable<int|string, NavigationItem>  $items
     * @param  list<string>  $searchTerms
     * @param  array<GlobalSearchResult>  $results
     */
    private function appendResults(array | Arrayable $items, string $groupName, array $searchTerms, array &$results): void
    {
        foreach (is_array($items) ? $items : $items->toArray() as $item) {
            if (! $item instanceof NavigationItem) {
                continue;
            }

            $label = $item->getLabel();
            $url = $item->getUrl();
            $searchableText = mb_strtolower($label . ' ' . $groupName);
            $matchesSearch = collect($searchTerms)->every(fn (string $term): bool => str_contains($searchableText, $term));

            if ($url !== null && $url !== '' && $matchesSearch) {
                $results[] = new GlobalSearchResult(
                    title: $label,
                    url: $url,
                    details: ['Modul' => $groupName],
                );
            }

            $childItems = $item->getChildItems();
            if (filled($childItems)) {
                $this->appendResults($childItems, $groupName, $searchTerms, $results);
            }
        }
    }
}
