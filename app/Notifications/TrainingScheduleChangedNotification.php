<?php

namespace App\Notifications;

use App\Models\TrainingSession;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Notification;

class TrainingScheduleChangedNotification extends Notification
{
    use Queueable;

    public function __construct(
        private TrainingSession $session,
        private string $action,
    ) {}

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return ['database'];
    }

    /** @return array<string, mixed> */
    public function toArray(object $notifiable): array
    {
        $titles = [
            'cancelled' => 'Sesi latihan dibatalkan',
            'updated' => 'Jadwal latihan berubah',
            'extra' => 'Sesi latihan tambahan',
        ];

        $messages = [
            'cancelled' => 'Sesi pada ' . $this->session->session_date?->toDateString() . ' dibatalkan.',
            'updated' => 'Jam, lokasi, atau pelatih sesi pada ' . $this->session->session_date?->toDateString() . ' berubah.',
            'extra' => 'Ada sesi tambahan pada ' . $this->session->session_date?->toDateString() . '.',
        ];

        return [
            'type' => 'training_schedule_changed',
            'title' => $titles[$this->action] ?? 'Perubahan jadwal latihan',
            'message' => $messages[$this->action] ?? 'Jadwal latihan diperbarui.',
            'action' => $this->action,
            'training_session_id' => (string) $this->session->id,
            'squad_id' => (string) $this->session->squad_id,
            'session_date' => $this->session->session_date?->toDateString(),
        ];
    }
}
