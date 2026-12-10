<?php

namespace App\Services;

use App\Exceptions\ApiException;
use App\Identity\ApiAccess;
use App\Models\User;
use App\Repositories\Contracts\UserRepositoryInterface;
use App\Support\EmailNormalizer;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Password;
use Illuminate\Validation\ValidationException;
use Laravel\Sanctum\PersonalAccessToken;

class AuthService
{
    public function __construct(
        private UserRepositoryInterface $users,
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

    /** @return array{token: string, user: User} */
    public function loginWithPasskey(User $user): array
    {
        $this->assertMayLogin($user);

        return $this->issueApiToken($user);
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

    public function sendPasswordResetLink(string $email): ?string
    {
        $email = EmailNormalizer::normalize($email) ?? '';
        $resetToken = null;
        $status = Password::broker()->sendResetLink(
            ['email' => $email],
            function (User $user, string $token) use (&$resetToken): string {
                $resetToken = $token;

                return Password::RESET_LINK_SENT;
            },
        );

        if ($status === Password::RESET_THROTTLED) {
            throw new ApiException(
                errorCode: 'RATE_LIMITED',
                message: 'Permintaan reset password terlalu sering',
                status: 429,
            );
        }

        return $resetToken;
    }

    /**
     * @param  array<string, mixed>  $credentials
     */
    public function resetPassword(array $credentials): void
    {
        $credentials['email'] = EmailNormalizer::normalize($credentials['email'] ?? null) ?? '';
        $status = Password::broker()->reset(
            $credentials,
            function (User $user, string $password): void {
                $user->forceFill([
                    'password' => Hash::make($password),
                ])->save();

                $user->tokens()->delete();
            },
        );

        if ($status !== Password::PASSWORD_RESET) {
            throw new ApiException(
                errorCode: 'VALIDATION_ERROR',
                message: 'Token reset password tidak valid atau sudah kedaluwarsa',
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
