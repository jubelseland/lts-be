<?php

namespace App\Enums;

enum MatchResultOutcome: string
{
    case HomeWin = 'home_win';
    case AwayWin = 'away_win';
    case Draw = 'draw';
}
