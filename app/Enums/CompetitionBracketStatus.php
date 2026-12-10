<?php

namespace App\Enums;

enum CompetitionBracketStatus: string
{
    case Generated = 'generated';
    case Locked = 'locked';
}
