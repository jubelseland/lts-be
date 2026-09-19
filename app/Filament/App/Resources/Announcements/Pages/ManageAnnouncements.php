<?php

namespace App\Filament\App\Resources\Announcements\Pages;

use App\Actions\Announcement\CreateAnnouncement;
use App\Filament\App\Resources\Announcements\AnnouncementResource;
use App\Filament\App\Resources\Pages\ManageTenantRecords;
use App\Models\User;
use Filament\Actions\Action;
use Filament\Notifications\Notification;

class ManageAnnouncements extends ManageTenantRecords
{
    protected static string $resource = AnnouncementResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Action::make('createAnnouncement')
                ->label('Tambah Pengumuman')
                ->schema(AnnouncementResource::announcementFormComponents(isCreate: true))
                ->visible(fn (): bool => AnnouncementResource::canCreate())
                ->action(function (array $data): void {
                    $user = auth()->user();
                    abort_unless($user instanceof User, 403);

                    app(CreateAnnouncement::class)($user, $data);
                    Notification::make()->success()->title('Pengumuman berhasil dibuat')->send();
                }),
        ];
    }
}
