<?php

namespace App\Support;

class RupiahFormatter
{
    public static function format(int $amount): string
    {
        return 'Rp' . number_format($amount, 0, ',', '.');
    }
}
