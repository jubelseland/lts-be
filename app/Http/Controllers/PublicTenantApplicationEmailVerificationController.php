<?php

namespace App\Http\Controllers;

use App\Exceptions\OneTimeCodeThrottledException;
use App\Http\Requests\SendTenantApplicationEmailCodeRequest;
use App\Http\Requests\VerifyTenantApplicationEmailCodeRequest;
use App\Services\OneTimeCodeService;
use App\Services\TenantApplicationEmailVerification;
use Illuminate\Http\JsonResponse;

/**
 * Lets the public SSB application form prove the contact email before submitting.
 */
class PublicTenantApplicationEmailVerificationController extends Controller
{
    public function send(SendTenantApplicationEmailCodeRequest $request, TenantApplicationEmailVerification $verification): JsonResponse
    {
        $email = (string) $request->validated('email');

        try {
            $verification->sendCode($email);
        } catch (OneTimeCodeThrottledException $exception) {
            return response()->json([
                'message' => $exception->userMessage(),
                'retry_after' => $exception->retryAfterSeconds,
            ], 429)->header('Cache-Control', 'no-store, private');
        }

        return response()->json([
            'message' => "Kode verifikasi dikirim ke {$email}. Periksa juga folder spam.",
            'retry_after' => OneTimeCodeService::RESEND_COOLDOWN_SECONDS,
        ])->header('Cache-Control', 'no-store, private');
    }

    public function verify(VerifyTenantApplicationEmailCodeRequest $request, TenantApplicationEmailVerification $verification): JsonResponse
    {
        $proof = $verification->verify((string) $request->validated('email'), (string) $request->validated('otp'));

        if ($proof === null) {
            return response()->json([
                'message' => 'Kode salah atau sudah kedaluwarsa. Minta kode baru bila perlu.',
                'errors' => ['otp' => ['Kode salah atau sudah kedaluwarsa. Minta kode baru bila perlu.']],
            ], 422)->header('Cache-Control', 'no-store, private');
        }

        return response()->json([
            'message' => 'Email terverifikasi.',
            'token' => $proof,
        ])->header('Cache-Control', 'no-store, private');
    }
}
