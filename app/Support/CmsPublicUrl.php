<?php

namespace App\Support;

class CmsPublicUrl
{
    public function safeHref(?string $value): ?string
    {
        if (! is_string($value) || $value === '' || preg_match('/[\x00-\x20\\\\]/', $value) === 1) {
            return null;
        }

        if (str_starts_with($value, '/') && ! str_starts_with($value, '//')) {
            return $value;
        }

        $parts = parse_url($value);

        if (! is_array($parts)
            || ! in_array(strtolower($parts['scheme'] ?? ''), ['http', 'https'], true)
            || blank($parts['host'] ?? null)
            || isset($parts['user'])
            || isset($parts['pass'])) {
            return null;
        }

        return $value;
    }
}
