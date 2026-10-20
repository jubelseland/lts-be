<?php

namespace App\Support;

use Illuminate\Contracts\Cache\Repository;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Cache;
use ParagonIE\ConstantTime\Base64UrlSafe;
use Throwable;

final class PasskeyCeremonyStore
{
    public function putRegistrationOptions(string $userId, string $options): void
    {
        $challenge = $this->challengeFromOptions($options);

        if ($challenge === null) {
            return;
        }

        $this->cache()->put(
            $this->registrationKey($userId, $challenge),
            $options,
            now()->addMinutes($this->ttl()),
        );
    }

    public function pullRegistrationOptions(string $userId, string $credential): ?string
    {
        $challenge = $this->challengeFromCredential($credential);

        if ($challenge === null) {
            return null;
        }

        $options = $this->cache()->pull($this->registrationKey($userId, $challenge));

        return is_string($options) ? $options : null;
    }

    public function putAuthenticationOptions(string $options): void
    {
        $challenge = $this->challengeFromOptions($options);

        if ($challenge === null) {
            return;
        }

        $this->cache()->put(
            $this->authenticationKey($challenge),
            $options,
            now()->addMinutes($this->ttl()),
        );
    }

    public function pullAuthenticationOptions(string $credential): ?string
    {
        $challenge = $this->challengeFromCredential($credential);

        if ($challenge !== null) {
            $options = $this->cache()->pull($this->authenticationKey($challenge));

            return is_string($options) ? $options : null;
        }

        return null;
    }

    private function challengeFromOptions(string $options): ?string
    {
        try {
            $payload = json_decode($options, true, flags: JSON_THROW_ON_ERROR);
            $challenge = Arr::get($payload, 'challenge');

            return is_string($challenge) && $challenge !== '' ? $challenge : null;
        } catch (Throwable) {
            return null;
        }
    }

    private function registrationKey(string $userId, string $challenge): string
    {
        return 'passkeys:registration:' . $userId . ':' . hash('sha256', $challenge);
    }

    private function authenticationKey(string $challenge): string
    {
        return 'passkeys:authentication:' . hash('sha256', $challenge);
    }

    private function ttl(): int
    {
        return max(1, (int) config('passkeys.ceremony_ttl', 5));
    }

    private function cache(): Repository
    {
        return Cache::store('file');
    }

    private function challengeFromCredential(string $credential): ?string
    {
        try {
            $payload = json_decode($credential, true, flags: JSON_THROW_ON_ERROR);
            $clientDataJson = Arr::get($payload, 'response.clientDataJSON');

            if (! is_string($clientDataJson)) {
                return null;
            }

            $clientData = json_decode(
                Base64UrlSafe::decodeNoPadding($clientDataJson),
                true,
                flags: JSON_THROW_ON_ERROR,
            );
            $challenge = Arr::get($clientData, 'challenge');

            return is_string($challenge) && $challenge !== '' ? $challenge : null;
        } catch (Throwable) {
            return null;
        }
    }
}
