<?php

namespace App\Observers;

use App\Jobs\SendOperatorPush;
use App\Models\LtsUser;
use App\Models\PlatformUser;
use Illuminate\Contracts\Events\ShouldHandleEventsAfterCommit;
use Illuminate\Notifications\DatabaseNotification;

class OperatorNotificationObserver implements ShouldHandleEventsAfterCommit
{
    public function created(DatabaseNotification $notification): void
    {
        if (! config('services.firebase.enabled')) {
            return;
        }

        $operator = $notification->notifiable;

        if (! $operator instanceof LtsUser && ! $operator instanceof PlatformUser) {
            return;
        }

        $operator->pushTokens()->where('is_active', true)->pluck('id')
            ->each(fn (string $tokenId): mixed => SendOperatorPush::dispatch((string) $notification->getKey(), $tokenId));
    }
}
