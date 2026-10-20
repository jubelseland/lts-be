<?php

namespace App\Services;

use App\Exceptions\BtnSnapException;
use OpenSSLAsymmetricKey;

final class BtnSnapTokenSigner
{
    public function sign(string $oauthId, string $timestamp): string
    {
        $path = app(BtnSigningKeyPath::class)->resolve(config('btn.private_key_path'));

        if (! is_string($path) || $path === '' || ! is_file($path) || ! is_readable($path)) {
            throw new BtnSnapException('BTN token signing is not configured.');
        }

        $contents = @file_get_contents($path);
        $privateKey = is_string($contents) ? @openssl_pkey_get_private($contents) : false;

        if (! $privateKey instanceof OpenSSLAsymmetricKey) {
            throw new BtnSnapException('BTN token signing key is unavailable or invalid.');
        }

        $keyDetails = @openssl_pkey_get_details($privateKey);

        if (! is_array($keyDetails)
            || ($keyDetails['type'] ?? null) !== OPENSSL_KEYTYPE_RSA
            || ($keyDetails['bits'] ?? null) !== 2048) {
            throw new BtnSnapException('BTN token signing key must be a 2048-bit RSA key.');
        }

        $signature = '';
        $signed = @openssl_sign($oauthId . '|' . $timestamp, $signature, $privateKey, OPENSSL_ALGO_SHA256);

        if (! $signed) {
            throw new BtnSnapException('BTN token signature could not be created.');
        }

        return base64_encode($signature);
    }
}
