<?php

namespace App\Services;

use App\Enums\CompetitionMatchStatus;
use App\Enums\MatchResultStatus;
use App\Models\CompetitionMatch;
use Illuminate\Database\Eloquent\Builder;

class OfficialMatchStatisticsEligibility
{
    /** @param Builder<CompetitionMatch> $query
     * @return Builder<CompetitionMatch>
     */
    public function constrain(Builder $query): Builder
    {
        return $query->where('status', CompetitionMatchStatus::Completed->value)
            ->whereHas('result', fn (Builder $resultQuery): Builder => $resultQuery->where('status', MatchResultStatus::Confirmed->value));
    }
}
