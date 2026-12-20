<?php

namespace App\Enums;

use Filament\Support\Contracts\HasLabel;

enum StandingsTieBreaker: string implements HasLabel
{
    case GoalDifference = 'goal_difference';
    case GoalsFor = 'goals_for';
    case HeadToHeadPoints = 'head_to_head_points';
    case HeadToHeadGoalDifference = 'head_to_head_goal_difference';
    case HeadToHeadGoalsFor = 'head_to_head_goals_for';
    case FairPlay = 'fair_play';

    /** @return list<self> */
    public static function defaults(): array
    {
        return [
            self::GoalDifference,
            self::GoalsFor,
            self::HeadToHeadPoints,
            self::HeadToHeadGoalDifference,
            self::HeadToHeadGoalsFor,
            self::FairPlay,
        ];
    }

    /** @return array<string, string> */
    public static function options(): array
    {
        $options = [];

        foreach (self::cases() as $criterion) {
            $options[$criterion->value] = $criterion->getLabel();
        }

        return $options;
    }

    public function getLabel(): string
    {
        return match ($this) {
            self::GoalDifference => 'Selisih gol',
            self::GoalsFor => 'Jumlah gol yang dicetak',
            self::HeadToHeadPoints => 'Head-to-head: poin',
            self::HeadToHeadGoalDifference => 'Head-to-head: selisih gol',
            self::HeadToHeadGoalsFor => 'Head-to-head: jumlah gol yang dicetak',
            self::FairPlay => 'Fair play (kartu paling sedikit)',
        };
    }
}
