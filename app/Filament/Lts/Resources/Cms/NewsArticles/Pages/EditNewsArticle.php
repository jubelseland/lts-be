<?php

namespace App\Filament\Lts\Resources\Cms\NewsArticles\Pages;

use App\Enums\CmsPublicationStatus;
use App\Filament\Lts\Resources\Cms\NewsArticles\NewsArticleResource;
use App\Models\LtsUser;
use App\Models\NewsArticle;
use App\Services\CmsEditorialWorkflow;
use App\Support\NewsArticleDraftAutosaver;
use Filament\Actions\Action;
use Filament\Actions\DeleteAction;
use Filament\Resources\Pages\EditRecord;

class EditNewsArticle extends EditRecord
{
    protected static string $resource = NewsArticleResource::class;

    public function updated(string $propertyName, mixed $value): void
    {
        if (! str_starts_with($propertyName, 'data.') || ! $this->record instanceof NewsArticle) {
            return;
        }

        $article = app(NewsArticleDraftAutosaver::class)->save($this->data ?? [], $this->cmsActor(), $this->record);

        if ($article === null) {
            return;
        }

        $this->form->model($article)->saveRelationships();
    }

    protected function getHeaderActions(): array
    {
        return [
            DeleteAction::make()->label('Hapus')->visible(fn (NewsArticle $record): bool => NewsArticleResource::canDelete($record)),
            Action::make('preview')
                ->label('Pratinjau halaman')
                ->openUrlInNewTab()
                ->url(fn (): string => route('news.preview', ['slug' => $this->cmsArticle()->slug]))
                ->visible(fn (): bool => $this->cmsActor()->hasPermission('cms.news.manage')),
            Action::make('publish')->label('Terbitkan')->color('success')->visible(fn (): bool => $this->cmsActor()->hasPermission('cms.news.manage') && $this->cmsArticle()->status !== CmsPublicationStatus::Published)
                ->requiresConfirmation()->action(fn (CmsEditorialWorkflow $workflow) => $workflow->publish($this->cmsArticle(), $this->cmsActor())),
            Action::make('archive')->label('Arsipkan')->color('gray')->visible(fn (): bool => $this->cmsActor()->hasPermission('cms.news.manage') && $this->cmsArticle()->status !== CmsPublicationStatus::Archived)
                ->requiresConfirmation()->action(fn (CmsEditorialWorkflow $workflow) => $workflow->archive($this->cmsArticle(), $this->cmsActor())),
        ];
    }

    private function cmsArticle(): NewsArticle
    {
        abort_unless($this->record instanceof NewsArticle, 404);

        return $this->record;
    }

    private function cmsActor(): LtsUser
    {
        $actor = auth('lts')->user();
        abort_unless($actor instanceof LtsUser, 403);

        return $actor;
    }
}
