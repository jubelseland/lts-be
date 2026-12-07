<?php

namespace App\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class TenantApplicationApprovedNotification extends Notification
{
    use Queueable;

    public function __construct(private readonly string $contactName, private readonly string $academyName) {}

    /**
     * Get the notification's delivery channels.
     *
     * @return array<int, string>
     */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    /**
     * Get the mail representation of the notification.
     */
    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject('Pendaftaran SSB disetujui | LigaTopSkor')
            ->greeting("Halo, {$this->contactName}")
            ->line("Pengajuan {$this->academyName} telah disetujui oleh tim LigaTopSkor.")
            ->line('Tim kami akan menyiapkan akun admin SSB dan mengirimkan tautan pengaturan kata sandi ke alamat email ini.');
    }
}
