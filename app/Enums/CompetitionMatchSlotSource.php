<?php

namespace App\Enums;

enum CompetitionMatchSlotSource: string
{
    case Direct = 'direct';
    case Winner = 'winner';
    case Loser = 'loser';

    /** @return array<string, string> */
    public static function options(): array
    {
        return [
            self::Direct->value => 'Pendaftaran langsung',
            self::Winner->value => 'Pemenang pertandingan',
            self::Loser->value => 'Kalah pertandingan',
        ];
    }
}
