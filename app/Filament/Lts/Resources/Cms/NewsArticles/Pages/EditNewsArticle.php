<?php

namespace App\Filament\Lts\Resources\Cms\NewsArticles\Pages;

use App\Enums\CmsPublicationStatus;
use App\Filament\Lts\Resources\Cms\Concerns\AutosavesRichEditorUploads;
use App\Filament\Lts\Resources\Cms\NewsArticles\NewsArticleResource;
use App\Models\LtsUser;
use App\Models\NewsArticle;
use App\Services\CmsEditorialWorkflow;
use App\Support\NewsArticleDraftAutosaver;
use Closure;
use Filament\Actions\Action;
use Filament\Actions\DeleteAction;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\EditRecord;
use Illuminate\Validation\ValidationException;

class EditNewsArticle extends EditRecord
{
    use AutosavesRichEditorUploads;

    protected static string $resource = NewsArticleResource::class;

    public function updated(string $propertyName, mixed $value): void
    {
        if (! str_starts_with($propertyName, 'data.') || ! $this->record instanceof NewsArticle || $this->record->status !== CmsPublicationStatus::Draft) {
            return;
        }

        $article = app(NewsArticleDraftAutosaver::class)->save($this->autosaveState(), $this->cmsActor(), $this->record);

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
                ->requiresConfirmation()->modalHeading('Terbitkan berita?')->modalDescription('Berita akan tampil untuk publik sesuai jadwal terbit.')
                ->action(fn (CmsEditorialWorkflow $workflow) => $this->changeStatus(
                    fn (): mixed => $workflow->publish($this->cmsArticle(), $this->cmsActor()),
                    'Berita diterbitkan',
                )),
            Action::make('archive')->label('Arsipkan')->color('gray')->visible(fn (): bool => $this->cmsActor()->hasPermission('cms.news.manage') && $this->cmsArticle()->status !== CmsPublicationStatus::Archived)
                ->requiresConfirmation()->modalHeading('Arsipkan berita?')->modalDescription('Berita tidak lagi tampil untuk publik.')
                ->action(fn (CmsEditorialWorkflow $workflow) => $this->changeStatus(
                    fn (): mixed => $workflow->archive($this->cmsArticle(), $this->cmsActor()),
                    'Berita diarsipkan',
                )),
        ];
    }

    private function changeStatus(Closure $change, string $successTitle): void
    {
        try {
            $change();
        } catch (ValidationException $exception) {
            Notification::make()
                ->title('Berita belum bisa diterbitkan')
                ->body(collect($exception->errors())->flatten()->implode(' '))
                ->danger()
                ->send();

            return;
        }

        Notification::make()->title($successTitle)->success()->send();

        $this->cmsArticle()->refresh();
        $this->fillForm();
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
