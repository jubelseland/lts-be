<?php

namespace App\Services;

use JsonException;

final class BtnCredentialFingerprint
{
    public function current(): string
    {
        $configKeys = [
            'base_url',
            'institution_code',
            'oauth_id',
            'api_key',
            'api_secret',
            'public_key_path',
            'private_key_path',
            'origin',
            'channel_id',
            'partner_service_id',
        ];
        $context = [];
        $apiSecret = config('btn.api_secret');

        foreach ($configKeys as $key) {
            $value = config("btn.{$key}");
            $context[$key] = is_string($value) ? $value : null;
        }

        $keyPath = app(BtnSigningKeyPath::class);
        $context['private_key_sha256'] = $keyPath->sha256($context['private_key_path']);
        $context['public_key_sha256'] = $keyPath->sha256($context['public_key_path']);
        unset($context['api_secret']);

        try {
            $canonicalContext = json_encode($context, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
        } catch (JsonException) {
            $canonicalContext = 'invalid-credential-context';
        }

        return hash_hmac('sha256', $canonicalContext, is_string($apiSecret) && $apiSecret !== '' ? $apiSecret : 'unconfigured');
    }
}
