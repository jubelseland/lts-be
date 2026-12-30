<?php

namespace App\Enums;

use Filament\Support\Contracts\HasLabel;

enum MatchEventType: string implements HasLabel
{
    case Goal = 'goal';
    case PenaltyGoal = 'penalty_goal';
    case OwnGoal = 'own_goal';
    case YellowCard = 'yellow_card';
    case SecondYellowRed = 'second_yellow_red';
    case RedCard = 'red_card';
    case Substitution = 'substitution';

    public function getLabel(): string
    {
        return match ($this) {
            self::Goal => 'Gol',
            self::PenaltyGoal => 'Gol penalti',
            self::OwnGoal => 'Gol bunuh diri',
            self::YellowCard => 'Kartu kuning',
            self::SecondYellowRed => 'Kartu merah (kuning kedua)',
            self::RedCard => 'Kartu merah',
            self::Substitution => 'Pergantian pemain',
        };
    }

    /** Jenis kejadian yang menambah skor pertandingan. */
    public function isGoal(): bool
    {
        return in_array($this, self::goals(), true);
    }

    /** Gol yang dicetak pemain untuk timnya sendiri (bukan gol bunuh diri). */
    public function isScoredByOwnTeam(): bool
    {
        return $this === self::Goal || $this === self::PenaltyGoal;
    }

    /** @return list<self> */
    public static function goals(): array
    {
        return [self::Goal, self::PenaltyGoal, self::OwnGoal];
    }

    /** @return list<string> */
    public static function goalValues(): array
    {
        return array_map(fn (self $type): string => $type->value, self::goals());
    }
}
