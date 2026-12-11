<?php

namespace App\Enums;

use Filament\Support\Contracts\HasLabel;
use Illuminate\Validation\ValidationException;

enum BillingCycle: string implements HasLabel
{
    case Monthly = 'monthly';
    case Yearly = 'yearly';

    public const int MAX_MONTH_COUNT = 11;

    public function getLabel(): string
    {
        return match ($this) {
            self::Monthly => 'Bulanan',
            self::Yearly => 'Tahunan',
        };
    }

    /** Number of calendar months one invoice of this cycle covers. */
    public function months(int $monthCount = 1): int
    {
        if ($this === self::Yearly) {
            return 12;
        }

        if ($monthCount < 1 || $monthCount > self::MAX_MONTH_COUNT) {
            throw ValidationException::withMessages(['month_count' => 'Jumlah bulan harus antara 1 dan ' . self::MAX_MONTH_COUNT . '.']);
        }

        return $monthCount;
    }
}
