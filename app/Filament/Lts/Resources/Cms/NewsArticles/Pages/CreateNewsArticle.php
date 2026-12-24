<?php

namespace App\Filament\Lts\Resources\Cms\NewsArticles\Pages;

use App\Filament\Lts\Resources\Cms\Concerns\AutosavesRichEditorUploads;
use App\Filament\Lts\Resources\Cms\NewsArticles\NewsArticleResource;
use App\Models\LtsUser;
use App\Models\NewsArticle;
use App\Support\NewsArticleDraftAutosaver;
use Filament\Actions\Action;
use Filament\Resources\Pages\CreateRecord;
use Filament\Schemas\Schema;
use Illuminate\Database\Eloquent\Model;

class CreateNewsArticle extends CreateRecord
{
    use AutosavesRichEditorUploads;

    protected static string $resource = NewsArticleResource::class;

    protected static bool $canCreateAnother = false;

    public function getTitle(): string
    {
        return 'Tulis berita';
    }

    /** Autosave turns the page into a draft, and image fields can only read back what they stored through that draft. */
    public function defaultForm(Schema $schema): Schema
    {
        return parent::defaultForm($schema)->model($this->record ?? $this->getModel());
    }

    protected function getCreateFormAction(): Action
    {
        return parent::getCreateFormAction()->label('Simpan sebagai draf');
    }

    protected function getCreatedNotificationTitle(): ?string
    {
        return 'Berita disimpan sebagai draf. Tekan Terbitkan jika sudah siap tampil.';
    }

    protected function getRedirectUrl(): string
    {
        return static::getResource()::getUrl('edit', ['record' => $this->getRecord()]);
    }

    public function updated(string $propertyName, mixed $value): void
    {
        if (! str_starts_with($propertyName, 'data.')) {
            return;
        }

        $author = auth('lts')->user();
        abort_unless($author instanceof LtsUser, 403);

        $article = app(NewsArticleDraftAutosaver::class)->save($this->autosaveState(), $author, $this->record instanceof NewsArticle ? $this->record : null);

        if ($article === null) {
            return;
        }

        $this->record = $article;
        $this->form->model($article)->saveRelationships();
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('preview')
                ->label('Pratinjau halaman')
                ->openUrlInNewTab()
                ->url(fn (): string => route('news.preview', ['slug' => $this->record->slug]))
                ->visible(fn (): bool => $this->record instanceof NewsArticle && auth('lts')->user()?->hasPermission('cms.news.manage')),
        ];
    }

    protected function mutateFormDataBeforeCreate(array $data): array
    {
        $author = auth('lts')->user();
        abort_unless($author instanceof LtsUser, 403);

        $data['author_id'] ??= $author->getKey();

        return $data;
    }

    protected function handleRecordCreation(array $data): Model
    {
        if (! $this->record instanceof NewsArticle) {
            return parent::handleRecordCreation($data);
        }

        $this->record->fill($data);
        $this->record->save();

        return $this->record;
    }
}
