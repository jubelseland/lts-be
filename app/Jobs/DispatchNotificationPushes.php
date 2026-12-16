<?php

namespace App\Jobs;

use App\Models\Notification;
use App\Models\UserPushToken;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;

final class DispatchNotificationPushes implements ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;
    use SerializesModels;

    public function __construct(
        public readonly string $notificationId,
    ) {}

    public function handle(): void
    {
        if (! config('services.firebase.enabled')) {
            return;
        }

        $notification = Notification::query()->find($this->notificationId);

        if (! $notification instanceof Notification || ! $notification->isDeliverableByPush()) {
            return;
        }

        if (! $notification->user()
            ->where('tenant_id', $notification->tenant_id)
            ->where('is_active', true)
            ->exists()) {
            return;
        }

        $registrationIds = UserPushToken::query()
            ->where('tenant_id', $notification->tenant_id)
            ->where('user_id', $notification->user_id)
            ->where('is_active', true)
            ->pluck('id');

        if ($registrationIds->isEmpty()) {
            Log::debug('Firebase push skipped because the recipient has no active registration.', [
                'notification_id' => (string) $notification->getKey(),
                'notification_type' => (string) $notification->type,
                'tenant_id' => (string) $notification->tenant_id,
                'user_id' => (string) $notification->user_id,
            ]);

            return;
        }

        $registrationIds->each(fn (string $registrationId): mixed => SendNotificationPush::dispatch(
            (string) $notification->getKey(),
            $registrationId,
        ));
    }
}
