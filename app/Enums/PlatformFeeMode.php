<?php

namespace App\Enums;

use Filament\Support\Contracts\HasLabel;

enum PlatformFeeMode: string implements HasLabel
{
    case Fixed = 'fixed';
    case Percentage = 'percentage';

    public function getLabel(): string
    {
        return match ($this) {
            self::Fixed => 'Nominal tetap',
            self::Percentage => 'Persentase dari pokok',
        };
    }
}
