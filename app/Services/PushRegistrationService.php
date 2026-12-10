<?php

namespace App\Services;

use App\Models\User;
use App\Models\UserPushToken;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use InvalidArgumentException;

class PushRegistrationService
{
    public function register(User $user, string $token, string $platform, string $clientType): UserPushToken
    {
        return $this->registerIdentifier($user, $platform, $clientType, token: $token);
    }

    public function registerFirebaseInstallation(User $user, string $firebaseInstallationId, string $platform, string $clientType): UserPushToken
    {
        return $this->registerIdentifier(
            $user,
            $platform,
            $clientType,
            firebaseInstallationId: $firebaseInstallationId,
        );
    }

    private function registerIdentifier(
        User $user,
        string $platform,
        string $clientType,
        ?string $token = null,
        ?string $firebaseInstallationId = null,
    ): UserPushToken {
        if (! in_array($clientType, [UserPushToken::CLIENT_FILAMENT, UserPushToken::CLIENT_PWA], true)) {
            throw new InvalidArgumentException('Jenis client push tidak valid.');
        }

        if (($token === null) === ($firebaseInstallationId === null)) {
            throw new InvalidArgumentException('Tepat satu identifier push harus diberikan.');
        }

        return DB::transaction(function () use ($user, $platform, $clientType, $token, $firebaseInstallationId): UserPushToken {
            $registration = UserPushToken::query()
                ->when($token !== null, fn (Builder $query): Builder => $query->where('token', $token))
                ->when($firebaseInstallationId !== null, fn (Builder $query): Builder => $query->where('firebase_installation_id', $firebaseInstallationId))
                ->first() ?? new UserPushToken;
            $registration->forceFill([
                'tenant_id' => $user->tenant_id,
                'user_id' => $user->getKey(),
                'token' => $token,
                'firebase_installation_id' => $firebaseInstallationId,
                'platform' => $platform,
                'client_type' => $clientType,
                'is_active' => true,
                'last_used_at' => now(),
                'last_error_code' => null,
            ])->save();

            return $registration->refresh();
        });
    }

    public function deactivate(User $user, string $registrationId, ?string $clientType = null): void
    {
        $registration = $this->registrationQuery($user, $clientType)
            ->whereKey($registrationId)
            ->first();

        $this->deactivateRegistration($registration);
    }

    public function deactivateByToken(User $user, string $token, string $clientType): void
    {
        $registration = $this->registrationQuery($user, $clientType)
            ->where('token', $token)
            ->first();

        $this->deactivateRegistration($registration);
    }

    public function deactivateByIdentifier(User $user, string $identifier, string $clientType): void
    {
        $registration = $this->registrationQuery($user, $clientType)
            ->where(function (Builder $query) use ($identifier): void {
                $query->where('firebase_installation_id', $identifier)
                    ->orWhere('token', $identifier);

                if (Str::isUuid($identifier)) {
                    $query->orWhere('id', $identifier);
                }
            })
            ->first();

        $this->deactivateRegistration($registration);
    }

    public function requiresFirebaseRefresh(User $user, string $firebaseInstallationId, string $clientType): bool
    {
        return $this->registrationQuery($user, $clientType)
            ->where('firebase_installation_id', $firebaseInstallationId)
            ->where('is_active', false)
            ->where('last_error_code', 'NotFound')
            ->exists();
    }

    private function registrationQuery(User $user, ?string $clientType = null): Builder
    {
        $query = UserPushToken::query()
            ->where('tenant_id', $user->tenant_id)
            ->where('user_id', $user->getKey());

        if ($clientType !== null) {
            $query->where('client_type', $clientType);
        }

        return $query;
    }

    private function deactivateRegistration(?UserPushToken $registration): void
    {
        if ($registration === null) {
            abort(404, 'Push token tidak ditemukan');
        }

        $registration->update(['is_active' => false]);
    }
}
