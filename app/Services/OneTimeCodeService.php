<?php

namespace App\Services;

use App\Enums\OneTimeCodePurpose;
use App\Exceptions\OneTimeCodeThrottledException;
use App\Models\EmailOneTimeCode;
use App\Support\EmailNormalizer;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

/**
 * Issues and checks six-digit codes sent by email. A code lasts ten minutes, works once,
 * and stops working after five wrong guesses; asking for a new one cancels the previous one.
 */
class OneTimeCodeService
{
    public const LIFETIME_MINUTES = 10;

    public const MAX_FAILED_ATTEMPTS = 5;

    public const RESEND_COOLDOWN_SECONDS = 60;

    public const MAX_CODES_PER_HOUR = 5;

    /**
     * Returns the new code in plain text so the caller can email it.
     *
     * @throws OneTimeCodeThrottledException
     */
    public function issue(OneTimeCodePurpose $purpose, string $email): string
    {
        $email = EmailNormalizer::normalize($email) ?? '';

        return DB::transaction(function () use ($purpose, $email): string {
            $recentCodes = EmailOneTimeCode::query()
                ->for($purpose, $email)
                ->where('created_at', '>', now()->subHour())
                ->orderByDesc('created_at')
                ->lockForUpdate()
                ->get(['id', 'created_at']);

            $latestSentAt = $recentCodes->first()?->created_at;
            $oldestSentAt = $recentCodes->last()?->created_at;

            if ($latestSentAt !== null) {
                $resendAt = $latestSentAt->copy()->addSeconds(self::RESEND_COOLDOWN_SECONDS);

                if ($resendAt->isFuture()) {
                    throw new OneTimeCodeThrottledException(max(1, (int) ceil(now()->diffInSeconds($resendAt))));
                }
            }

            if ($oldestSentAt !== null && $recentCodes->count() >= self::MAX_CODES_PER_HOUR) {
                $freedAt = $oldestSentAt->copy()->addHour();

                throw new OneTimeCodeThrottledException(max(1, (int) ceil(now()->diffInSeconds($freedAt))));
            }

            EmailOneTimeCode::query()
                ->for($purpose, $email)
                ->usable()
                ->update(['expires_at' => now()]);

            $code = str_pad((string) random_int(0, 999_999), 6, '0', STR_PAD_LEFT);

            EmailOneTimeCode::query()->create([
                'purpose' => $purpose,
                'email' => $email,
                'code_hash' => Hash::make($code),
                'failed_attempts' => 0,
                'expires_at' => now()->addMinutes(self::LIFETIME_MINUTES),
            ]);

            return $code;
        });
    }

    /**
     * Marks the code as used and returns true when it matches the newest usable code for the address.
     */
    public function consume(OneTimeCodePurpose $purpose, string $email, string $code): bool
    {
        $email = EmailNormalizer::normalize($email) ?? '';
        $code = trim($code);

        if ($email === '' || preg_match('/^\d{6}$/', $code) !== 1) {
            return false;
        }

        return DB::transaction(function () use ($purpose, $email, $code): bool {
            $record = EmailOneTimeCode::query()
                ->for($purpose, $email)
                ->usable()
                ->where('failed_attempts', '<', self::MAX_FAILED_ATTEMPTS)
                ->orderByDesc('created_at')
                ->lockForUpdate()
                ->first();

            if ($record === null) {
                return false;
            }

            if (! Hash::check($code, $record->code_hash)) {
                $record->increment('failed_attempts');

                return false;
            }

            $record->forceFill(['consumed_at' => now()])->save();

            return true;
        });
    }
}
