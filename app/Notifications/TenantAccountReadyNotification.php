<?php

namespace App\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeEncrypted;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use Illuminate\Support\HtmlString;

/**
 * Tells a newly approved SSB its dashboard is ready and gives the admin their sign-in details,
 * including the initial password the operator set. The queued payload is encrypted for that reason.
 */
class TenantAccountReadyNotification extends Notification implements ShouldBeEncrypted, ShouldQueue
{
    use Queueable;

    public function __construct(
        public readonly string $academyName,
        public readonly string $adminName,
        public readonly string $loginEmail,
        public readonly string $initialPassword,
        public readonly string $loginUrl,
        public readonly ?string $publicPageUrl = null,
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
        $message = (new MailMessage)
            ->subject("Pendaftaran {$this->academyName} disetujui: akun dashboard SSB Anda")
            ->greeting("Halo {$this->adminName},")
            ->line("Selamat! Pendaftaran {$this->academyName} di Liga TopSkor telah disetujui dan dashboard SSB Anda sudah aktif. Gunakan data berikut untuk masuk:")
            ->line(new HtmlString(
                '<table role="presentation" style="width:100%;margin:8px 0 16px;border-collapse:collapse;font-size:15px;">'
                . '<tr><td style="padding:6px 0;color:#64748b;width:40%;">Email</td><td style="padding:6px 0;font-weight:700;color:#1e293b;">' . e($this->loginEmail) . '</td></tr>'
                . '<tr><td style="padding:6px 0;color:#64748b;">Kata sandi awal</td><td style="padding:6px 0;font-weight:700;color:#1e293b;font-family:monospace;">' . e($this->initialPassword) . '</td></tr>'
                . '</table>'
            ))
            ->action('Masuk ke dashboard', $this->loginUrl);

        if ($this->publicPageUrl !== null) {
            $message->line("Halaman publik SSB Anda: {$this->publicPageUrl}");
        }

        return $message
            ->line('Demi keamanan, ganti kata sandi awal ini setelah masuk. Caranya: pilih "Lupa kata sandi?" di halaman masuk, lalu ikuti kode verifikasi yang dikirim ke email ini.')
            ->line('Jangan teruskan email ini kepada orang lain. Jika ada pertanyaan, balas email ini.')
            ->salutation(new HtmlString('Salam,<br>Tim Liga TopSkor'));
    }
}
