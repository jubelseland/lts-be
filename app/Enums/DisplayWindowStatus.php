<?php

namespace App\Enums;

use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasLabel;

enum DisplayWindowStatus: string implements HasColor, HasLabel
{
    case Live = 'live';
    case Upcoming = 'upcoming';
    case Expired = 'expired';
    case Inactive = 'inactive';

    public function getLabel(): string
    {
        return match ($this) {
            self::Live => 'Tayang',
            self::Upcoming => 'Terjadwal',
            self::Expired => 'Kedaluwarsa',
            self::Inactive => 'Nonaktif',
        };
    }

    public function getColor(): string
    {
        return match ($this) {
            self::Live => 'success',
            self::Upcoming => 'warning',
            self::Expired, self::Inactive => 'gray',
        };
    }
}
