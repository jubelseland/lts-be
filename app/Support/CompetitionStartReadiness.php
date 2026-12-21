<?php

namespace App\Support;

use App\Enums\CompetitionBracketStatus;
use App\Enums\CompetitionCategoryFormat;
use App\Models\Competition;
use App\Models\CompetitionCategory;
use Illuminate\Support\Collection;

/**
 * Works out what each age group still has to prepare before its competition can start.
 */
class CompetitionStartReadiness
{
    public const CREATE_BRACKET = 'create_bracket';

    public const LOCK_BRACKET = 'lock_bracket';

    public const CREATE_GROUPS = 'create_groups';

    public const CREATE_SCHEDULE = 'create_schedule';

    /**
     * Active age groups with enough approved teams to be played, each with its next preparation task.
     *
     * @return Collection<int, array{category: CompetitionCategory, task: ?string}>
     */
    public function categories(Competition $competition): Collection
    {
        return $competition->categories()
            ->where('is_active', true)
            ->whereHas('entries', fn ($query) => $query->approved(), '>=', 2)
            ->with(['ageGroup', 'bracket'])
            ->orderBy('sort_order')
            ->get()
            ->map(function (CompetitionCategory $category) use ($competition): array {
                $category->setRelation('competition', $competition);

                return ['category' => $category, 'task' => $this->task($category)];
            })
            ->toBase();
    }

    public function task(CompetitionCategory $category): ?string
    {
        return match ($category->format()) {
            CompetitionCategoryFormat::Knockout => match (true) {
                $category->bracket === null => self::CREATE_BRACKET,
                $category->bracket->status !== CompetitionBracketStatus::Locked => self::LOCK_BRACKET,
                default => null,
            },
            CompetitionCategoryFormat::GroupKnockout => match (true) {
                ! $category->groups()->exists()
                    || $category->entries()->approved()->whereDoesntHave('groupAssignment')->exists() => self::CREATE_GROUPS,
                ! $this->hasSchedule($category) => self::CREATE_SCHEDULE,
                default => null,
            },
            CompetitionCategoryFormat::League, CompetitionCategoryFormat::LeaguePlayoff => $this->hasSchedule($category) ? null : self::CREATE_SCHEDULE,
            null => null,
        };
    }

    private function hasSchedule(CompetitionCategory $category): bool
    {
        return $category->matches()->whereNull('competition_bracket_tie_id')->exists();
    }
}
