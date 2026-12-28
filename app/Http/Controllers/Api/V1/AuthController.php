<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\ForgotPasswordRequest;
use App\Http\Requests\Api\V1\LoginRequest;
use App\Http\Requests\Api\V1\ResetPasswordRequest;
use App\Http\Resources\AuthSessionResource;
use App\Http\Traits\ApiResponse;
use App\Models\User;
use App\Services\AuthService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class AuthController extends Controller
{
    use ApiResponse;

    public function __construct(
        private AuthService $authService,
    ) {}

    public function login(LoginRequest $request): JsonResponse
    {
        /** @var array{login: string, password: string} $credentials */
        $credentials = $request->validated();
        $result = $this->authService->login($credentials);

        return $this->success(
            data: (new AuthSessionResource(
                $result['user'],
                $result['token'],
            ))->resolve(),
            message: 'Login berhasil',
        );
    }

    public function forgotPassword(ForgotPasswordRequest $request): JsonResponse
    {
        $this->authService->sendPasswordResetCode(
            $request->string('email')->toString(),
        );

        return $this->success(
            data: null,
            message: 'Jika email terdaftar, kode verifikasi telah dikirim ke email tersebut',
        );
    }

    public function resetPassword(ResetPasswordRequest $request): JsonResponse
    {
        /** @var array{email: string, otp: string, password: string} $credentials */
        $credentials = $request->safe()->only(['email', 'otp', 'password']);
        $this->authService->resetPassword($credentials);

        return $this->success(
            data: null,
            message: 'Password berhasil direset',
        );
    }

    public function logout(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $this->authService->logout($user, $request->bearerToken());

        return $this->success(data: null, message: 'Logout berhasil');
    }

    public function me(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $result = $this->authService->me($user);

        return $this->success(
            data: (new AuthSessionResource($result['user']))->resolve(),
            message: 'Profil berhasil diambil',
        );
    }
}
