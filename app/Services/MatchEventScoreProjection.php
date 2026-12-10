<?php

namespace App\Services;

use App\Enums\MatchEventType;
use App\Models\CompetitionMatch;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class MatchEventScoreProjection
{
    /** @return array{home_goals: int, away_goals: int, label: string} */
    public function forMatch(CompetitionMatch $match): array
    {
        $goalsByEntry = $match->events()
            ->whereIn('type', [MatchEventType::Goal->value, MatchEventType::OwnGoal->value])
            ->selectRaw('competition_entry_id, COUNT(*) as goals')
            ->groupBy('competition_entry_id')
            ->pluck('goals', 'competition_entry_id');

        return [
            'home_goals' => (int) ($goalsByEntry[$match->home_entry_id] ?? 0),
            'away_goals' => (int) ($goalsByEntry[$match->away_entry_id] ?? 0),
            'label' => 'Skor sementara',
        ];
    }

    /** @param Collection<int, CompetitionMatch> $matches
     * @return array<string, array{home_goals: int, away_goals: int, label: string}>
     */
    public function forMatches(Collection $matches): array
    {
        if ($matches->isEmpty()) {
            return [];
        }

        $matchIds = $matches->modelKeys();
        $goals = DB::table('match_events')
            ->whereIn('competition_match_id', $matchIds)
            ->whereIn('type', [MatchEventType::Goal->value, MatchEventType::OwnGoal->value])
            ->select(['competition_match_id', 'competition_entry_id'])
            ->selectRaw('COUNT(*) as goals')
            ->groupBy('competition_match_id', 'competition_entry_id')
            ->get();
        $goalsByMatchAndEntry = [];

        foreach ($goals as $goal) {
            $goalsByMatchAndEntry[(string) $goal->competition_match_id][(string) $goal->competition_entry_id] = (int) $goal->goals;
        }

        $scores = [];
        foreach ($matches as $match) {
            $goalsByEntry = $goalsByMatchAndEntry[(string) $match->getKey()] ?? [];
            $scores[(string) $match->getKey()] = [
                'home_goals' => (int) ($goalsByEntry[(string) $match->home_entry_id] ?? 0),
                'away_goals' => (int) ($goalsByEntry[(string) $match->away_entry_id] ?? 0),
                'label' => 'Skor sementara',
            ];
        }

        return $scores;
    }
}
