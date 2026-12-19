<?php

namespace App\Listeners;

use App\Http\Controllers\FilamentPushTokenController;
use App\Http\Controllers\OperatorPushTokenController;
use App\Models\LtsUser;
use App\Models\PlatformUser;
use App\Models\User;
use App\Models\UserPushToken;
use Illuminate\Auth\Events\Logout;

/**
 * Whatever way the user signs out, this browser stops receiving that user's dashboard pushes.
 *
 * Other devices of the same user keep theirs, and an expired session is left alone so a closed tab still gets pushes.
 */
class ReleaseFilamentPushOnLogout
{
    public function handle(Logout $event): void
    {
        if (! request()->hasSession()) {
            return;
        }

        if ($event->user instanceof User) {
            $this->releaseTenantUser($event->user);

            return;
        }

        if ($event->user instanceof LtsUser || $event->user instanceof PlatformUser) {
            $this->releaseOperator($event->user);
        }
    }

    private function releaseTenantUser(User $user): void
    {
        $firebaseInstallationId = request()->session()->pull(FilamentPushTokenController::SESSION_KEY);

        if (! is_string($firebaseInstallationId) || $firebaseInstallationId === '') {
            return;
        }

        UserPushToken::query()
            ->where('tenant_id', $user->tenant_id)
            ->where('user_id', $user->getKey())
            ->where('client_type', UserPushToken::CLIENT_FILAMENT)
            ->where('firebase_installation_id', $firebaseInstallationId)
            ->update(['is_active' => false]);
    }

    private function releaseOperator(LtsUser | PlatformUser $operator): void
    {
        $firebaseInstallationId = request()->session()->pull(OperatorPushTokenController::SESSION_KEY);

        if (! is_string($firebaseInstallationId) || $firebaseInstallationId === '') {
            return;
        }

        $operator->pushTokens()->where('firebase_installation_id', $firebaseInstallationId)->update(['is_active' => false]);
    }
}
