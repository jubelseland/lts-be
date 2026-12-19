<?php

namespace App\Jobs;

use App\Models\LtsUser;
use App\Models\OperatorPushToken;
use App\Models\PlatformUser;
use App\Services\FirebaseMessagingService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Notifications\DatabaseNotification;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;
use Kreait\Firebase\Exception\Messaging\InvalidMessage;
use Kreait\Firebase\Exception\Messaging\NotFound;
use Kreait\Firebase\Exception\Messaging\SenderIdMismatch;
use Throwable;

/**
 * Pushes one LTS or Platform notification to one browser of its recipient.
 */
final class SendOperatorPush implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    /** @var array<int, int> */
    public array $backoff = [10, 60, 300];

    public int $timeout = 45;

    public function __construct(
        public readonly string $notificationId,
        public readonly string $tokenId,
    ) {}

    public function handle(FirebaseMessagingService $messaging): void
    {
        if (! config('services.firebase.enabled')) {
            return;
        }

        $token = OperatorPushToken::query()->with('owner')->whereKey($this->tokenId)->where('is_active', true)->first();
        $operator = $token?->owner;

        if (! $token || (! $operator instanceof LtsUser && ! $operator instanceof PlatformUser) || ! $operator->is_active) {
            return;
        }

        // Read through the owner, so a token can never receive somebody else's notification.
        $notification = $operator->notifications()->whereKey($this->notificationId)->first();

        if (! $notification || ! $this->isStillNews($notification)) {
            return;
        }

        try {
            $messaging->sendData($token->firebase_installation_id, $this->payload($notification, $operator));
        } catch (NotFound | SenderIdMismatch $exception) {
            $this->deactivate($token, $exception);

            return;
        } catch (InvalidMessage $exception) {
            if (FirebaseMessagingService::rejectsRegistration($exception->errors())) {
                $this->deactivate($token, $exception);

                return;
            }

            $token->update(['last_error_code' => class_basename($exception)]);
            report($exception);
            $this->fail($exception);

            return;
        } catch (Throwable $exception) {
            $token->update(['last_error_code' => class_basename($exception)]);
            report($exception);

            if (config('queue.default') !== 'sync') {
                throw $exception;
            }

            return;
        }

        $token->update(['last_sent_at' => now(), 'last_error_code' => null]);
    }

    /**
     * Age counts from the event itself, so notifications written late by a queue backlog stay silent.
     */
    private function isStillNews(DatabaseNotification $notification): bool
    {
        $occurredAt = $notification->data['viewData']['occurred_at'] ?? null;
        $occurredAt = is_string($occurredAt) ? Carbon::parse($occurredAt) : $notification->created_at;

        return $notification->unread()
            && $occurredAt->gte(now()->subMinutes((int) config('services.firebase.push_max_age_minutes')));
    }

    /**
     * Push content passes through Google and shows on lock screens, so it names no person, SSB or amount.
     *
     * @return array<string, string>
     */
    private function payload(DatabaseNotification $notification, LtsUser | PlatformUser $operator): array
    {
        $category = (string) ($notification->data['viewData']['category'] ?? 'default');
        $destination = $notification->data['actions'][0]['url'] ?? null;
        $guard = $operator instanceof LtsUser ? 'lts' : 'platform';

        return [
            'notification_id' => (string) $notification->getKey(),
            'type' => 'operator_' . $category,
            'panel' => $guard,
            'open_url' => route($guard . '.notifications.open', ['notification' => $notification->getKey()], absolute: false),
            'title' => Str::limit(strip_tags((string) ($notification->data['title'] ?? 'Notifikasi')), 80),
            'body' => match ($category) {
                'payment' => 'Ada pembaruan pembayaran yang perlu diperiksa.',
                'subscription' => 'Ada bukti pembayaran langganan yang perlu diperiksa.',
                'withdrawal' => 'Ada pembaruan permintaan penarikan dana.',
                'application' => 'Ada pendaftaran SSB baru yang menunggu peninjauan.',
                'entry' => 'Ada pendaftaran peserta yang menunggu peninjauan.',
                'match' => 'Ada pertandingan yang menunggu hasil resmi.',
                default => 'Anda memiliki notifikasi baru.',
            },
            ...(is_string($destination) && $destination !== '' ? ['destination' => $destination] : []),
        ];
    }

    private function deactivate(OperatorPushToken $token, Throwable $exception): void
    {
        $token->update(['is_active' => false, 'last_error_code' => class_basename($exception)]);
    }
}
