<?php

namespace App\Services;

use App\DTOs\BtnSnapTokenResult;
use App\Exceptions\BtnSnapTokenException;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\RequestException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Throwable;

final class BtnSnapTokenClient
{
    private const SUCCESS_CODE = '2007300';

    public function __construct(
        private readonly BtnSnapTokenSigner $signer,
        private readonly BtnSnapTimestamp $timestamp,
        private readonly BtnCredentialFingerprint $credentialFingerprint,
    ) {}

    public function getAccessToken(bool $forceRefresh = false): BtnSnapTokenResult
    {
        $oauthId = $this->requiredConfig('oauth_id');
        $baseUrl = $this->requiredConfig('base_url');
        $credentialFingerprint = $this->credentialFingerprint->current();
        $cacheKey = 'btn:snap:access-token:' . $credentialFingerprint;

        if (! $forceRefresh) {
            try {
                $cached = Cache::get($cacheKey);
                if (is_string($cached)) {
                    $token = Crypt::decryptString($cached);
                    $decoded = json_decode($token, true, flags: JSON_THROW_ON_ERROR);
                    if (is_array($decoded) && isset($decoded['access_token'], $decoded['token_type'], $decoded['expires_in'])) {
                        Log::info('BTN SNAP access token cache hit.', ['force_refresh' => false]);

                        return new BtnSnapTokenResult(
                            (string) $decoded['access_token'],
                            (string) $decoded['token_type'],
                            (int) $decoded['expires_in'],
                            self::SUCCESS_CODE,
                            'Successful',
                            200,
                        );
                    }
                }
            } catch (Throwable) {
                Cache::forget($cacheKey);
            }
        }

        Log::info('BTN SNAP access token cache miss; requesting token.', ['force_refresh' => $forceRefresh]);

        return $this->requestToken($cacheKey, $oauthId, $baseUrl);
    }

    private function requestToken(string $cacheKey, string $oauthId, string $baseUrl): BtnSnapTokenResult
    {
        $origin = $this->requiredConfig('origin');
        $timestamp = $this->timestamp->now();
        $body = '{"grantType":"client_credentials","additionalInfo":{}}';
        $signature = $this->signer->sign($oauthId, $timestamp);
        $baseParts = parse_url($baseUrl);
        $basePath = is_array($baseParts) ? rtrim((string) ($baseParts['path'] ?? ''), '/') : '';

        if (! in_array($basePath, ['', '/snap/v1'], true)) {
            throw new BtnSnapTokenException('BTN base URL path is not supported.');
        }

        $url = rtrim($baseUrl, '/') . ($basePath === '/snap/v1' ? '/access-token/b2b' : '/snap/v1/access-token/b2b');

        Log::info('BTN SNAP access token request sending.');

        try {
            $response = Http::withOptions(['allow_redirects' => false])
                ->timeout((int) config('btn.timeout', 15))
                ->connectTimeout((int) config('btn.connect_timeout', 5))
                ->withHeaders([
                    'Content-Type' => 'application/json',
                    'X-TIMESTAMP' => $timestamp,
                    'X-CLIENT-KEY' => $oauthId,
                    'X-SIGNATURE' => $signature,
                    'Origin' => $origin,
                ])
                ->withBody($body, 'application/json')
                ->post($url);
        } catch (ConnectionException | RequestException $exception) {
            Log::warning('BTN SNAP token transport failed.', [
                'exception_type' => $exception::class,
                'exception_message' => $exception->getMessage(),
            ]);

            throw new BtnSnapTokenException('BTN token request could not be completed.');
        }

        $payload = $response->json();
        $payload = is_array($payload) ? $payload : [];
        $responseCode = isset($payload['responseCode']) && is_scalar($payload['responseCode'])
            ? (string) $payload['responseCode']
            : null;
        if ($responseCode !== null && ! preg_match('/^\d{7}$/', $responseCode)) {
            $responseCode = null;
        }
        $responseMessage = $this->sanitizeMessage($payload['responseMessage'] ?? null, [
            config('btn.oauth_id'),
            config('btn.api_key'),
            config('btn.api_secret'),
            config('btn.private_key_path'),
            $payload['accessToken'] ?? null,
        ]);

        Log::info('BTN SNAP token response received.', [
            'http_status' => $response->status(),
            'response_code' => $responseCode,
        ]);

        if (! $response->successful() || $responseCode !== self::SUCCESS_CODE) {
            throw new BtnSnapTokenException(
                'BTN token authentication was rejected.',
                $response->status(),
                $responseCode,
                $responseMessage,
            );
        }

        $accessToken = $payload['accessToken'] ?? null;
        $tokenType = $payload['tokenType'] ?? null;
        $expiresIn = $payload['expiresIn'] ?? null;

        if (! is_string($accessToken) || $accessToken === '' || ! is_string($tokenType) || strcasecmp($tokenType, 'Bearer') !== 0 || ! is_numeric($expiresIn) || (int) $expiresIn < 1) {
            throw new BtnSnapTokenException('BTN token response did not contain valid token metadata.', $response->status(), $responseCode, $responseMessage);
        }

        $result = new BtnSnapTokenResult($accessToken, $tokenType, (int) $expiresIn, $responseCode, $responseMessage, $response->status());
        $cacheSeconds = max(1, $result->expiresIn - (int) config('btn.token_cache_safety_margin', 30));

        try {
            $cachePayload = json_encode([
                'access_token' => $accessToken,
                'token_type' => $tokenType,
                'expires_in' => $result->expiresIn,
            ], JSON_THROW_ON_ERROR);
            Cache::put($cacheKey, Crypt::encryptString($cachePayload), now()->addSeconds($cacheSeconds));
        } catch (Throwable) {
            Log::warning('BTN SNAP token cache could not be written.');
        }

        return $result;
    }

    private function requiredConfig(string $key): string
    {
        $value = config('btn.' . $key);

        if (! is_string($value) || trim($value) === '') {
            throw new BtnSnapTokenException('BTN HTTP configuration is incomplete.');
        }

        return $value;
    }

    /**
     * @param  array<mixed>  $sensitiveValues
     */
    private function sanitizeMessage(mixed $message, array $sensitiveValues): ?string
    {
        if (! is_string($message)) {
            return null;
        }

        foreach ($sensitiveValues as $sensitiveValue) {
            if (is_string($sensitiveValue) && $sensitiveValue !== '') {
                $message = str_ireplace($sensitiveValue, '[redacted]', $message);
            }
        }

        $message = preg_replace('/[^\pL\pN .,_:\/-]/u', '', $message) ?? '';

        return mb_substr(trim($message), 0, 120) ?: null;
    }
}
