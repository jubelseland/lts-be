<?php

namespace App\Services;

use App\Enums\OneTimeCodePurpose;
use App\Exceptions\OneTimeCodeThrottledException;
use App\Notifications\OneTimeCodeNotification;
use App\Support\EmailNormalizer;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Notification;

/**
 * Proves an SSB applicant can read the contact email before the application is accepted.
 *
 * A correct code is exchanged for an encrypted proof that the form carries on submit, so the
 * applicant can take their time with the rest of the form without the code expiring.
 */
class TenantApplicationEmailVerification
{
    public const PROOF_LIFETIME_MINUTES = 120;

    private const PROOF_KIND = 'tenant_application_email';

    public function __construct(
        private readonly OneTimeCodeService $codes,
    ) {}

    /**
     * @throws OneTimeCodeThrottledException
     */
    public function sendCode(string $email): void
    {
        $email = EmailNormalizer::normalize($email) ?? '';
        $code = $this->codes->issue(OneTimeCodePurpose::TenantApplicationEmail, $email);

        Notification::route('mail', $email)
            ->notify(new OneTimeCodeNotification(OneTimeCodePurpose::TenantApplicationEmail, $code));
    }

    /**
     * Returns the proof for the form, or null when the code is wrong, expired, or already used.
     */
    public function verify(string $email, string $code): ?string
    {
        if (! $this->codes->consume(OneTimeCodePurpose::TenantApplicationEmail, $email, $code)) {
            return null;
        }

        return $this->proofFor($email);
    }

    public function proofFor(string $email): string
    {
        return Crypt::encryptString((string) json_encode([
            'kind' => self::PROOF_KIND,
            'email' => EmailNormalizer::normalize($email),
            'verified_at' => now()->getTimestamp(),
        ]));
    }

    public function isVerified(?string $proof, ?string $email): bool
    {
        $email = EmailNormalizer::normalize($email);

        if (blank($proof) || $email === null) {
            return false;
        }

        try {
            $payload = json_decode(Crypt::decryptString((string) $proof), true);
        } catch (DecryptException) {
            return false;
        }

        return is_array($payload)
            && ($payload['kind'] ?? null) === self::PROOF_KIND
            && is_string($payload['email'] ?? null)
            && hash_equals($payload['email'], $email)
            && is_int($payload['verified_at'] ?? null)
            && $payload['verified_at'] >= now()->subMinutes(self::PROOF_LIFETIME_MINUTES)->getTimestamp();
    }
}
