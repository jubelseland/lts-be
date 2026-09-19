<?php

namespace App\Filament\App\Resources\Announcements\Pages;

use App\Filament\App\Resources\Announcements\AnnouncementResource;
use App\Models\Announcement;
use Filament\Resources\Pages\EditRecord;
use Filament\Schemas\Schema;
use Illuminate\Database\Eloquent\Model;

class ViewAnnouncement extends EditRecord
{
    protected static string $resource = AnnouncementResource::class;

    protected function authorizeAccess(): void
    {
        abort_unless(AnnouncementResource::canView($this->getRecord()), 403);
    }

    /** @param array<string, mixed> $data */
    protected function mutateFormDataBeforeFill(array $data): array
    {
        $record = $this->getRecord();

        return $record instanceof Announcement
            ? [...$data, ...AnnouncementResource::announcementFormData($record)]
            : $data;
    }

    public function form(Schema $schema): Schema
    {
        return AnnouncementResource::form($schema);
    }

    public function defaultForm(Schema $schema): Schema
    {
        $form = parent::defaultForm($schema);

        return AnnouncementResource::canEdit($this->getRecord())
            ? $form
            : $form->disabled();
    }

    /** @return array<int, mixed> */
    protected function getFormActions(): array
    {
        return AnnouncementResource::canEdit($this->getRecord())
            ? parent::getFormActions()
            : [];
    }

    /** @param array<string, mixed> $data */
    protected function handleRecordUpdate(Model $record, array $data): Model
    {
        abort_unless($record instanceof Announcement && AnnouncementResource::canEdit($record), 403);

        AnnouncementResource::updateAnnouncement($record, $data);

        return $record->refresh();
    }

    protected function getSavedNotificationTitle(): ?string
    {
        return 'Pengumuman berhasil diperbarui';
    }
}
