<?php

namespace App\Filament\Lts\Resources\Cms\Pages\Pages;

use App\Filament\Lts\Resources\Cms\Concerns\AutosavesRichEditorUploads;
use App\Filament\Lts\Resources\Cms\Pages\PageResource;
use App\Models\Page;
use App\Support\PageDraftAutosaver;
use Filament\Actions\Action;
use Filament\Resources\Pages\CreateRecord;
use Illuminate\Database\Eloquent\Model;

class CreatePage extends CreateRecord
{
    use AutosavesRichEditorUploads;

    protected static string $resource = PageResource::class;

    public function updated(string $propertyName, mixed $value): void
    {
        if (! str_starts_with($propertyName, 'data.')) {
            return;
        }

        $page = app(PageDraftAutosaver::class)->save(
            $this->autosaveState(),
            $this->record instanceof Page ? $this->record : null,
        );

        if ($page === null) {
            return;
        }

        $this->record = $page;
        $this->form->model($page)->saveRelationships();
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('preview')
                ->label('Pratinjau halaman')
                ->openUrlInNewTab()
                ->url(fn (): string => route('cms.page.preview', ['slug' => $this->record->slug]))
                ->visible(fn (): bool => $this->record instanceof Page && auth('lts')->user()?->hasPermission('cms.pages.manage')),
        ];
    }

    protected function handleRecordCreation(array $data): Model
    {
        if (! $this->record instanceof Page) {
            return parent::handleRecordCreation($data);
        }

        $this->record->fill($data);
        $this->record->save();

        return $this->record;
    }
}
