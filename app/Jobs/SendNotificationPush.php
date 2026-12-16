<?php

namespace App\Jobs;

use App\Models\Notification;
use App\Models\UserPushToken;
use App\Services\FirebaseMessagingService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Kreait\Firebase\Exception\Messaging\InvalidArgument;
use Kreait\Firebase\Exception\Messaging\InvalidMessage;
use Kreait\Firebase\Exception\Messaging\NotFound;
use Kreait\Firebase\Exception\Messaging\SenderIdMismatch;
use Throwable;

final class SendNotificationPush implements ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;
    use SerializesModels;

    public int $tries = 3;

    /** @var array<int, int> */
    public array $backoff = [10, 60, 300];

    public int $timeout = 45;

    public function __construct(
        public readonly string $notificationId,
        public readonly string $registrationId,
    ) {}

    public function handle(FirebaseMessagingService $messaging): void
    {
        if (! config('services.firebase.enabled')) {
            return;
        }

        $registration = UserPushToken::query()
            ->whereKey($this->registrationId)
            ->where('is_active', true)
            ->first();
        $notification = Notification::query()
            ->whereKey($this->notificationId)
            ->when($registration !== null, fn ($query) => $query
                ->where('tenant_id', $registration->tenant_id)
                ->where('user_id', $registration->user_id))
            ->first();

        if (! $registration instanceof UserPushToken
            || ! $notification instanceof Notification
            || ! $notification->isDeliverableByPush()) {
            return;
        }

        try {
            $messaging->send($notification, $registration);
        } catch (NotFound | SenderIdMismatch | InvalidArgument $exception) {
            $this->deactivate($registration, $exception);

            return;
        } catch (InvalidMessage $exception) {
            if (FirebaseMessagingService::rejectsRegistration($exception->errors())) {
                $this->deactivate($registration, $exception);

                return;
            }

            $registration->update(['last_error_code' => class_basename($exception)]);
            report($exception);
            $this->fail($exception);

            return;
        } catch (Throwable $exception) {
            $registration->update(['last_error_code' => class_basename($exception)]);

            report($exception);

            if (config('queue.default') !== 'sync') {
                throw $exception;
            }

            return;
        }

        $registration->update([
            'last_sent_at' => now(),
            'last_error_code' => null,
        ]);
    }

    public function failed(?Throwable $exception): void
    {
        if ($exception === null) {
            return;
        }

        UserPushToken::query()
            ->whereKey($this->registrationId)
            ->update(['last_error_code' => class_basename($exception)]);
    }

    private function deactivate(UserPushToken $registration, Throwable $exception): void
    {
        $registration->update([
            'is_active' => false,
            'last_error_code' => class_basename($exception),
        ]);
    }
}
