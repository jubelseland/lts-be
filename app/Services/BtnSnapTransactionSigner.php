<?php

namespace App\Services;

final class BtnSnapTransactionSigner
{
    public function sign(string $method, string $path, string $accessToken, string $body, string $timestamp, string $clientSecret): string
    {
        $bodyHash = hash('sha256', $body);
        $stringToSign = strtoupper($method) . ':' . $path . ':' . $accessToken . ':' . $bodyHash . ':' . $timestamp;

        return base64_encode(hash_hmac('sha512', $stringToSign, $clientSecret, true));
    }
}
