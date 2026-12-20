<?php

namespace App\Livewire\Concerns;

use Carbon\CarbonInterface;
use Filament\Notifications\Notification as FilamentNotification;
use Illuminate\Contracts\Pagination\Paginator;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Model;
use Livewire\Attributes\Renderless;

/**
 * Shared behaviour of the notification panel used by the SSB, LTS and Platform dashboards.
 *
 * The using component provides `getNotificationPayload()` for its own notification model.
 */
trait PresentsNotificationPanel
{
    private const NOTIFICATIONS_PER_PAGE = 20;

    public function render(): View
    {
        return view('filament.ssb.database-notifications');
    }

    public function getTrigger(): ?View
    {
        return view('filament.ssb.database-notifications-trigger');
    }

    public function getNotifications(): Paginator
    {
        return $this->getNotificationsQuery()->simplePaginate(
            self::NOTIFICATIONS_PER_PAGE,
            pageName: 'database-notifications-page',
        );
    }

    public function getNotificationsCount(): int
    {
        return $this->getNotificationsQuery()->count();
    }

    public function getPanelPollingInterval(): ?string
    {
        return $this->getPollingInterval();
    }

    /**
     * @return array{data: array<int, array<string, mixed>>, meta: array{page: int, per_page: int, total: int, unread_count: int, has_more: bool}}
     */
    #[Renderless]
    public function getNotificationFeed(int $page = 1, string $filter = 'all'): array
    {
        $page = max(1, $page);
        $query = $this->getNotificationsQuery();

        if ($filter === 'unread') {
            $query->whereNull('read_at');
        }

        $total = $query->count();
        $notifications = $query
            ->forPage($page, self::NOTIFICATIONS_PER_PAGE)
            ->get();

        return [
            'data' => $notifications
                ->map(fn (Model $notification): array => $this->getNotificationPayload($notification))
                ->values()
                ->all(),
            'meta' => [
                'page' => $page,
                'per_page' => self::NOTIFICATIONS_PER_PAGE,
                'total' => $total,
                'unread_count' => $this->getUnreadNotificationsCount(),
                'has_more' => $page * self::NOTIFICATIONS_PER_PAGE < $total,
            ],
        ];
    }

    public function clearNotifications(): void
    {
        parent::clearNotifications();

        FilamentNotification::make()
            ->success()
            ->title('Semua notifikasi berhasil dihapus')
            ->send();

        $this->dispatch('close-modal', id: 'database-notifications');
    }

    public function markAllNotificationsAsRead(): void
    {
        parent::markAllNotificationsAsRead();

        FilamentNotification::make()
            ->success()
            ->title('Semua notifikasi ditandai dibaca')
            ->send();

        $this->dispatch('notifications-marked-all-as-read');
    }

    private function notificationCategory(string $icon): string
    {
        return match ($icon) {
            'payment' => 'Pembayaran',
            'announcement' => 'Pengumuman',
            'training' => 'Latihan',
            'attendance' => 'Absensi',
            'leave' => 'Izin',
            'injury' => 'Cedera',
            'marketplace' => 'Marketplace',
            'scholarship' => 'Beasiswa',
            'achievement' => 'Prestasi',
            'entry' => 'Pendaftaran',
            'match' => 'Pertandingan',
            'application' => 'Pendaftaran SSB',
            'subscription' => 'Langganan',
            'withdrawal' => 'Penarikan',
            default => 'Info',
        };
    }

    private function notificationDayGroup(?CarbonInterface $createdAt, string $timezone): string
    {
        $createdAt = $createdAt?->copy()->setTimezone($timezone);

        return match (true) {
            $createdAt?->isSameDay(now($timezone)) === true => 'Hari ini',
            $createdAt?->isSameDay(now($timezone)->subDay()) === true => 'Kemarin',
            default => 'Sebelumnya',
        };
    }
}
