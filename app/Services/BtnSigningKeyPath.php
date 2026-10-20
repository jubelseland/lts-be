<?php

namespace App\Services;

use OpenSSLAsymmetricKey;

final class BtnSigningKeyPath
{
    public function resolve(mixed $configuredPath): ?string
    {
        if (! is_string($configuredPath) || trim($configuredPath) === '') {
            return null;
        }

        if (preg_match('/^(?:[A-Za-z]:[\\\\\/]|\\\\\\\\|\/)/', $configuredPath) === 1) {
            return $configuredPath;
        }

        return base_path($configuredPath);
    }

    public function isReadable(mixed $configuredPath): bool
    {
        $path = $this->resolve($configuredPath);

        return $path !== null && is_file($path) && is_readable($path);
    }

    public function isUsablePrivateRsaKey(mixed $configuredPath): bool
    {
        $path = $this->resolve($configuredPath);
        $contents = $path !== null && is_file($path) && is_readable($path) ? @file_get_contents($path) : false;
        $key = is_string($contents) && function_exists('openssl_pkey_get_private')
            ? @openssl_pkey_get_private($contents)
            : false;
        $details = $key instanceof OpenSSLAsymmetricKey ? @openssl_pkey_get_details($key) : false;

        return is_array($details)
            && ($details['type'] ?? null) === OPENSSL_KEYTYPE_RSA
            && ($details['bits'] ?? null) === 2048;
    }

    public function isUsablePublicKey(mixed $configuredPath): bool
    {
        $path = $this->resolve($configuredPath);
        $contents = $path !== null && is_file($path) && is_readable($path) ? @file_get_contents($path) : false;
        $key = is_string($contents) && function_exists('openssl_pkey_get_public')
            ? @openssl_pkey_get_public($contents)
            : false;
        $details = $key instanceof OpenSSLAsymmetricKey ? @openssl_pkey_get_details($key) : false;

        return is_array($details)
            && ($details['type'] ?? null) === OPENSSL_KEYTYPE_RSA
            && ($details['bits'] ?? null) === 2048;
    }

    public function sha256(mixed $configuredPath): string
    {
        $path = $this->resolve($configuredPath);
        $hash = $path !== null && is_readable($path) ? hash_file('sha256', $path) : false;

        return is_string($hash) ? $hash : 'unavailable';
    }
}
