<?php

namespace App\Support;

use Illuminate\Support\Str;

final class EmailNormalizer
{
    public static function normalize(mixed $value): ?string
    {
        if ($value === null) {
            return null;
        }

        $email = Str::lower(trim((string) $value));

        return $email !== '' ? $email : null;
    }
}
