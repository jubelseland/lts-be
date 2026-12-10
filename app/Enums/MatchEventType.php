<?php

namespace App\Enums;

use Filament\Support\Contracts\HasLabel;

enum MatchEventType: string implements HasLabel
{
    case Goal = 'goal';
    case OwnGoal = 'own_goal';
    case YellowCard = 'yellow_card';
    case SecondYellowRed = 'second_yellow_red';
    case RedCard = 'red_card';
    case Substitution = 'substitution';

    public function getLabel(): string
    {
        return match ($this) {
            self::Goal => 'Gol',
            self::OwnGoal => 'Gol bunuh diri',
            self::YellowCard => 'Kartu kuning',
            self::SecondYellowRed => 'Kartu merah (kuning kedua)',
            self::RedCard => 'Kartu merah',
            self::Substitution => 'Pergantian pemain',
        };
    }
}
