<?php

namespace App\Filament\App\Resources\Announcements\Pages;

use App\Actions\Announcement\CreateAnnouncement;
use App\Actions\Announcement\PublishAnnouncement;
use App\Filament\App\Resources\Announcements\AnnouncementResource;
use App\Filament\App\Resources\Pages\ManageTenantRecords;
use App\Models\User;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Filament\Support\Enums\Width;

class ManageAnnouncements extends ManageTenantRecords
{
    protected static string $resource = AnnouncementResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Action::make('createAnnouncement')
                ->label('Tambah Pengumuman')
                ->schema(AnnouncementResource::announcementFormComponents(isCreate: true))
                ->modalWidth(Width::FourExtraLarge)
                ->modalSubmitActionLabel('Simpan pengumuman')
                ->visible(fn (): bool => AnnouncementResource::canCreate())
                ->action(function (array $data): void {
                    $user = auth()->user();
                    abort_unless($user instanceof User, 403);

                    $publishNow = (bool) ($data['publish_now'] ?? false);
                    abort_unless(! $publishNow || AnnouncementResource::canPublish(), 403);
                    $announcement = app(CreateAnnouncement::class)($user, $data);

                    if ($publishNow) {
                        app(PublishAnnouncement::class)($announcement, $user);
                    }

                    Notification::make()
                        ->success()
                        ->title($publishNow ? 'Pengumuman berhasil dibuat dan dipublikasikan' : 'Pengumuman berhasil dibuat sebagai draft')
                        ->body($publishNow ? 'Dikirim ke ' . AnnouncementResource::notifiedCount($announcement) . ' pengguna.' : null)
                        ->send();
                }),
        ];
    }
}
