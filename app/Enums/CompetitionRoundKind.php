<?php

namespace App\Enums;

use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasLabel;

enum CompetitionRoundKind: string implements HasColor, HasLabel
{
    case Knockout = 'knockout';
    case Placement = 'placement';

    public function getLabel(): string
    {
        return match ($this) {
            self::Knockout => 'Knockout',
            self::Placement => 'Penempatan',
        };
    }

    public function getColor(): string
    {
        return match ($this) {
            self::Knockout => 'primary',
            self::Placement => 'warning',
        };
    }
}
