<?php

namespace App\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Support\Str;

class SafeCmsUrl implements ValidationRule
{
    public function __construct(private readonly bool $allowRelative = false) {}

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (! is_string($value) || preg_match('/[\x00-\x20\\\\]/', $value) === 1) {
            $fail('URL tidak valid.');

            return;
        }

        if ($this->allowRelative && Str::startsWith($value, '/') && ! Str::startsWith($value, '//')) {
            return;
        }

        $parts = parse_url($value);

        if (! is_array($parts) || ! in_array(strtolower($parts['scheme'] ?? ''), ['http', 'https'], true) || blank($parts['host'] ?? null) || isset($parts['user']) || isset($parts['pass'])) {
            $fail('URL harus menggunakan alamat HTTP atau HTTPS yang valid.');
        }
    }
}
