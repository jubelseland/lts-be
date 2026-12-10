<?php

namespace App\Services;

use App\Contracts\BtnInboundPaymentAuthenticator;
use App\DTOs\BtnCredentialMetadata;
use App\DTOs\VerifiedBtnPaymentNotification;
use App\Enums\DeploymentMode;
use DateTimeImmutable;
use Illuminate\Http\Request;
use JsonException;
use RuntimeException;
use stdClass;
use Throwable;

final class BtnHmacInboundPaymentAuthenticator implements BtnInboundPaymentAuthenticator
{
    private const TIMESTAMP_TOLERANCE_SECONDS = 120;

    public function __construct(private readonly DeploymentModePolicy $deploymentModePolicy) {}

    public function authenticate(Request $request): VerifiedBtnPaymentNotification
    {
        $partnerId = $request->header('X-PARTNER-ID');
        $timestamp = $request->header('X-TIMESTAMP');
        $signature = $request->header('X-SIGNATURE');
        $apiKey = config('btn.api_key');
        $apiSecret = config('btn.api_secret');

        if (! $request->isJson()
            || ! is_string($partnerId)
            || ! is_string($timestamp)
            || ! is_string($signature)
            || ! is_string($apiKey)
            || ! is_string($apiSecret)
            || $apiKey === ''
            || $apiSecret === ''
            || ! hash_equals($apiKey, $partnerId)
            || ! $this->timestampIsFresh($timestamp)) {
            throw new RuntimeException('BTN inbound payment authentication failed.');
        }

        try {
            $decodedPayload = json_decode($request->getContent(), flags: JSON_THROW_ON_ERROR);
            if (! $decodedPayload instanceof stdClass) {
                throw new JsonException('BTN callback body must be a JSON object.');
            }

            $canonicalBody = json_encode(
                $decodedPayload,
                JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_PRESERVE_ZERO_FRACTION | JSON_THROW_ON_ERROR,
            );
            $payload = json_decode($canonicalBody, true, flags: JSON_THROW_ON_ERROR);
        } catch (JsonException $exception) {
            throw new RuntimeException('BTN inbound payment authentication failed.', previous: $exception);
        }

        $bodyHash = hash('sha256', $request->getContent());
        $stringToSign = strtoupper($request->method()) . ':' . $request->getPathInfo() . ':' . $bodyHash . ':' . $timestamp;
        $expectedSignature = base64_encode(hash_hmac('sha512', $stringToSign, $apiSecret, true));
        $providedSignature = base64_decode($signature, true);
        $expectedSignatureBytes = base64_decode($expectedSignature, true);

        if (! is_string($providedSignature)
            || ! is_string($expectedSignatureBytes)
            || ! hash_equals($expectedSignatureBytes, $providedSignature)) {
            throw new RuntimeException('BTN inbound payment authentication failed.');
        }

        $mode = $this->deploymentModePolicy->currentMode();
        if (! $mode instanceof DeploymentMode) {
            throw new RuntimeException('BTN inbound payment authentication failed.');
        }

        $merchant = BtnCredentialMetadata::forMode($mode);

        return VerifiedBtnPaymentNotification::fromAuthenticatedCallback(
            payload: $payload,
            merchantOwnerType: $merchant->ownerType->value,
            merchantOwnerKey: $merchant->ownerKey,
        );
    }

    private function timestampIsFresh(string $timestamp): bool
    {
        $parsed = DateTimeImmutable::createFromFormat('!Y-m-d\TH:i:sP', $timestamp);
        $errors = DateTimeImmutable::getLastErrors();

        if ($parsed === false || ($errors !== false && ($errors['warning_count'] > 0 || $errors['error_count'] > 0))) {
            return false;
        }

        try {
            return abs(now()->getTimestamp() - $parsed->getTimestamp()) <= self::TIMESTAMP_TOLERANCE_SECONDS;
        } catch (Throwable) {
            return false;
        }
    }
}
