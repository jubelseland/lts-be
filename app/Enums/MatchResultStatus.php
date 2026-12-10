<?php

namespace App\Enums;

use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasLabel;

enum MatchResultStatus: string implements HasColor, HasLabel
{
    case Draft = 'draft';
    case Confirmed = 'confirmed';

    public function getLabel(): string
    {
        return match ($this) {
            self::Draft => 'Draf',
            self::Confirmed => 'Terkonfirmasi',
        };
    }

    public function getColor(): string
    {
        return match ($this) {
            self::Draft => 'warning',
            self::Confirmed => 'success',
        };
    }
}
