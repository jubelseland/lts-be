<?php

namespace App\Enums;

use Filament\Support\Contracts\HasLabel;

enum MatchResultDecisionMethod: string implements HasLabel
{
    case RegularTime = 'regular_time';
    case ExtraTime = 'extra_time';
    case Penalties = 'penalties';

    public function getLabel(): string
    {
        return match ($this) {
            self::RegularTime => 'Waktu Normal',
            self::ExtraTime => 'Perpanjangan Waktu',
            self::Penalties => 'Adu Penalti',
        };
    }
}
