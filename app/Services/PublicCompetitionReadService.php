<?php

namespace App\Services;

use App\Enums\CompetitionBracketStatus;
use App\Enums\CompetitionStatus;
use App\Models\Competition;
use App\Models\CompetitionBracket;
use App\Models\CompetitionCategory;
use App\Models\CompetitionEntry;
use App\Models\CompetitionGroup;
use App\Models\CompetitionMatch;
use App\Models\CompetitionPlayerStatistic;
use App\Models\CompetitionStanding;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection as SupportCollection;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

class PublicCompetitionReadService
{
    public function competitions(): LengthAwarePaginator
    {
        return Competition::query()
            ->publiclyVisible()
            ->with(['region', 'zone.region'])
            ->withCount([
                'categories',
                'entries as approved_entries_count' => fn (Builder $query): Builder => $query->approved(),
            ])
            ->orderByDesc('is_featured')
            ->orderByDesc('created_at')
            ->orderByDesc('starts_on')
            ->orderBy('name')
            ->paginate(12);
    }

    public function publicCompetition(Competition $competition): Competition
    {
        if (! $competition->newQuery()->publiclyVisible()->whereKey($competition->getKey())->exists()) {
            throw new NotFoundHttpException;
        }

        return $competition->loadMissing(['region', 'zone.region']);
    }

    /** @return Collection<int, CompetitionCategory> */
    public function categories(Competition $competition): Collection
    {
        $categories = $competition->categories()->withCount([
            'entries as approved_entries_count' => fn (Builder $query): Builder => $query->approved(),
            'matches as public_matches_count' => fn (Builder $query): Builder => $query->publiclyVisible(),
            'standings',
            'playerStatistics',
        ])->get();

        $historicalCompetition = in_array($competition->status, [CompetitionStatus::Completed, CompetitionStatus::Cancelled], true);

        return $categories->filter(fn (CompetitionCategory $category): bool => $category->is_active
            || ($historicalCompetition && (
                $category->approved_entries_count > 0
                || $category->public_matches_count > 0
                || $category->standings_count > 0
                || $category->player_statistics_count > 0
            )))->values();
    }

    /** @param Collection<int, CompetitionCategory>|null $categories */
    public function selectedCategory(Competition $competition, ?string $slug, ?Collection $categories = null): ?CompetitionCategory
    {
        $categories ??= $this->categories($competition);

        if (filled($slug)) {
            $category = $categories->firstWhere('slug', $slug);

            if ($category === null) {
                throw new NotFoundHttpException;
            }

            return $category;
        }

        $activeCategory = $categories->first(fn (CompetitionCategory $category): bool => $category->is_active);

        if ($activeCategory !== null) {
            return $activeCategory;
        }

        return $categories->first(fn (CompetitionCategory $category): bool => $category->approved_entries_count > 0
            || $category->public_matches_count > 0
            || $category->standings_count > 0
            || $category->player_statistics_count > 0);
    }

    /** @return Collection<int, CompetitionEntry> */
    public function approvedEntries(CompetitionCategory $category, int $limit = 8): Collection
    {
        return CompetitionEntry::query()
            ->approved()
            ->where('competition_category_id', $category->getKey())
            ->with(['tenant', 'tournamentTeam', 'groupAssignment.group'])
            ->orderBy('display_name')
            ->limit($limit)
            ->get();
    }

    /** @return LengthAwarePaginator<int, CompetitionEntry> */
    public function approvedEntriesPage(CompetitionCategory $category): LengthAwarePaginator
    {
        return CompetitionEntry::query()
            ->approved()
            ->where('competition_category_id', $category->getKey())
            ->with(['tenant', 'tournamentTeam', 'groupAssignment.group'])
            ->orderBy('display_name')
            ->paginate(24)
            ->withQueryString();
    }

    /** @return Collection<int, CompetitionMatch> */
    public function matchPreview(CompetitionCategory $category, int $limit = 6): Collection
    {
        $now = now();

        return CompetitionMatch::query()
            ->publiclyVisible()
            ->where('competition_category_id', $category->getKey())
            ->with($this->matchRelations())
            ->orderByRaw('CASE WHEN kickoff_at IS NULL THEN 1 ELSE 0 END')
            ->orderByRaw('CASE WHEN kickoff_at >= ? THEN 0 ELSE 1 END', [$now])
            ->orderByRaw('CASE WHEN kickoff_at >= ? THEN kickoff_at END ASC', [$now])
            ->orderByRaw('CASE WHEN kickoff_at < ? THEN kickoff_at END DESC', [$now])
            ->orderBy('match_number')
            ->limit($limit)
            ->get();
    }

    /** @return LengthAwarePaginator<int, CompetitionMatch> */
    public function matches(CompetitionCategory $category, ?string $status = null): LengthAwarePaginator
    {
        $query = CompetitionMatch::query()
            ->publiclyVisible()
            ->where('competition_category_id', $category->getKey())
            ->with($this->matchRelations());

        if ($status !== null) {
            $query->where('status', $status);
        }

        return $query->orderByRaw('CASE WHEN kickoff_at IS NULL THEN 1 ELSE 0 END')
            ->orderBy('kickoff_at')
            ->orderBy('match_number')
            ->paginate(15)
            ->withQueryString();
    }

    /** @return LengthAwarePaginator<int, CompetitionMatch> */
    public function results(CompetitionCategory $category): LengthAwarePaginator
    {
        return CompetitionMatch::query()
            ->withOfficialResult()
            ->publiclyVisible()
            ->where('competition_category_id', $category->getKey())
            ->with($this->matchRelations())
            ->orderByDesc('kickoff_at')
            ->orderBy('match_number')
            ->paginate(15)
            ->withQueryString();
    }

    /** @return Collection<int, CompetitionGroup> */
    public function groups(CompetitionCategory $category): Collection
    {
        return $category->groups()->orderBy('sort_order')->orderBy('name')->get();
    }

    /** @return LengthAwarePaginator<int, CompetitionStanding> */
    public function standings(CompetitionCategory $category, ?CompetitionGroup $group = null): LengthAwarePaginator
    {
        $query = CompetitionStanding::query()
            ->where('competition_category_id', $category->getKey())
            ->with(['entry.tenant', 'entry.tournamentTeam']);

        if ($group === null) {
            $query->whereNull('competition_group_id');
        } else {
            $query->where('competition_group_id', $group->getKey());
        }

        return $query->orderBy('rank')->orderBy('competition_entry_id')->paginate(50)->withQueryString();
    }

    /**
     * The published bracket of an age group. Draft brackets stay private because their pairings can still change.
     */
    public function bracket(CompetitionCategory $category): ?CompetitionBracket
    {
        return CompetitionBracket::query()
            ->where('competition_category_id', $category->getKey())
            ->where('status', CompetitionBracketStatus::Locked->value)
            ->with([
                'ties.round',
                'ties.homeEntry.tenant',
                'ties.homeEntry.tournamentTeam',
                'ties.awayEntry.tenant',
                'ties.awayEntry.tournamentTeam',
                'ties.matches.result',
            ])
            ->first();
    }

    /** @return LengthAwarePaginator<int, CompetitionPlayerStatistic> */
    public function topScorers(CompetitionCategory $category): LengthAwarePaginator
    {
        return CompetitionPlayerStatistic::query()
            ->where('competition_category_id', $category->getKey())
            ->where('goals', '>', 0)
            ->whereHas('roster.entry', fn (Builder $entryQuery): Builder => $entryQuery
                ->approved()
                ->where('competition_category_id', $category->getKey()))
            ->with(['roster.student', 'roster.entry.tenant', 'roster.entry.tournamentTeam'])
            ->select('competition_player_statistics.*')
            ->selectRaw('RANK() OVER (ORDER BY goals DESC) as scorer_rank')
            ->orderByDesc('goals')
            ->orderBy('competition_roster_id')
            ->paginate(50)
            ->withQueryString();
    }

    /** @return SupportCollection<int, array{group: CompetitionGroup, standings: LengthAwarePaginator<int, CompetitionStanding>}> */
    public function groupStandings(CompetitionCategory $category, ?string $groupSlug): SupportCollection
    {
        $groups = $this->groups($category);

        if (filled($groupSlug)) {
            $group = $groups->firstWhere('id', $groupSlug);

            if ($group === null) {
                throw new NotFoundHttpException;
            }

            return collect([['group' => $group, 'standings' => $this->standings($category, $group)]]);
        }

        return $groups->map(fn (CompetitionGroup $group): array => [
            'group' => $group,
            'standings' => $this->standings($category, $group),
        ]);
    }

    /** @return array<string, string> */
    private function matchRelations(): array
    {
        return [
            'category.competition',
            'group',
            'round',
            'homeEntry.tenant',
            'awayEntry.tenant',
            'homeSourceMatch',
            'awaySourceMatch',
            'venue',
            'result',
        ];
    }
}
