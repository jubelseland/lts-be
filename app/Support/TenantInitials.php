<?php

namespace App\Support;

use Illuminate\Support\Str;

final class TenantInitials
{
    /**
     * Up to two capital letters for an SSB name, skipping the generic "SSB" prefix ("SSB Satria Muda" becomes "SM").
     */
    public static function from(?string $name): string
    {
        $words = Str::of((string) $name)->squish()->explode(' ')->filter()->values();

        if ($words->count() > 1 && Str::lower((string) $words->first()) === 'ssb') {
            $words = $words->slice(1)->values();
        }

        $initials = $words
            ->take(2)
            ->map(fn (string $word): string => Str::upper(Str::substr($word, 0, 1)))
            ->implode('');

        return $initials !== '' ? $initials : 'S';
    }
}
