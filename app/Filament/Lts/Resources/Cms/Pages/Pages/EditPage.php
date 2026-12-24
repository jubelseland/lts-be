<?php

namespace App\Filament\Lts\Resources\Cms\Pages\Pages;

use App\Enums\CmsPublicationStatus;
use App\Filament\Lts\Resources\Cms\Concerns\AutosavesRichEditorUploads;
use App\Filament\Lts\Resources\Cms\Pages\PageResource;
use App\Models\LtsUser;
use App\Models\Page;
use App\Services\CmsEditorialWorkflow;
use App\Support\PageDraftAutosaver;
use Filament\Actions\Action;
use Filament\Actions\DeleteAction;
use Filament\Resources\Pages\EditRecord;

class EditPage extends EditRecord
{
    use AutosavesRichEditorUploads;

    protected static string $resource = PageResource::class;

    public function updated(string $propertyName, mixed $value): void
    {
        if (! str_starts_with($propertyName, 'data.') || ! $this->record instanceof Page || $this->record->status !== CmsPublicationStatus::Draft) {
            return;
        }

        $page = app(PageDraftAutosaver::class)->save($this->autosaveState(), $this->record);

        if ($page === null) {
            return;
        }

        $this->form->model($page)->saveRelationships();
    }

    protected function getHeaderActions(): array
    {
        return [
            DeleteAction::make()->label('Hapus')->visible(fn (Page $record): bool => PageResource::canDelete($record)),
            Action::make('preview')
                ->label('Pratinjau halaman')
                ->openUrlInNewTab()
                ->url(fn (): string => route('cms.page.preview', ['slug' => $this->cmsPage()->slug]))
                ->visible(fn (): bool => $this->cmsActor()->hasPermission('cms.pages.manage')),
            Action::make('publish')->label('Terbitkan')->color('success')->visible(fn (): bool => $this->cmsActor()->hasPermission('cms.pages.manage') && $this->cmsPage()->status !== CmsPublicationStatus::Published)
                ->requiresConfirmation()->action(fn (CmsEditorialWorkflow $workflow) => $workflow->publish($this->cmsPage(), $this->cmsActor())),
            Action::make('archive')->label('Arsipkan')->color('gray')->visible(fn (): bool => $this->cmsActor()->hasPermission('cms.pages.manage') && $this->cmsPage()->status !== CmsPublicationStatus::Archived)
                ->requiresConfirmation()->action(fn (CmsEditorialWorkflow $workflow) => $workflow->archive($this->cmsPage(), $this->cmsActor())),
        ];
    }

    private function cmsPage(): Page
    {
        abort_unless($this->record instanceof Page, 404);

        return $this->record;
    }

    private function cmsActor(): LtsUser
    {
        $actor = auth('lts')->user();
        abort_unless($actor instanceof LtsUser, 403);

        return $actor;
    }
}
