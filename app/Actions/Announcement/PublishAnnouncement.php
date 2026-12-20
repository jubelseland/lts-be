<?php

namespace App\Actions\Announcement;

use App\Exceptions\ApiException;
use App\Models\Announcement;
use App\Models\User;
use Illuminate\Support\Facades\DB;

final class PublishAnnouncement
{
    public function __construct(private readonly SyncAnnouncementNotifications $notifications) {}

    public function __invoke(Announcement $announcement, User $publisher): Announcement
    {
        if ($publisher->tenant_id === null
            || (string) $announcement->tenant_id !== (string) $publisher->tenant_id
            || (! $publisher->hasRole('admin') && ! $publisher->hasPermission('announcement.publish'))) {
            throw new ApiException('FORBIDDEN_PERMISSION', 'Anda tidak memiliki izin mempublikasikan announcement', 403);
        }

        return DB::transaction(function () use ($announcement, $publisher): Announcement {
            $announcement = Announcement::query()
                ->whereKey($announcement->getKey())
                ->lockForUpdate()
                ->firstOrFail();

            if ($announcement->status === 'published') {
                return $announcement;
            }

            if ($announcement->expires_at?->isPast()) {
                throw new ApiException('ANNOUNCEMENT_EXPIRED', 'Masa berlaku pengumuman sudah lewat. Ubah tanggalnya sebelum dipublikasikan.', 422);
            }

            $announcement->update(['status' => 'published', 'published_at' => now()]);
            ($this->notifications)($announcement, $publisher);

            return $announcement->refresh();
        });
    }
}
