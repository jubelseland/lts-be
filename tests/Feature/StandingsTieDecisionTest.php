<?php

use App\Enums\CompetitionMatchStatus;
use App\Enums\CompetitionStatus;
use App\Enums\CompetitionType;
use App\Models\Competition;
use App\Models\CompetitionCategory;
use App\Models\CompetitionEntry;
use App\Models\CompetitionGroup;
use App\Models\CompetitionMatch;
use App\Models\CompetitionStanding;
use App\Models\CompetitionStandingOverride;
use App\Models\LtsPermission;
use App\Models\LtsRole;
use App\Models\LtsUser;
use App\Services\CompetitionCategoryFinishService;
use App\Services\CompetitionStandingOverrideService;
use App\Services\LtsAuthorizationSynchronizer;
use App\Services\StandingsService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpException;

function tieDecisionLeague(): CompetitionCategory
{
    return CompetitionCategory::factory()
        ->for(Competition::factory()->state(['type' => CompetitionType::League]), 'competition')
        ->create(['standings_tie_breakers' => ['goal_difference', 'goals_for']]);
}

function tieDecisionEntry(CompetitionCategory $category, string $name): CompetitionEntry
{
    $entry = CompetitionEntry::factory()->for($category, 'category')->create(['display_name' => $name]);
    DB::table('competition_entries')->where('id', $entry->getKey())->update(['status' => 'approved']);

    return $entry->refresh();
}

function tieDecisionPlay(CompetitionCategory $category, CompetitionEntry $home, CompetitionEntry $away, int $homeScore, int $awayScore): CompetitionMatch
{
    $match = CompetitionMatch::factory()->forCategory($category)->withDirectEntries($home, $away)->create();
    DB::table('matches')->where('id', $match->getKey())->update(['status' => CompetitionMatchStatus::Completed->value]);
    DB::table('match_results')->insert([
        'id' => (string) Str::uuid(),
        'competition_match_id' => $match->getKey(),
        'status' => 'confirmed',
        'home_score' => $homeScore,
        'away_score' => $awayScore,
        'decision_method' => 'regular_time',
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    return $match->refresh();
}

/**
 * A and B each beat C 1-0, so A and B are level on everything and C is third.
 *
 * @return array{CompetitionCategory, array<string, CompetitionEntry>}
 */
function tieDecisionTiedPair(): array
{
    $category = tieDecisionLeague();
    $entries = [
        'A' => tieDecisionEntry($category, 'A'),
        'B' => tieDecisionEntry($category, 'B'),
        'C' => tieDecisionEntry($category, 'C'),
    ];
    tieDecisionPlay($category, $entries['A'], $entries['C'], 1, 0);
    tieDecisionPlay($category, $entries['B'], $entries['C'], 1, 0);
    app(StandingsService::class)->rebuildCategory($category);

    return [$category, $entries];
}

/** @return array<string, CompetitionStanding> */
function tieDecisionRows(CompetitionCategory $category): array
{
    return CompetitionStanding::query()->where('competition_category_id', $category->getKey())->with('entry')->get()
        ->keyBy(fn (CompetitionStanding $row): string => $row->entry->display_name)->all();
}

/** @param list<CompetitionEntry> $ordered */
function tieDecisionOverride(CompetitionCategory $category, array $ordered): void
{
    foreach ($ordered as $index => $entry) {
        CompetitionStandingOverride::factory()->create([
            'competition_category_id' => $category->getKey(),
            'competition_entry_id' => $entry->getKey(),
            'position' => $index + 1,
        ]);
    }
}

test('teams level on everything share a tie group and stay tied', function (): void {
    [$category] = tieDecisionTiedPair();
    $rows = tieDecisionRows($category);

    expect($rows['A']->is_tied)->toBeTrue()
        ->and($rows['B']->is_tied)->toBeTrue()
        ->and($rows['A']->tie_group)->toBe(1)
        ->and($rows['B']->tie_group)->toBe(1)
        ->and($rows['A']->decided_by_draw)->toBeFalse()
        ->and($rows['C']->tie_group)->toBeNull();
});

test('a recorded draw order breaks the tie', function (): void {
    [$category, $entries] = tieDecisionTiedPair();
    tieDecisionOverride($category, [$entries['B'], $entries['A']]);

    app(StandingsService::class)->rebuildCategory($category);
    $rows = tieDecisionRows($category);

    expect($rows['B']->rank)->toBe(1)
        ->and($rows['A']->rank)->toBe(2)
        ->and($rows['A']->is_tied)->toBeFalse()
        ->and($rows['B']->is_tied)->toBeFalse()
        ->and($rows['A']->decided_by_draw)->toBeTrue()
        ->and($rows['B']->decided_by_draw)->toBeTrue()
        ->and($rows['A']->tie_group)->toBe(1)
        ->and($rows['C']->decided_by_draw)->toBeFalse();
});

test('a draw order that no longer covers the whole tie is ignored', function (): void {
    [$category, $entries] = tieDecisionTiedPair();
    tieDecisionOverride($category, [$entries['B'], $entries['A']]);
    $d = tieDecisionEntry($category, 'D');
    tieDecisionPlay($category, $d, $entries['C'], 1, 0);

    app(StandingsService::class)->rebuildCategory($category);
    $rows = tieDecisionRows($category);

    expect($rows['A']->is_tied)->toBeTrue()
        ->and($rows['B']->is_tied)->toBeTrue()
        ->and($rows['D']->is_tied)->toBeTrue()
        ->and($rows['A']->decided_by_draw)->toBeFalse();
});

test('two separate ties get separate tie groups', function (): void {
    $category = tieDecisionLeague();
    $entries = array_map(fn (string $name): CompetitionEntry => tieDecisionEntry($category, $name), ['A', 'B', 'C', 'D', 'E', 'F']);
    [$a, $b, $c, $d, $e, $f] = $entries;
    tieDecisionPlay($category, $a, $e, 1, 0);
    tieDecisionPlay($category, $b, $f, 1, 0);
    tieDecisionPlay($category, $c, $e, 0, 0);
    tieDecisionPlay($category, $d, $f, 0, 0);
    app(StandingsService::class)->rebuildCategory($category);
    $rows = tieDecisionRows($category);

    expect($rows['A']->tie_group)->toBe(1)
        ->and($rows['B']->tie_group)->toBe(1)
        ->and($rows['C']->tie_group)->toBe(2)
        ->and($rows['D']->tie_group)->toBe(2)
        ->and($rows['E']->tie_group)->toBe(3)
        ->and($rows['F']->tie_group)->toBe(3);
});

function tieDecisionActor(): LtsUser
{
    app(LtsAuthorizationSynchronizer::class)->sync();
    $actor = LtsUser::factory()->create();
    $actor->roles()->attach(LtsRole::query()->where('key', 'superadmin')->value('id'));

    return $actor;
}

function tieDecisionViewer(): LtsUser
{
    app(LtsAuthorizationSynchronizer::class)->sync();
    $role = LtsRole::factory()->create();
    $role->permissions()->attach(LtsPermission::query()->where('key', 'statistics.view')->pluck('id')->all());
    $viewer = LtsUser::factory()->create();
    $viewer->roles()->attach($role->getKey());

    return $viewer;
}

test('an organiser records the draw order and the standings follow it', function (): void {
    [$category, $entries] = tieDecisionTiedPair();
    $rows = tieDecisionRows($category);

    app(CompetitionStandingOverrideService::class)->decide($rows['A'], [$entries['B']->getKey(), $entries['A']->getKey()], tieDecisionActor());
    $rows = tieDecisionRows($category);

    expect($rows['B']->rank)->toBe(1)
        ->and($rows['B']->decided_by_draw)->toBeTrue()
        ->and($rows['A']->rank)->toBe(2)
        ->and($rows['A']->is_tied)->toBeFalse();
});

test('deciding again replaces the earlier draw order', function (): void {
    [$category, $entries] = tieDecisionTiedPair();
    $service = app(CompetitionStandingOverrideService::class);
    $actor = tieDecisionActor();

    $service->decide(tieDecisionRows($category)['A'], [$entries['B']->getKey(), $entries['A']->getKey()], $actor);
    $service->decide(tieDecisionRows($category)['A'], [$entries['A']->getKey(), $entries['B']->getKey()], $actor);

    expect(tieDecisionRows($category)['A']->rank)->toBe(1)
        ->and(CompetitionStandingOverride::query()->where('competition_category_id', $category->getKey())->count())->toBe(2);
});

test('clearing the draw order makes the teams tied again', function (): void {
    [$category, $entries] = tieDecisionTiedPair();
    $service = app(CompetitionStandingOverrideService::class);
    $actor = tieDecisionActor();
    $service->decide(tieDecisionRows($category)['A'], [$entries['B']->getKey(), $entries['A']->getKey()], $actor);

    $service->clear(tieDecisionRows($category)['A'], $actor);
    $rows = tieDecisionRows($category);

    expect($rows['A']->is_tied)->toBeTrue()
        ->and($rows['B']->is_tied)->toBeTrue()
        ->and($rows['A']->decided_by_draw)->toBeFalse()
        ->and(CompetitionStandingOverride::query()->count())->toBe(0);
});

test('the draw order must list every tied team exactly once', function (array $pick): void {
    [$category, $entries] = tieDecisionTiedPair();
    $ids = array_map(fn (string $name): string => $entries[$name]->getKey(), $pick);

    expect(fn () => app(CompetitionStandingOverrideService::class)->decide(tieDecisionRows($category)['A'], $ids, tieDecisionActor()))
        ->toThrow(ValidationException::class, 'Urutan harus memuat semua tim yang seri, masing-masing satu kali.');
})->with([
    'one team missing' => [['A']],
    'duplicate team' => [['A', 'A']],
    'team that is not tied' => [['A', 'C']],
]);

test('a team that is not tied cannot be given an order', function (): void {
    [$category, $entries] = tieDecisionTiedPair();

    expect(fn () => app(CompetitionStandingOverrideService::class)->decide(tieDecisionRows($category)['C'], [$entries['C']->getKey()], tieDecisionActor()))
        ->toThrow(ValidationException::class, 'Tim ini tidak sedang seri.');
});

test('the draw order is kept per group', function (): void {
    $category = tieDecisionLeague();
    $groupOne = CompetitionGroup::factory()->for($category, 'category')->create(['name' => 'Group 1']);
    $groupTwo = CompetitionGroup::factory()->for($category, 'category')->create(['name' => 'Group 2']);
    $entries = [];
    foreach ([[$groupOne, 'A1'], [$groupOne, 'B1'], [$groupTwo, 'A2'], [$groupTwo, 'B2']] as [$group, $name]) {
        $entries[$name] = tieDecisionEntry($category, $name);
        DB::table('competition_group_entries')->insert([
            'id' => (string) Str::uuid(), 'competition_group_id' => $group->getKey(), 'competition_entry_id' => $entries[$name]->getKey(),
            'created_at' => now(), 'updated_at' => now(),
        ]);
    }
    foreach ([[$groupOne, 'A1', 'B1'], [$groupTwo, 'A2', 'B2']] as [$group, $home, $away]) {
        $match = CompetitionMatch::factory()->forCategory($category)->withDirectEntries($entries[$home], $entries[$away])->inGroup($group)->create();
        DB::table('matches')->where('id', $match->getKey())->update(['status' => CompetitionMatchStatus::Completed->value]);
        DB::table('match_results')->insert([
            'id' => (string) Str::uuid(), 'competition_match_id' => $match->getKey(), 'status' => 'confirmed',
            'home_score' => 1, 'away_score' => 1, 'decision_method' => 'regular_time', 'created_at' => now(), 'updated_at' => now(),
        ]);
    }
    app(StandingsService::class)->rebuildCategory($category);
    $groupOneRow = CompetitionStanding::query()->where('competition_group_id', $groupOne->getKey())->firstOrFail();

    app(CompetitionStandingOverrideService::class)->decide($groupOneRow, [$entries['B1']->getKey(), $entries['A1']->getKey()], tieDecisionActor());

    $rows = CompetitionStanding::query()->where('competition_category_id', $category->getKey())->get();

    expect($rows->where('competition_group_id', $groupOne->getKey())->every(fn (CompetitionStanding $row): bool => ! $row->is_tied))->toBeTrue()
        ->and($rows->where('competition_group_id', $groupTwo->getKey())->every(fn (CompetitionStanding $row): bool => $row->is_tied))->toBeTrue();
});

test('the draw order cannot change once the league has a champion', function (): void {
    [$category, $entries] = tieDecisionTiedPair();
    CompetitionCategory::query()->whereKey($category->getKey())->update(['finished_at' => now()]);

    expect(fn () => app(CompetitionStandingOverrideService::class)->decide(tieDecisionRows($category)['A'], [$entries['B']->getKey(), $entries['A']->getKey()], tieDecisionActor()))
        ->toThrow(ValidationException::class, 'Juara sudah ditetapkan. Buka kembali liga dulu sebelum mengubah urutan.');
});

test('the draw order cannot change after the competition is completed', function (): void {
    [$category, $entries] = tieDecisionTiedPair();
    Competition::query()->whereKey($category->competition_id)->update(['status' => CompetitionStatus::Completed->value]);

    expect(fn () => app(CompetitionStandingOverrideService::class)->decide(tieDecisionRows($category)['A'], [$entries['B']->getKey(), $entries['A']->getKey()], tieDecisionActor()))
        ->toThrow(ValidationException::class, 'Kompetisi sudah selesai. Urutan klasemen tidak bisa diubah.');
});

test('only organisers can record a draw order', function (): void {
    [$category, $entries] = tieDecisionTiedPair();

    expect(fn () => app(CompetitionStandingOverrideService::class)->decide(tieDecisionRows($category)['A'], [$entries['B']->getKey(), $entries['A']->getKey()], tieDecisionViewer()))
        ->toThrow(HttpException::class);
});

test('a decided top three lets the league be closed', function (): void {
    [$category, $entries] = tieDecisionTiedPair();
    $finish = app(CompetitionCategoryFinishService::class);
    $actor = tieDecisionActor();

    expect($finish->leagueFinishBlocker($category))->not->toBeNull();

    app(CompetitionStandingOverrideService::class)->decide(tieDecisionRows($category)['A'], [$entries['B']->getKey(), $entries['A']->getKey()], $actor);

    expect($finish->leagueFinishBlocker($category->refresh()))->toBeNull();

    $finished = $finish->finishLeague($category, $actor);

    expect($finished->champion_entry_id)->toBe($entries['B']->getKey())
        ->and($finished->runner_up_entry_id)->toBe($entries['A']->getKey())
        ->and($finished->third_place_entry_id)->toBe($entries['C']->getKey());
});
