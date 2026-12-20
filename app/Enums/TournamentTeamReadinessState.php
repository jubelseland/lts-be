<?php

namespace App\Enums;

use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasLabel;

enum TournamentTeamReadinessState: string implements HasColor, HasLabel
{
    case Ready = 'ready';
    case NeedsFix = 'needs_fix';
    case Empty = 'empty';
    case NoAgeClass = 'no_age_class';

    public function getLabel(): string
    {
        return match ($this) {
            self::Ready => 'Siap didaftarkan',
            self::NeedsFix => 'Perlu diperbaiki',
            self::Empty => 'Belum ada pemain',
            self::NoAgeClass => 'Kelompok usia belum diatur',
        };
    }

    public function getColor(): string
    {
        return match ($this) {
            self::Ready => 'success',
            self::NeedsFix => 'danger',
            self::Empty => 'gray',
            self::NoAgeClass => 'warning',
        };
    }
}
