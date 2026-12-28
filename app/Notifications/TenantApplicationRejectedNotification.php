<?php

namespace App\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use Illuminate\Support\HtmlString;

/**
 * Tells an applicant their SSB application was not approved and why, so they can apply again.
 */
class TenantApplicationRejectedNotification extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(
        public readonly string $academyName,
        public readonly string $contactName,
        public readonly string $reason,
        public readonly string $applyAgainUrl,
    ) {
        $this->afterCommit();
    }

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject("Hasil peninjauan pendaftaran {$this->academyName}")
            ->greeting("Halo {$this->contactName},")
            ->line("Terima kasih telah mendaftarkan {$this->academyName} di Liga TopSkor. Setelah kami tinjau, pendaftaran ini belum dapat kami setujui.")
            ->line(new HtmlString(
                '<p style="margin:8px 0 4px;color:#64748b;font-size:14px;">Alasan dari tim peninjau:</p>'
                . '<blockquote style="margin:0 0 16px;padding:12px 16px;border-left:4px solid #cbd5e1;background:#f8fafc;color:#1e293b;white-space:pre-line;">'
                . e($this->reason)
                . '</blockquote>'
            ))
            ->line('Anda dapat mendaftar kembali setelah melengkapi hal di atas.')
            ->action('Daftar kembali', $this->applyAgainUrl)
            ->line('Jika ada pertanyaan, balas email ini.')
            ->salutation(new HtmlString('Salam,<br>Tim Liga TopSkor'));
    }
}
