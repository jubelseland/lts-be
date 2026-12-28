<?php

namespace App\Services;

use App\Exceptions\ApiException;
use App\Exceptions\OneTimeCodeThrottledException;
use App\Identity\ApiAccess;
use App\Models\User;
use App\Repositories\Contracts\UserRepositoryInterface;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;
use Laravel\Sanctum\PersonalAccessToken;

class AuthService
{
    public function __construct(
        private UserRepositoryInterface $users,
        private PasswordRecoveryService $passwordRecovery,
    ) {}

    /**
     * @param  array{login: string, password: string}  $credentials
     * @return array{token: string, user: User}
     */
    public function login(array $credentials): array
    {
        $user = $this->users->findByLogin($credentials['login']);

        if ($user === null || ! Hash::check($credentials['password'], $user->password)) {
            throw ValidationException::withMessages([
                'login' => ['Email, NISN, atau password salah'],
            ]);
        }

        $this->assertMayLogin($user);

        return $this->issueApiToken($user);
    }

    public function assertMayLogin(User $user): void
    {
        if (! $user->is_active) {
            throw new ApiException(
                errorCode: 'FORBIDDEN_ROLE',
                message: 'Akun belum aktif. Hubungi akademi untuk informasi status pendaftaran.',
                status: 403,
            );
        }

        if ($user->tenant_id === null) {
            throw new ApiException(
                errorCode: 'FORBIDDEN_ROLE',
                message: 'Akun belum terhubung ke SSB',
                status: 403,
            );
        }

        $user->loadMissing('student');
        ApiAccess::assert($user, true);
    }

    /** @return array{user: User} */
    public function me(User $user): array
    {
        $user = $this->users->loadAuthContext($user);

        return [
            'user' => $user,
        ];
    }

    public function logout(User $user, ?string $bearerToken = null): void
    {
        $tokenId = $this->tokenIdFromBearer($user, $bearerToken);

        if ($tokenId !== null) {
            $user->tokens()->whereKey($tokenId)->delete();
        }
    }

    /**
     * Emails a reset code when the address belongs to an SSB account. The response never says which.
     */
    public function sendPasswordResetCode(string $email): void
    {
        try {
            $this->passwordRecovery->sendCode($email, PasswordRecoveryService::API_ACCOUNTS);
        } catch (OneTimeCodeThrottledException $exception) {
            throw new ApiException(
                errorCode: 'RATE_LIMITED',
                message: $exception->userMessage(),
                status: 429,
                errors: ['retry_after_seconds' => $exception->retryAfterSeconds],
            );
        }
    }

    /**
     * @param  array{email: string, otp: string, password: string}  $credentials
     */
    public function resetPassword(array $credentials): void
    {
        $reset = $this->passwordRecovery->reset(
            $credentials['email'],
            $credentials['otp'],
            $credentials['password'],
            PasswordRecoveryService::API_ACCOUNTS,
        );

        if (! $reset) {
            throw new ApiException(
                errorCode: 'VALIDATION_ERROR',
                message: 'Kode verifikasi salah atau sudah kedaluwarsa. Minta kode baru bila perlu.',
                status: 422,
            );
        }
    }

    private function tokenIdFromBearer(User $user, ?string $bearerToken): ?string
    {
        if (! is_string($bearerToken) || $bearerToken === '') {
            return null;
        }

        $accessToken = PersonalAccessToken::findToken($bearerToken);

        if ($accessToken === null || (string) $accessToken->tokenable_id !== (string) $user->id) {
            return null;
        }

        return (string) $accessToken->id;
    }

    /** @return array{token: string, user: User} */
    private function issueApiToken(User $user): array
    {
        ApiAccess::assert($user, true);

        $newToken = $user->createToken('api-token');
        $user = $this->users->update($user, ['last_login_at' => now()]);
        $user = $this->users->loadAuthContext($user);

        return [
            'token' => $newToken->plainTextToken,
            'user' => $user,
        ];
    }
}
