<?php

namespace App\Support;

class BasisPointFormatter
{
    public static function format(int $basisPoints): string
    {
        $text = number_format($basisPoints / 100, 2, ',', '.');

        return (preg_replace('/,?0+$/', '', $text) ?? $text) . '%';
    }

    public static function toPercent(int $basisPoints): float
    {
        return $basisPoints / 100;
    }

    public static function fromPercent(mixed $percent): int
    {
        return is_numeric($percent) ? (int) round(((float) $percent) * 100) : 0;
    }
}
