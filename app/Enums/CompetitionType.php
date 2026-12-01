<?php

namespace App\Enums;

use Filament\Support\Contracts\HasLabel;

enum CompetitionType: string implements HasLabel
{
    case League = 'league';
    case Tournament = 'tournament';
    case Festival = 'festival';
    case Friendly = 'friendly';

    public function getLabel(): string
    {
        return match ($this) {
            self::League => 'Liga',
            self::Tournament => 'CUP',
            self::Festival => 'Festival',
            self::Friendly => 'Persahabatan',
        };
    }
}
