<?php

namespace App\Enums;

use Filament\Support\Contracts\HasLabel;

enum CompetitionCategoryFormat: string implements HasLabel
{
    case Knockout = 'knockout';
    case League = 'league';
    case LeaguePlayoff = 'league_playoff';
    case GroupKnockout = 'group_knockout';

    public function getLabel(): string
    {
        return match ($this) {
            self::Knockout => 'Knockout langsung',
            self::League => 'Liga saja',
            self::LeaguePlayoff => 'Liga lalu playoff',
            self::GroupKnockout => 'Fase grup lalu knockout',
        };
    }

    public function showsStandings(): bool
    {
        return $this !== self::Knockout;
    }

    public function showsBracket(): bool
    {
        return $this !== self::League;
    }

    public function hasTwoPhases(): bool
    {
        return $this === self::LeaguePlayoff || $this === self::GroupKnockout;
    }

    public function firstPhaseName(): string
    {
        return $this === self::GroupKnockout ? 'grup' : 'liga';
    }

    public function secondPhaseName(): string
    {
        return $this === self::GroupKnockout ? 'knockout' : 'playoff';
    }

    public function standingsTabLabel(): string
    {
        return $this === self::GroupKnockout ? 'Fase Grup' : 'Klasemen';
    }

    public function bracketTabLabel(): string
    {
        return $this === self::LeaguePlayoff ? 'Playoff' : 'Bagan';
    }
}
