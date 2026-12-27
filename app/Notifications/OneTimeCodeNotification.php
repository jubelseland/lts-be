<?php

namespace App\Notifications;

use App\Enums\OneTimeCodePurpose;
use App\Services\OneTimeCodeService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeEncrypted;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use Illuminate\Support\HtmlString;

/**
 * Emails a one-time code. The queued payload is encrypted because it carries the code itself.
 */
class OneTimeCodeNotification extends Notification implements ShouldBeEncrypted, ShouldQueue
{
    use Queueable;

    public function __construct(
        public readonly OneTimeCodePurpose $purpose,
        public readonly string $code,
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
        $minutes = OneTimeCodeService::LIFETIME_MINUTES;

        return (new MailMessage)
            ->subject($this->purpose->mailSubject())
            ->greeting('Halo,')
            ->line($this->purpose->mailIntro())
            ->line(new HtmlString(
                '<p style="margin:24px 0;text-align:center;font-size:32px;font-weight:700;letter-spacing:8px;color:#1e293b;">'
                . e($this->code)
                . '</p>'
            ))
            ->line("Kode ini berlaku {$minutes} menit dan hanya dapat dipakai satu kali. Jangan berikan kode ini kepada siapa pun, termasuk yang mengaku dari tim Liga TopSkor.")
            ->line($this->purpose->mailIgnoreNotice())
            ->salutation(new HtmlString('Salam,<br>Tim Liga TopSkor'));
    }
}
