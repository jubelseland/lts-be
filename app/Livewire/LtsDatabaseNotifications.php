<?php

namespace App\Livewire;

use App\Livewire\Concerns\PresentsNotificationPanel;
use App\Support\TenantTimezone;
use Filament\Livewire\DatabaseNotifications as BaseDatabaseNotifications;
use Illuminate\Notifications\DatabaseNotification;
use Illuminate\Support\Str;
use Livewire\Attributes\On;
use Livewire\Attributes\Renderless;

class LtsDatabaseNotifications extends BaseDatabaseNotifications
{
    use PresentsNotificationPanel;

    /** The panel updates the row itself, so these two skip the re-render. */
    #[Renderless]
    #[On('markedNotificationAsRead')]
    public function markNotificationAsRead(string $id): void
    {
        parent::markNotificationAsRead($id);
    }

    #[Renderless]
    #[On('notificationClosed')]
    public function removeNotification(string $id): void
    {
        parent::removeNotification($id);
    }

    public function getEmptyStateDescription(): string
    {
        return 'Pendaftaran, pembayaran, dan pertandingan yang perlu ditindaklanjuti akan muncul di sini.';
    }

    /**
     * @return array<string, mixed>
     */
    public function getNotificationPayload(DatabaseNotification $notification): array
    {
        $data = is_array($notification->getAttribute('data')) ? $notification->getAttribute('data') : [];
        $url = $data['actions'][0]['url'] ?? null;
        $url = is_string($url) && filled($url) ? $url : null;
        $icon = $this->notificationIcon($data, $url);
        $createdAt = $notification->created_at;

        return [
            'id' => (string) $notification->getKey(),
            'read' => $notification->read(),
            'title' => trim(strip_tags((string) ($data['title'] ?? ''))) ?: 'Notifikasi',
            'body' => trim(strip_tags((string) ($data['body'] ?? ''))),
            'date' => $createdAt?->diffForHumans() ?? '',
            'status' => (string) ($data['status'] ?? 'info'),
            'icon' => $icon,
            'category' => $this->notificationCategory($icon),
            'group' => $this->notificationDayGroup($createdAt, TenantTimezone::DEFAULT),
            'timestamp' => $createdAt?->getTimestamp() ?? 0,
            'url' => $url,
            'openUrl' => null,
            'markReadUrl' => null,
            'deleteUrl' => null,
            'x' => 0,
            'dragging' => false,
            'moved' => false,
            'gone' => false,
        ];
    }

    /**
     * Notifications stored before the category was recorded are recognised by the page they link to.
     *
     * @param  array<string, mixed>  $data
     */
    private function notificationIcon(array $data, ?string $url): string
    {
        $category = $data['viewData']['category'] ?? null;

        if (is_string($category) && filled($category)) {
            return $category;
        }

        return match (true) {
            Str::contains((string) $url, 'competition-entries') => 'entry',
            Str::contains((string) $url, 'competition-matches') => 'match',
            Str::contains((string) $url, 'competition-invoices') => 'payment',
            Str::contains((string) $url, 'tenant-applications') => 'application',
            default => 'default',
        };
    }
}
