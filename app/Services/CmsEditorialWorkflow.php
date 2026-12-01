<?php

namespace App\Services;

use App\Enums\CmsPublicationStatus;
use App\Models\LtsUser;
use App\Models\NewsArticle;
use App\Models\Page;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Validation\ValidationException;

class CmsEditorialWorkflow
{
    public function publish(NewsArticle | Page $record, LtsUser $actor): Model
    {
        $this->authorize($actor, $record);

        $errors = [];

        if (blank($record->title)) {
            $errors['title'] = 'Judul wajib diisi sebelum konten diterbitkan.';
        }

        if (blank($record->slug)) {
            $errors['slug'] = 'Slug wajib diisi sebelum konten diterbitkan.';
        }

        if ($record instanceof NewsArticle) {
            if (! $record->category?->is_active) {
                $errors['news_category_id'] = 'Pilih kategori berita yang masih aktif.';
            }

            if (! $this->hasNewsArticleContent($record)) {
                $errors['content'] = 'Isi berita wajib diisi sebelum diterbitkan.';
            }
        }

        if ($record instanceof Page && ! $this->hasText($record->content)) {
            $errors['content'] = 'Isi halaman wajib diisi sebelum diterbitkan.';
        }

        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }

        $record->status = CmsPublicationStatus::Published;
        $record->published_at ??= now();
        $record->save();

        return $record->refresh();
    }

    public function archive(NewsArticle | Page $record, LtsUser $actor): Model
    {
        $this->authorize($actor, $record);
        $record->status = CmsPublicationStatus::Archived;
        $record->save();

        return $record->refresh();
    }

    private function authorize(LtsUser $actor, NewsArticle | Page $record): void
    {
        $permission = match (true) {
            $record instanceof NewsArticle => 'cms.news.manage',
            $record instanceof Page => 'cms.pages.manage',
            Page::class => 'cms.pages.manage',
        };

        abort_unless($actor->is_active && $actor->hasPermission($permission), 403);
    }

    private function hasNewsArticleContent(NewsArticle $article): bool
    {
        foreach ($article->content_sections ?? [] as $section) {
            if (! is_array($section)) {
                continue;
            }

            $body = $section['body'] ?? null;

            if (is_array($body) && $this->hasText($body)) {
                return true;
            }
        }

        return $this->hasText($article->content);
    }

    /** @param array<string, mixed>|null $document */
    private function hasText(?array $document): bool
    {
        if ($document === null) {
            return false;
        }

        $text = '';
        $pending = [$document];

        while ($pending !== []) {
            $node = array_pop($pending);

            if (is_string($node['text'] ?? null)) {
                $text .= $node['text'];
            }

            foreach (($node['content'] ?? []) as $child) {
                if (is_array($child)) {
                    $pending[] = $child;
                }
            }
        }

        return filled(trim($text));
    }
}
