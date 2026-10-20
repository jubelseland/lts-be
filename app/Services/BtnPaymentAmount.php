<?php

namespace App\Services;

final class BtnPaymentAmount
{
    public static function cents(?string $amount): ?int
    {
        if ($amount === null || preg_match('/^(0|[1-9][0-9]*)(?:\.([0-9]{1,2}))?$/', $amount, $matches) !== 1) {
            return null;
        }

        $whole = (int) $matches[1];
        $fraction = isset($matches[2]) ? (int) str_pad($matches[2], 2, '0') : 0;
        if ($whole > intdiv(PHP_INT_MAX - $fraction, 100)) {
            return null;
        }

        return ($whole * 100) + $fraction;
    }

    public static function format(int $cents): string
    {
        return intdiv($cents, 100) . '.' . str_pad((string) ($cents % 100), 2, '0', STR_PAD_LEFT);
    }
}
