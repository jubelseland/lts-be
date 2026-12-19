<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Records the podium of age groups that were already decided before champions were stored.
     *
     * Knockout CUP age groups are finished once their final (and third place match, when there is one) has a winner.
     * Leagues are only closed here when their competition is already completed, every match has an official result
     * and the top three are not level; running leagues stay open for the organiser to close.
     */
    public function up(): void
    {
        if (! Schema::hasColumn('competition_categories', 'finished_at')) {
            return;
        }

        $this->backfillKnockoutAgeGroups();
        $this->backfillCompletedLeagues();
    }

    /**
     * A recorded podium cannot be told apart from a backfilled one, so there is nothing to undo.
     */
    public function down(): void {}

    private function backfillKnockoutAgeGroups(): void
    {
        $categories = DB::table('competition_categories')
            ->join('competitions', 'competitions.id', '=', 'competition_categories.competition_id')
            ->where('competitions.type', 'tournament')
            ->where('competition_categories.uses_group_stage', false)
            ->whereNull('competition_categories.knockout_qualifier_count')
            ->whereNull('competition_categories.finished_at')
            ->whereNull('competition_categories.champion_entry_id')
            ->pluck('competition_categories.id');

        foreach ($categories as $categoryId) {
            $ties = DB::table('competition_bracket_ties')
                ->join('competition_brackets', 'competition_brackets.id', '=', 'competition_bracket_ties.competition_bracket_id')
                ->join('competition_rounds', 'competition_rounds.id', '=', 'competition_bracket_ties.competition_round_id')
                ->where('competition_brackets.competition_category_id', $categoryId)
                ->select([
                    'competition_bracket_ties.home_entry_id',
                    'competition_bracket_ties.away_entry_id',
                    'competition_bracket_ties.winner_entry_id',
                    'competition_bracket_ties.resolved_at',
                    'competition_bracket_ties.tie_number',
                    'competition_rounds.kind',
                    'competition_rounds.sort_order',
                ])
                ->get();

            $knockoutTies = $ties->where('kind', 'knockout');
            $finalOrder = $knockoutTies->max('sort_order');
            $final = $knockoutTies->where('sort_order', $finalOrder)->sortBy('tie_number')->first();
            $thirdPlace = $ties->firstWhere('kind', 'placement');

            if ($final === null || $final->winner_entry_id === null) {
                continue;
            }

            if ($thirdPlace !== null && $thirdPlace->winner_entry_id === null) {
                continue;
            }

            DB::table('competition_categories')->where('id', $categoryId)->update([
                'champion_entry_id' => $final->winner_entry_id,
                'runner_up_entry_id' => $final->winner_entry_id === $final->home_entry_id ? $final->away_entry_id : $final->home_entry_id,
                'third_place_entry_id' => $thirdPlace?->winner_entry_id,
                'finished_at' => $final->resolved_at ?? now(),
            ]);
        }
    }

    private function backfillCompletedLeagues(): void
    {
        $categories = DB::table('competition_categories')
            ->join('competitions', 'competitions.id', '=', 'competition_categories.competition_id')
            ->where('competitions.type', 'league')
            ->where('competitions.status', 'completed')
            ->whereNull('competition_categories.knockout_qualifier_count')
            ->whereNull('competition_categories.finished_at')
            ->whereNull('competition_categories.champion_entry_id')
            ->whereNotExists(fn ($query) => $query->select(DB::raw(1))->from('competition_groups')
                ->whereColumn('competition_groups.competition_category_id', 'competition_categories.id'))
            ->pluck('competition_categories.id');

        foreach ($categories as $categoryId) {
            $playable = DB::table('matches')
                ->where('competition_category_id', $categoryId)
                ->where('status', '!=', 'cancelled');

            if (! (clone $playable)->exists()) {
                continue;
            }

            $hasPendingResult = (clone $playable)
                ->where(fn ($query) => $query->where('status', '!=', 'completed')
                    ->orWhereNotExists(fn ($result) => $result->select(DB::raw(1))->from('match_results')
                        ->whereColumn('match_results.competition_match_id', 'matches.id')
                        ->where('match_results.status', 'confirmed')))
                ->exists();

            if ($hasPendingResult) {
                continue;
            }

            $podium = DB::table('competition_standings')
                ->where('competition_category_id', $categoryId)
                ->whereNull('competition_group_id')
                ->where('rank', '<=', 3)
                ->orderBy('rank')
                ->get(['competition_entry_id', 'is_tied']);

            if ($podium->isEmpty() || $podium->contains('is_tied', true)) {
                continue;
            }

            DB::table('competition_categories')->where('id', $categoryId)->update([
                'champion_entry_id' => $podium->get(0)?->competition_entry_id,
                'runner_up_entry_id' => $podium->get(1)?->competition_entry_id,
                'third_place_entry_id' => $podium->get(2)?->competition_entry_id,
                'finished_at' => now(),
            ]);
        }
    }
};
