<?php

use App\Enums\CompetitionEntryStatus;
use App\Enums\CompetitionMatchStatus;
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
use App\Models\LtsRole;
use App\Models\LtsUser;
use App\Models\Notification;
use App\Models\Tenant;
use App\Models\TournamentTeam;
use App\Services\CompetitionBracketService;
use App\Services\CompetitionCategoryFinishService;
use App\Services\CompetitionLifecycleService;
use App\Services\LtsAuthorizationSynchronizer;
use App\Services\MatchResultService;
use Illuminate\Validation\ValidationException;

function champActor(): LtsUser
{
    app(LtsAuthorizationSynchronizer::class)->sync();
    $actor = LtsUser::factory()->create();
    $actor->roles()->attach(LtsRole::query()->where('key', 'superadmin')->value('id'));

    return $actor;
}

function champCategory(CompetitionType $type, CompetitionStatus $status = CompetitionStatus::Active): CompetitionCategory
{
    $competition = Competition::factory()->create(['type' => $type]);
    $template = CompetitionTemplate::factory()->create([
        'format' => $type === CompetitionType::League ? CompetitionTemplateFormat::LeagueSingleRound : CompetitionTemplateFormat::SingleMatch,
        'is_active' => true,
    ]);
    $category = CompetitionCategory::factory()->for($competition)->create([
        'competition_age_group_id' => CompetitionAgeGroup::query()->firstOrCreate(['age' => 12], ['name' => 'U12', 'is_active' => true])->getKey(),
        'competition_template_id' => $template->getKey(),
        'team_limit' => 8,
    ]);
    Competition::query()->whereKey($competition->getKey())->update(['status' => $status->value]);

    return $category->refresh();
}

function champEntry(CompetitionCategory $category, string $name): CompetitionEntry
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

function champLeagueMatch(CompetitionCategory $category, CompetitionEntry $home, CompetitionEntry $away): CompetitionMatch
{
    static $number = 100;

    return CompetitionMatch::factory()->create([
        'competition_category_id' => $category->getKey(),
        'home_entry_id' => $home->getKey(),
        'away_entry_id' => $away->getKey(),
        'match_number' => ++$number,
    ]);
}

function champPlay(CompetitionMatch $match, int $homeScore, int $awayScore, LtsUser $actor): void
{
    CompetitionMatch::query()->whereKey($match->getKey())->update(['status' => CompetitionMatchStatus::AwaitingResult->value]);
    $results = app(MatchResultService::class);
    $draft = $results->saveDraft($match->refresh(), [
        'home_score' => $homeScore,
        'away_score' => $awayScore,
        'decision_method' => 'regular_time',
        'discrepancy_reason' => 'Sesuai berita acara.',
    ], $actor);
    $results->confirm($draft, $actor);
}

/** @return array{CompetitionCategory, array<string, CompetitionEntry>, array<string, CompetitionBracketTie>} */
function champCupBracket(): array
{
    $category = champCategory(CompetitionType::Tournament, CompetitionStatus::Registration);
    $entries = collect(['A', 'B', 'C', 'D'])->mapWithKeys(fn (string $name): array => [$name => champEntry($category, $name)])->all();
    $bracket = CompetitionBracket::query()->create([
        'competition_category_id' => $category->getKey(),
        'competition_template_id' => $category->competition_template_id,
        'status' => 'locked',
    ]);
    $semiRound = CompetitionRound::factory()->for($category, 'category')->create(['name' => 'Semifinal', 'sort_order' => 1]);
    $finalRound = CompetitionRound::factory()->for($category, 'category')->create(['name' => 'Final', 'sort_order' => 2]);
    $tie = fn (CompetitionRound $round, int $number, array $attributes): CompetitionBracketTie => CompetitionBracketTie::query()->create([
        'competition_bracket_id' => $bracket->getKey(),
        'competition_round_id' => $round->getKey(),
        'tie_number' => $number,
        'sort_order' => $number,
        ...$attributes,
    ]);
    $semiOne = $tie($semiRound, 1, ['home_entry_id' => $entries['A']->getKey(), 'away_entry_id' => $entries['B']->getKey()]);
    $semiTwo = $tie($semiRound, 2, ['home_entry_id' => $entries['C']->getKey(), 'away_entry_id' => $entries['D']->getKey()]);
    $final = $tie($finalRound, 1, ['home_source_tie_id' => $semiOne->getKey(), 'away_source_tie_id' => $semiTwo->getKey()]);

    foreach ([$semiOne, $semiTwo] as $semi) {
        CompetitionMatch::query()->create([
            'competition_category_id' => $category->getKey(),
            'competition_round_id' => $semiRound->getKey(),
            'competition_bracket_tie_id' => $semi->getKey(),
            'leg_number' => 1,
            'match_number' => $semi->tie_number,
            'home_source_type' => 'direct',
            'home_entry_id' => $semi->home_entry_id,
            'away_source_type' => 'direct',
            'away_entry_id' => $semi->away_entry_id,
        ]);
    }
    Competition::query()->whereKey($category->competition_id)->update(['status' => CompetitionStatus::Active->value]);

    return [$category->refresh(), $entries, ['semiOne' => $semiOne, 'semiTwo' => $semiTwo, 'final' => $final]];
}

function champTieMatch(CompetitionBracketTie $tie): CompetitionMatch
{
    return CompetitionMatch::query()->where('competition_bracket_tie_id', $tie->getKey())->orderBy('leg_number')->firstOrFail();
}

/** @return array{CompetitionCategory, array<string, CompetitionEntry>, LtsUser} */
function champFinishedCupFinal(): array
{
    $actor = champActor();
    [$category, $entries, $ties] = champCupBracket();
    champPlay(champTieMatch($ties['semiOne']), 2, 0, $actor);
    champPlay(champTieMatch($ties['semiTwo']), 1, 0, $actor);
    champPlay(champTieMatch($ties['final']->refresh()), 0, 3, $actor);

    return [$category->refresh(), $entries, $actor];
}

/**
 * Four teams, every pairing played once: A 9 pts, B 6, C 3, D 0.
 *
 * @return array{CompetitionCategory, array<string, CompetitionEntry>, LtsUser, list<CompetitionMatch>}
 */
function champPlayedLeague(int $leaveUnplayed = 0): array
{
    $actor = champActor();
    $category = champCategory(CompetitionType::League);
    $entries = collect(['A', 'B', 'C', 'D'])->mapWithKeys(fn (string $name): array => [$name => champEntry($category, $name)])->all();
    $pairs = [['A', 'B'], ['A', 'C'], ['A', 'D'], ['B', 'C'], ['B', 'D'], ['C', 'D']];
    $matches = [];

    foreach ($pairs as $index => [$home, $away]) {
        $match = champLeagueMatch($category, $entries[$home], $entries[$away]);
        $matches[] = $match;

        if ($index < count($pairs) - $leaveUnplayed) {
            champPlay($match, 2, 1, $actor);
        }
    }

    return [$category->refresh(), $entries, $actor, $matches];
}

test('confirming the final records champion and runner-up', function (): void {
    [$category, $entries] = champFinishedCupFinal();

    expect($category->champion_entry_id)->toBe($entries['C']->getKey())
        ->and($category->runner_up_entry_id)->toBe($entries['A']->getKey())
        ->and($category->third_place_entry_id)->toBeNull()
        ->and($category->isFinished())->toBeTrue();
});

test('confirming a semifinal does not record a champion', function (): void {
    $actor = champActor();
    [$category, , $ties] = champCupBracket();

    champPlay(champTieMatch($ties['semiOne']), 2, 0, $actor);

    expect($category->refresh()->champion_entry_id)->toBeNull()
        ->and($category->isFinished())->toBeFalse();
});

test('reopening the final result clears the champion', function (): void {
    [$category, , $actor] = champFinishedCupFinal();
    $final = CompetitionMatch::query()->where('competition_category_id', $category->getKey())->orderByDesc('match_number')->firstOrFail();

    app(MatchResultService::class)->reopen($final->result, 'Salah input skor.', $actor);

    $category->refresh();
    expect($category->champion_entry_id)->toBeNull()
        ->and($category->runner_up_entry_id)->toBeNull()
        ->and($category->isFinished())->toBeFalse();
});

test('a final won by disqualification still records the champion', function (): void {
    $actor = champActor();
    [$category, $entries, $ties] = champCupBracket();
    champPlay(champTieMatch($ties['semiOne']), 2, 0, $actor);
    champPlay(champTieMatch($ties['semiTwo']), 1, 0, $actor);

    app(CompetitionBracketService::class)->forceTieWinner($ties['final']->refresh(), $entries['A']);

    expect($category->refresh()->champion_entry_id)->toBe($entries['A']->getKey())
        ->and($category->runner_up_entry_id)->toBe($entries['C']->getKey());
});

test('finishing a league takes the top three from the standings', function (): void {
    [$category, $entries, $actor] = champPlayedLeague();

    $finished = app(CompetitionCategoryFinishService::class)->finishLeague($category, $actor);

    expect($finished->champion_entry_id)->toBe($entries['A']->getKey())
        ->and($finished->runner_up_entry_id)->toBe($entries['B']->getKey())
        ->and($finished->third_place_entry_id)->toBe($entries['C']->getKey())
        ->and($finished->finished_by_lts_user_id)->toBe($actor->getKey())
        ->and($finished->isFinished())->toBeTrue();
});

test('a league with two teams has no third place', function (): void {
    $actor = champActor();
    $category = champCategory(CompetitionType::League);
    $home = champEntry($category, 'A');
    $away = champEntry($category, 'B');
    champPlay(champLeagueMatch($category, $home, $away), 1, 0, $actor);

    $finished = app(CompetitionCategoryFinishService::class)->finishLeague($category->refresh(), $actor);

    expect($finished->champion_entry_id)->toBe($home->getKey())
        ->and($finished->runner_up_entry_id)->toBe($away->getKey())
        ->and($finished->third_place_entry_id)->toBeNull();
});

test('finishing a league is blocked while results are missing', function (): void {
    [$category, , $actor] = champPlayedLeague(leaveUnplayed: 1);
    $service = app(CompetitionCategoryFinishService::class);

    expect($service->leagueFinishBlocker($category))->toBe('Masih ada 1 pertandingan yang belum punya hasil resmi.')
        ->and(fn () => $service->finishLeague($category, $actor))->toThrow(ValidationException::class);
});

test('a cancelled league match does not block finishing', function (): void {
    [$category, $entries, $actor, $matches] = champPlayedLeague(leaveUnplayed: 1);
    CompetitionMatch::query()->whereKey($matches[5]->getKey())->update(['status' => CompetitionMatchStatus::Cancelled->value]);
    champPlay(champLeagueMatch($category, $entries['C'], $entries['D']), 1, 0, $actor);

    expect(app(CompetitionCategoryFinishService::class)->leagueFinishBlocker($category))->toBeNull();
});

test('finishing a league is blocked by a tie in the top three but not by a tie lower down', function (): void {
    $actor = champActor();
    $category = champCategory(CompetitionType::League);
    $teams = collect(['A', 'B', 'C', 'D'])->mapWithKeys(fn (string $name): array => [$name => champEntry($category, $name)])->all();
    champPlay(champLeagueMatch($category, $teams['A'], $teams['B']), 1, 1, $actor);
    champPlay(champLeagueMatch($category, $teams['C'], $teams['D']), 1, 1, $actor);
    $service = app(CompetitionCategoryFinishService::class);

    expect($service->leagueFinishBlocker($category->refresh()))->toBe('Ada tim dengan nilai sama persis di peringkat 1–3. Putuskan urutannya di menu Klasemen.');

    $lowerCategory = champCategory(CompetitionType::League);
    $lower = collect(['A', 'B', 'C', 'D', 'E', 'F'])->mapWithKeys(fn (string $name): array => [$name => champEntry($lowerCategory, $name)])->all();
    champPlay(champLeagueMatch($lowerCategory, $lower['A'], $lower['B']), 1, 0, $actor);
    champPlay(champLeagueMatch($lowerCategory, $lower['A'], $lower['C']), 1, 0, $actor);
    champPlay(champLeagueMatch($lowerCategory, $lower['B'], $lower['C']), 1, 0, $actor);
    champPlay(champLeagueMatch($lowerCategory, $lower['C'], $lower['D']), 1, 0, $actor);
    champPlay(champLeagueMatch($lowerCategory, $lower['E'], $lower['F']), 0, 0, $actor);

    expect($service->leagueFinishBlocker($lowerCategory->refresh()))->toBeNull();
});

test('reopening a league result after finishing clears the champion', function (): void {
    [$category, , $actor, $matches] = champPlayedLeague();
    app(CompetitionCategoryFinishService::class)->finishLeague($category, $actor);

    app(MatchResultService::class)->reopen($matches[0]->refresh()->result, 'Koreksi skor.', $actor);

    expect($category->refresh()->isFinished())->toBeFalse()
        ->and($category->champion_entry_id)->toBeNull();
});

test('a finished league can be reopened until the competition is completed', function (): void {
    [$category, , $actor] = champPlayedLeague();
    $service = app(CompetitionCategoryFinishService::class);
    $service->finishLeague($category, $actor);

    expect($service->reopenLeague($category->refresh(), $actor)->isFinished())->toBeFalse();

    $service->finishLeague($category->refresh(), $actor);
    Competition::query()->whereKey($category->competition_id)->update(['status' => CompetitionStatus::Completed->value]);

    expect(fn () => $service->reopenLeague($category->refresh(), $actor))
        ->toThrow(ValidationException::class, 'Kompetisi sudah selesai. Liga tidak bisa dibuka kembali.');
});

test('a competition cannot be completed while an age group has no champion', function (): void {
    [$category] = champPlayedLeague();

    expect(fn () => app(CompetitionLifecycleService::class)->transition($category->competition, CompetitionStatus::Completed))
        ->toThrow(ValidationException::class, 'Tetapkan juara setiap kelompok usia sebelum menyelesaikan kompetisi: U12.');
});

test('a competition completes once every age group has a champion', function (): void {
    [$category, , $actor] = champPlayedLeague();
    app(CompetitionCategoryFinishService::class)->finishLeague($category, $actor);

    $competition = app(CompetitionLifecycleService::class)->transition($category->competition->refresh(), CompetitionStatus::Completed);

    expect($competition->status)->toBe(CompetitionStatus::Completed);
});

test('an active age group with fewer than two approved teams does not block completion', function (): void {
    [$category, , $actor] = champPlayedLeague();
    app(CompetitionCategoryFinishService::class)->finishLeague($category, $actor);
    $emptyCategory = CompetitionCategory::factory()->for($category->competition)->create([
        'competition_age_group_id' => CompetitionAgeGroup::factory()->create(['age' => 14, 'name' => 'U14', 'is_active' => true])->getKey(),
    ]);
    champEntry($emptyCategory, 'Solo');

    $competition = app(CompetitionLifecycleService::class)->transition($category->competition->refresh(), CompetitionStatus::Completed);

    expect($competition->status)->toBe(CompetitionStatus::Completed);
});

test('a cup category cannot be finished as a league', function (): void {
    $category = champCategory(CompetitionType::Tournament);

    expect(app(CompetitionCategoryFinishService::class)->leagueFinishBlocker($category))->toBe('Tutup liga hanya untuk format Liga.');
});

/** @return array<string, list<string>> Podium titles received, keyed by SSB name. */
function champPodiumTitles(array $entries): array
{
    return collect($entries)->map(fn (CompetitionEntry $entry): array => Notification::query()
        ->where('tenant_id', $entry->tenant_id)->where('type', 'competition_entry_podium')->get()
        ->map(fn (Notification $notification): string => (string) $notification->title_id)->all())->filter()->all();
}

test('a finished league tells each SSB on the podium its place once', function (): void {
    [$category, $entries, $actor] = champPlayedLeague();
    collect($entries)->each(fn (CompetitionEntry $entry) => subscriptionAdmin((string) $entry->tenant_id));

    app(CompetitionCategoryFinishService::class)->finishLeague($category, $actor);

    expect(champPodiumTitles($entries))->toBe([
        'A' => ['Tim Anda meraih juara 1'],
        'B' => ['Tim Anda meraih juara 2'],
        'C' => ['Tim Anda meraih juara 3'],
    ]);
});

test('a cup final tells the finalists and repeating the same podium stays silent', function (): void {
    $actor = champActor();
    [, $entries, $ties] = champCupBracket();
    collect($entries)->each(fn (CompetitionEntry $entry) => subscriptionAdmin((string) $entry->tenant_id));
    champPlay(champTieMatch($ties['semiOne']), 2, 0, $actor);
    champPlay(champTieMatch($ties['semiTwo']), 1, 0, $actor);
    champPlay(champTieMatch($ties['final']->refresh()), 0, 3, $actor);

    app(CompetitionCategoryFinishService::class)->syncKnockoutPodium($ties['final']->refresh());

    expect(champPodiumTitles($entries))->toBe([
        'A' => ['Tim Anda meraih juara 2'],
        'C' => ['Tim Anda meraih juara 1'],
    ]);
});
