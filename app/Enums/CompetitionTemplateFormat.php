<?php

namespace App\Enums;

use Filament\Support\Contracts\HasLabel;

enum CompetitionTemplateFormat: string implements HasLabel
{
    case SingleMatch = 'single_match';
    case HomeAway = 'home_away';
    case LeagueSingleRound = 'league_single_round';
    case LeagueHomeAway = 'league_home_away';

    public function getLabel(): string
    {
        return match ($this) {
            self::SingleMatch => 'Knockout satu pertandingan',
            self::HomeAway => 'Knockout kandang dan tandang',
            self::LeagueSingleRound => 'Liga satu putaran',
            self::LeagueHomeAway => 'Liga kandang dan tandang',
        };
    }
}
