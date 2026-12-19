<?php

use App\Enums\CompetitionEntryStatus;
use App\Enums\CompetitionMatchStatus;
use App\Enums\CompetitionRoundKind;
use App\Enums\CompetitionStatus;
use App\Enums\CompetitionTemplateFormat;
use App\Enums\CompetitionType;
use App\Models\Competition;
use App\Models\CompetitionAgeGroup;
use App\Models\CompetitionBracket;
use App\Models\CompetitionBracketTie;
use App\Models\CompetitionCategory;
use App\Models\CompetitionEntry;
use App\Models\CompetitionMatch;
use App\Models\CompetitionRound;
use App\Models\CompetitionTemplate;
use App\Models\Tenant;
use App\Models\TournamentTeam;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

function backfillRun(): void
{
    (require database_path('migrations/2026_12_18_090000_backfill_finished_competition_categories.php'))->up();
}

function backfillCategory(CompetitionType $type, CompetitionStatus $status): CompetitionCategory
{
    $competition = Competition::factory()->create(['type' => $type]);
    $category = CompetitionCategory::factory()->for($competition)->create([
        'competition_age_group_id' => CompetitionAgeGroup::query()->firstOrCreate(['age' => 12], ['name' => 'U12', 'is_active' => true])->getKey(),
        'competition_template_id' => CompetitionTemplate::factory()->create([
            'format' => $type === CompetitionType::League ? CompetitionTemplateFormat::LeagueSingleRound : CompetitionTemplateFormat::SingleMatch,
            'is_active' => true,
        ])->getKey(),
        'team_limit' => 8,
    ]);
    Competition::query()->whereKey($competition->getKey())->update(['status' => $status->value]);

    return $category->refresh();
}

function backfillEntry(CompetitionCategory $category, string $name): CompetitionEntry
{
    $tenant = Tenant::factory()->create(['name' => $name, 'status' => 'active']);
    $team = TournamentTeam::factory()->create(['tenant_id' => $tenant->getKey(), 'name' => $name . ' U12']);
    $entry = CompetitionEntry::factory()->create([
        'competition_category_id' => $category->getKey(),
        'tenant_id' => $tenant->getKey(),
        'tournament_team_id' => $team->getKey(),
        'display_name' => $name,
    ]);
    CompetitionEntry::query()->whereKey($entry->getKey())->update(['status' => CompetitionEntryStatus::Approved->value]);

    return $entry->refresh();
}

/**
 * Semifinal winners A and C, final won by C. The third place match is optional.
 *
 * @return array{CompetitionCategory, array<string, CompetitionEntry>}
 */
function backfillCup(bool $finalPlayed = true, ?bool $thirdPlace = null): array
{
    $category = backfillCategory(CompetitionType::Tournament, CompetitionStatus::Registration);
    $entries = collect(['A', 'B', 'C', 'D'])->mapWithKeys(fn (string $name): array => [$name => backfillEntry($category, $name)])->all();
    $bracket = CompetitionBracket::query()->create([
        'competition_category_id' => $category->getKey(),
        'competition_template_id' => $category->competition_template_id,
        'status' => 'locked',
    ]);
    $semiRound = CompetitionRound::query()->create(['competition_category_id' => $category->getKey(), 'name' => 'Semifinal', 'kind' => CompetitionRoundKind::Knockout, 'sort_order' => 1]);
    $finalRound = CompetitionRound::query()->create(['competition_category_id' => $category->getKey(), 'name' => 'Final', 'kind' => CompetitionRoundKind::Knockout, 'sort_order' => 2]);
    $tie = fn (CompetitionRound $round, int $number, array $attributes): CompetitionBracketTie => CompetitionBracketTie::query()->create([
        'competition_bracket_id' => $bracket->getKey(),
        'competition_round_id' => $round->getKey(),
        'tie_number' => $number,
        'sort_order' => $number,
        ...$attributes,
    ]);
    $tie($semiRound, 1, ['home_entry_id' => $entries['A']->getKey(), 'away_entry_id' => $entries['B']->getKey(), 'winner_entry_id' => $entries['A']->getKey()]);
    $tie($semiRound, 2, ['home_entry_id' => $entries['C']->getKey(), 'away_entry_id' => $entries['D']->getKey(), 'winner_entry_id' => $entries['C']->getKey()]);
    $tie($finalRound, 1, [
        'home_entry_id' => $entries['A']->getKey(),
        'away_entry_id' => $entries['C']->getKey(),
        'winner_entry_id' => $finalPlayed ? $entries['C']->getKey() : null,
        'resolved_at' => $finalPlayed ? now()->subDays(3) : null,
    ]);

    if ($thirdPlace !== null) {
        $placementRound = CompetitionRound::query()->create([
            'competition_category_id' => $category->getKey(),
            'name' => 'Perebutan Juara 3',
            'kind' => CompetitionRoundKind::Placement,
            'sort_order' => 3,
        ]);
        $tie($placementRound, 1, [
            'home_entry_id' => $entries['B']->getKey(),
            'away_entry_id' => $entries['D']->getKey(),
            'winner_entry_id' => $thirdPlace ? $entries['D']->getKey() : null,
        ]);
    }

    Competition::query()->whereKey($category->competition_id)->update(['status' => CompetitionStatus::Active->value]);

    return [$category->refresh(), $entries];
}

/**
 * Four teams, six played matches. Standings: A, B, C, D unless the top three are marked level.
 *
 * @return array{CompetitionCategory, array<string, CompetitionEntry>}
 */
function backfillLeague(CompetitionStatus $status, bool $leaveOneUnplayed = false, bool $topThreeLevel = false): array
{
    $category = backfillCategory(CompetitionType::League, $status);
    $entries = collect(['A', 'B', 'C', 'D'])->mapWithKeys(fn (string $name): array => [$name => backfillEntry($category, $name)])->all();
    $pairs = [['A', 'B'], ['A', 'C'], ['A', 'D'], ['B', 'C'], ['B', 'D'], ['C', 'D']];

    foreach ($pairs as $index => [$home, $away]) {
        $match = CompetitionMatch::factory()->create([
            'competition_category_id' => $category->getKey(),
            'home_entry_id' => $entries[$home]->getKey(),
            'away_entry_id' => $entries[$away]->getKey(),
            'match_number' => $index + 1,
        ]);

        if ($leaveOneUnplayed && $index === count($pairs) - 1) {
            continue;
        }

        DB::table('matches')->where('id', $match->getKey())->update(['status' => CompetitionMatchStatus::Completed->value]);
        DB::table('match_results')->insert([
            'id' => (string) Str::uuid(),
            'competition_match_id' => $match->getKey(),
            'status' => 'confirmed',
            'home_score' => 2,
            'away_score' => 1,
            'decision_method' => 'regular_time',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    foreach (['A', 'B', 'C', 'D'] as $index => $name) {
        DB::table('competition_standings')->insert([
            'id' => (string) Str::uuid(),
            'competition_category_id' => $category->getKey(),
            'competition_group_id' => null,
            'competition_entry_id' => $entries[$name]->getKey(),
            'rank' => $index + 1,
            'played' => 3,
            'wins' => 3 - $index,
            'draws' => 0,
            'losses' => $index,
            'goals_for' => 6 - $index,
            'goals_against' => $index,
            'goal_difference' => 6 - 2 * $index,
            'points' => 9 - 3 * $index,
            'is_tied' => $topThreeLevel && $index < 3,
            'rebuilt_at' => now(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    return [$category->refresh(), $entries];
}

test('a cup whose final already has a winner gets its podium and finish time', function (): void {
    [$category, $entries] = backfillCup();

    backfillRun();
    $category->refresh();

    expect($category->champion_entry_id)->toBe($entries['C']->getKey())
        ->and($category->runner_up_entry_id)->toBe($entries['A']->getKey())
        ->and($category->third_place_entry_id)->toBeNull()
        ->and($category->isFinished())->toBeTrue()
        ->and($category->finished_at->isSameDay(now()->subDays(3)))->toBeTrue();
});

test('a cup with a decided third place match records the third place team', function (): void {
    [$category, $entries] = backfillCup(thirdPlace: true);

    backfillRun();

    expect($category->refresh()->third_place_entry_id)->toBe($entries['D']->getKey())
        ->and($category->isFinished())->toBeTrue();
});

test('a cup stays open while the final or the third place match has no winner', function (): void {
    [$withoutFinal] = backfillCup(finalPlayed: false);
    [$withoutThirdPlace] = backfillCup(thirdPlace: false);

    backfillRun();

    expect($withoutFinal->refresh()->isFinished())->toBeFalse()
        ->and($withoutFinal->champion_entry_id)->toBeNull()
        ->and($withoutThirdPlace->refresh()->isFinished())->toBeFalse()
        ->and($withoutThirdPlace->champion_entry_id)->toBeNull();
});

test('a league of a completed competition gets its podium from the standings', function (): void {
    [$category, $entries] = backfillLeague(CompetitionStatus::Completed);

    backfillRun();
    $category->refresh();

    expect($category->champion_entry_id)->toBe($entries['A']->getKey())
        ->and($category->runner_up_entry_id)->toBe($entries['B']->getKey())
        ->and($category->third_place_entry_id)->toBe($entries['C']->getKey())
        ->and($category->isFinished())->toBeTrue();
});

test('a running league is left for the organiser to close', function (): void {
    [$category] = backfillLeague(CompetitionStatus::Active);

    backfillRun();

    expect($category->refresh()->isFinished())->toBeFalse();
});

test('a completed league with a missing result or a level top three is not closed', function (): void {
    [$unplayed] = backfillLeague(CompetitionStatus::Completed, leaveOneUnplayed: true);
    [$level] = backfillLeague(CompetitionStatus::Completed, topThreeLevel: true);

    backfillRun();

    expect($unplayed->refresh()->isFinished())->toBeFalse()
        ->and($level->refresh()->isFinished())->toBeFalse();
});

test('running the backfill again keeps the recorded finish time', function (): void {
    [$category] = backfillCup();

    backfillRun();
    $firstFinish = $category->refresh()->finished_at;
    $this->travel(2)->days();
    backfillRun();

    expect($category->refresh()->finished_at->equalTo($firstFinish))->toBeTrue();
});
