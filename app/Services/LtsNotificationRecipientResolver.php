<?php

namespace App\Services;

use App\Models\LtsUser;
use Illuminate\Support\Collection;

class LtsNotificationRecipientResolver
{
    /** @return Collection<int, LtsUser> */
    public function forPermission(string $permission, ?string $exceptUserId = null): Collection
    {
        $recipients = collect();

        LtsUser::query()
            ->where('is_active', true)
            ->with('roles.permissions')
            ->orderBy('id')
            ->chunkById(100, function (Collection $users) use (&$recipients, $permission, $exceptUserId): void {
                foreach ($users as $user) {
                    if ($user->getKey() === $exceptUserId || ! $user->hasPermission($permission)) {
                        continue;
                    }

                    $recipients->push($user);
                }
            });

        return $recipients;
    }
}
