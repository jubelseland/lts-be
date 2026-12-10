<?php

namespace App\Enums;

use Filament\Support\Contracts\HasLabel;

enum MatchLineupRole: string implements HasLabel
{
    case Starter = 'starter';
    case Substitute = 'substitute';

    public function getLabel(): string
    {
        return match ($this) {
            self::Starter => 'Starter',
            self::Substitute => 'Cadangan',
        };
    }
}
