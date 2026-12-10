<?php

namespace App\Support;

use App\Models\NewsArticle;
use App\Models\Page;
use Illuminate\Support\Str;

class CmsSeoMetadata
{
    public function title(NewsArticle | Page $record): string
    {
        return trim($record->title);
    }

    public function description(NewsArticle | Page $record): ?string
    {
        $description = $record->excerpt;

        if (blank($description)) {
            $description = $this->contentText($record);
        }

        return filled($description) ? Str::limit(Str::squish($description), 160, '') : null;
    }

    private function contentText(NewsArticle | Page $record): string
    {
        if ($record instanceof NewsArticle && filled($record->content_sections)) {
            $sections = collect($record->content_sections)->flatMap(fn (mixed $section): array => is_array($section)
                ? [
                    $section['heading'] ?? null,
                    $this->documentText($section['body'] ?? null),
                    $section['quote_text'] ?? null,
                ]
                : [null]);

            return $sections->filter(fn (mixed $value): bool => is_string($value) && filled($value))->implode(' ');
        }

        return $this->documentText($record->content);
    }

    private function documentText(mixed $node): string
    {
        if (! is_array($node)) {
            return '';
        }

        $text = is_string($node['text'] ?? null) ? [$node['text']] : [];

        foreach (($node['content'] ?? []) as $child) {
            if (is_array($child)) {
                $text[] = $this->documentText($child);
            }
        }

        return implode(' ', array_filter($text, fn (string $value): bool => filled($value)));
    }
}
