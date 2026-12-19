<?php

namespace App\Enums;

/**
 * Which side of an earlier tie fills a bracket slot: its winner or the team it eliminated.
 */
enum CompetitionBracketSourceOutcome: string
{
    case Winner = 'winner';
    case Loser = 'loser';
}
