<?php

namespace App\Services;

use App\DTOs\BtnSnapPreparedRequest;
use App\Exceptions\BtnSnapException;
use JsonException;

final class BtnSnapTransactionRequestFactory
{
    public function __construct(
        private readonly BtnSnapTransactionSigner $signer,
        private readonly BtnSnapTimestamp $timestamp,
        private readonly BtnSnapExternalIdGenerator $externalIdGenerator,
    ) {}

    /**
     * @param  array<string, mixed>  $payload
     */
    public function prepare(string $path, array $payload, string $accessToken, ?string $externalId = null): BtnSnapPreparedRequest
    {
        if (! str_starts_with($path, '/snap/v1/transfer-va/') || str_contains($path, '?') || str_contains($path, '#')) {
            throw new BtnSnapException('BTN transaction path is invalid.');
        }

        $apiKey = $this->requiredConfig('api_key');
        $clientSecret = $this->requiredConfig('api_secret');
        $origin = $this->requiredConfig('origin');
        $channelId = $this->requiredConfig('channel_id');

        if (! preg_match('/^\d{5}$/', $channelId) || $accessToken === '') {
            throw new BtnSnapException('BTN transaction authentication configuration is invalid.');
        }

        $payload = $this->omitNullPaymentCode($payload);

        try {
            $body = json_encode($payload, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
        } catch (JsonException) {
            throw new BtnSnapException('BTN transaction payload could not be serialized.');
        }

        $timestamp = $this->timestamp->now();
        $headers = [
            'Content-Type' => 'application/json',
            'X-TIMESTAMP' => $timestamp,
            'X-SIGNATURE' => $this->signer->sign('POST', $path, $accessToken, $body, $timestamp, $clientSecret),
            'X-PARTNER-ID' => $apiKey,
            'X-EXTERNAL-ID' => $externalId ?? $this->externalIdGenerator->generate(),
            'CHANNEL-ID' => $channelId,
            'Origin' => $origin,
            'Authorization' => 'Bearer ' . $accessToken,
        ];

        return new BtnSnapPreparedRequest('POST', $path, $body, $headers);
    }

    private function requiredConfig(string $key): string
    {
        $value = config('btn.' . $key);

        if (! is_string($value) || trim($value) === '') {
            throw new BtnSnapException('BTN HTTP configuration is incomplete.');
        }

        return $value;
    }

    /**
     * @param  array<string, mixed>  $payload
     * @return array<string, mixed>
     */
    private function omitNullPaymentCode(array $payload): array
    {
        $additionalInfo = $payload['additionalInfo'] ?? null;
        if (! is_array($additionalInfo) || ! array_key_exists('paymentCode', $additionalInfo)) {
            return $payload;
        }

        $paymentCode = $additionalInfo['paymentCode'];
        if ($paymentCode === null) {
            unset($additionalInfo['paymentCode']);
            $payload['additionalInfo'] = $additionalInfo;

            return $payload;
        }

        if (! is_string($paymentCode) || mb_strlen($paymentCode, 'UTF-8') > 11) {
            throw new BtnSnapException('BTN paymentCode must be a string of no more than 11 characters.');
        }

        return $payload;
    }
}
