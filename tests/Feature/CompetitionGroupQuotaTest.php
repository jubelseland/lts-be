<?php

use App\Enums\MatchEventType;
use App\Models\CompetitionGroup;
use App\Models\CompetitionMatch;
use App\Models\CompetitionStanding;
use App\Services\StandingsService;
use App\Support\CompetitionQuotaSplit;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

test('the quota is split between the top teams of each group and the best ranked remainder', function (int $qualifiers, int $groups, int $perGroup, int $bestRanked, string $description): void {
    $split = CompetitionQuotaSplit::forGroups($qualifiers, $groups);

    expect($split->perGroup)->toBe($perGroup)
        ->and($split->bestRanked)->toBe($bestRanked)
        ->and($split->groupCount)->toBe($groups)
        ->and($split->qualifiers)->toBe($qualifiers)
        ->and($split->describe())->toBe($description);
})->with([
    'eight from three groups' => [8, 3, 2, 2, '2 teratas tiap grup + 2 peringkat 3 terbaik'],
    'six from three groups' => [6, 3, 2, 0, '2 teratas tiap grup'],
    'four from four groups' => [4, 4, 1, 0, 'juara tiap grup'],
    'five from four groups' => [5, 4, 1, 1, 'juara tiap grup + 1 peringkat 2 terbaik'],
    'six from two groups' => [6, 2, 3, 0, '3 teratas tiap grup'],
]);

test('the bye count follows the next power of two', function (int $qualifiers, int $byes): void {
    expect(CompetitionQuotaSplit::forGroups($qualifiers, 2)->byeCount())->toBe($byes);
})->with([
    'six' => [6, 2],
    'eight' => [8, 0],
    'five' => [5, 3],
    'two' => [2, 0],
]);

test('totals ignoring an opponent drop every match against that team', function (): void {
    [$category, $entries] = groupCupBuild([4], 2, ['A:2-4' => [5, 0]]);
    $group = CompetitionGroup::query()->where('competition_category_id', $category->getKey())->firstOrFail();
    $service = app(StandingsService::class);
    $teamId = (string) $entries['A2']->getKey();

    $all = $service->scopeTotalsExcludingOpponent($category, $group, null)[$teamId];
    $withoutLast = $service->scopeTotalsExcludingOpponent($category, $group, (string) $entries['A4']->getKey())[$teamId];

    expect($all->played)->toBe(3)
        ->and($all->points)->toBe(6)
        ->and($all->goalsFor)->toBe(6)
        ->and($withoutLast->played)->toBe(2)
        ->and($withoutLast->points)->toBe(3)
        ->and($withoutLast->goalsFor)->toBe(1)
        ->and($withoutLast->goalsAgainst)->toBe(1);
});

test('cards shown against an ignored opponent do not count as fair play', function (): void {
    [$category, $entries] = groupCupBuild([3], 2);
    $group = CompetitionGroup::query()->where('competition_category_id', $category->getKey())->firstOrFail();
    $match = CompetitionMatch::query()
        ->where('home_entry_id', $entries['A2']->getKey())->where('away_entry_id', $entries['A3']->getKey())->firstOrFail();
    DB::table('match_events')->insert([
        'id' => (string) Str::uuid(),
        'competition_match_id' => $match->getKey(),
        'competition_entry_id' => $entries['A2']->getKey(),
        'type' => MatchEventType::RedCard->value,
        'minute' => 30,
        'sequence_number' => 1,
        'created_at' => now(),
        'updated_at' => now(),
    ]);
    $service = app(StandingsService::class);
    $teamId = (string) $entries['A2']->getKey();

    expect($service->scopeTotalsExcludingOpponent($category, $group, null)[$teamId]->fairPlayPoints)->toBe(4)
        ->and($service->scopeTotalsExcludingOpponent($category, $group, (string) $entries['A3']->getKey())[$teamId]->fairPlayPoints)->toBe(0);
});

test('rebuilding the standings of a group keeps the same table', function (): void {
    [$category, $entries] = groupCupBuild([4], 2);

    $table = CompetitionStanding::query()->where('competition_category_id', $category->getKey())->orderBy('rank')->get();

    expect($table->map(fn (CompetitionStanding $row): string => $row->entry->display_name)->all())->toBe(['A1', 'A2', 'A3', 'A4'])
        ->and($table->pluck('points')->all())->toBe([9, 6, 3, 0])
        ->and($table->pluck('goal_difference')->all())->toBe([3, 1, -1, -3])
        ->and($entries)->toHaveCount(4);
});
