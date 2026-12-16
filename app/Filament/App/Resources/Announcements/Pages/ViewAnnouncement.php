<?php

namespace App\Filament\App\Resources\Announcements\Pages;

use App\Filament\App\Resources\Announcements\AnnouncementResource;
use App\Models\Announcement;
use App\Models\User;
use App\Support\TenantTimezone;
use Filament\Actions\Action;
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

    public function getSubheading(): ?string
    {
        $record = $this->getRecord();

        if (! $record instanceof Announcement) {
            return null;
        }

        if ($record->status !== 'published') {
            return 'Draf: belum dikirim ke siapa pun. Simpan perubahan, lalu klik Publikasikan.';
        }

        $user = auth()->user();
        $publishedAt = $record->published_at
            ?->timezone(TenantTimezone::forUser($user instanceof User ? $user : null))
            ->translatedFormat('d M Y H:i');
        $count = AnnouncementResource::notifiedCount($record);

        return "Terbit {$publishedAt}, dikirim ke {$count} pengguna. Perubahan yang disimpan langsung berlaku.";
    }

    /** @return array<int, Action> */
    protected function getHeaderActions(): array
    {
        return [
            AnnouncementResource::publishAnnouncementAction(iconButton: false),
            AnnouncementResource::deleteAnnouncementAction(iconButton: false)
                ->successRedirectUrl(AnnouncementResource::getUrl('index')),
        ];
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
        $record = $this->getRecord();

        return $schema->components(AnnouncementResource::announcementFormComponents(
            savedExpiry: $record instanceof Announcement ? $record->expires_at : null,
        ));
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

    protected function getSaveFormAction(): Action
    {
        return parent::getSaveFormAction()->label('Simpan perubahan');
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
