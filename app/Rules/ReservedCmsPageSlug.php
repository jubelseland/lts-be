<?php

namespace App\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Support\Str;

class ReservedCmsPageSlug implements ValidationRule
{
    /** @var list<string> */
    private const RESERVED_SLUGS = [
        'api', 'app', 'berita', 'club', 'clubs', 'competition', 'competitions',
        'firebase-messaging-sw', 'login', 'login-redirect', 'lts',
        'match', 'matches', 'news', 'platform', 'sitemap', 'ssb', 'storage',
    ];

    public static function isReserved(string $slug): bool
    {
        return in_array(Str::slug($slug), self::RESERVED_SLUGS, true);
    }

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (is_string($value) && self::isReserved($value)) {
            $fail('Slug ini sudah dicadangkan untuk rute produk. Pilih slug lain.');
        }
    }
}
