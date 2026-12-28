<?php

use App\Enums\CompetitionBracketSourceOutcome;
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
use App\Models\LtsRole;
use App\Models\LtsUser;
use App\Models\Notification;
use App\Models\Tenant;
use App\Models\TournamentTeam;
use App\Services\CompetitionBracketService;
use App\Services\CompetitionEntryLifecycleService;
use App\Services\LtsAuthorizationSynchronizer;
use App\Services\MatchResultService;
use Illuminate\Validation\ValidationException;

function thirdActor(): LtsUser
{
    app(LtsAuthorizationSynchronizer::class)->sync();
    $actor = LtsUser::factory()->create();
    $actor->roles()->attach(LtsRole::query()->where('key', 'superadmin')->value('id'));

    return $actor;
}

/** @return array{CompetitionCategory, list<CompetitionEntry>} */
function thirdCup(int $teams, CompetitionTemplateFormat $format = CompetitionTemplateFormat::SingleMatch, bool $thirdPlace = true): array
{
    $competition = Competition::factory()->create(['type' => CompetitionType::Tournament]);
    $template = CompetitionTemplate::factory()->create(['format' => $format, 'is_active' => true]);
    $limit = 4;
    while ($limit < $teams) {
        $limit *= 2;
    }
    $category = CompetitionCategory::factory()->for($competition)->create([
        'competition_age_group_id' => CompetitionAgeGroup::query()->firstOrCreate(['age' => 12], ['name' => 'U12', 'is_active' => true])->getKey(),
        'competition_template_id' => $template->getKey(),
        'team_limit' => $limit,
        'has_third_place_match' => $thirdPlace,
    ]);
    Competition::query()->whereKey($competition->getKey())->update(['status' => CompetitionStatus::Registration->value]);

    $entries = [];
    foreach (array_slice(['A', 'B', 'C', 'D', 'E', 'F', 'G', 'H'], 0, $teams) as $name) {
        $tenant = Tenant::factory()->create(['name' => $name, 'status' => 'active']);
        $team = TournamentTeam::factory()->create(['tenant_id' => $tenant->getKey(), 'name' => $name . ' U12']);
        $entry = CompetitionEntry::factory()->create([
            'competition_category_id' => $category->getKey(),
            'tenant_id' => $tenant->getKey(),
            'tournament_team_id' => $team->getKey(),
            'display_name' => $name,
        ]);
        CompetitionEntry::query()->whereKey($entry->getKey())->update(['status' => CompetitionEntryStatus::Approved->value]);
        $entries[] = $entry->refresh();
    }

    return [$category->refresh(), $entries];
}

function thirdStart(CompetitionCategory $category, ?LtsUser $actor = null): CompetitionBracket
{
    $actor ??= thirdActor();
    $service = app(CompetitionBracketService::class);
    $bracket = $service->generate($category, $actor);
    $service->lock($bracket, $actor);
    Competition::query()->whereKey($category->competition_id)->update(['status' => CompetitionStatus::Active->value]);

    return $bracket->refresh();
}

/** @param array{int, int}|null $penalties */
function thirdPlay(CompetitionMatch $match, int $home, int $away, ?LtsUser $actor = null, ?array $penalties = null): void
{
    $actor ??= thirdActor();
    CompetitionMatch::query()->whereKey($match->getKey())->update(['status' => CompetitionMatchStatus::AwaitingResult->value]);
    $results = app(MatchResultService::class);
    $data = [
        'home_score' => $home,
        'away_score' => $away,
        'decision_method' => $penalties === null ? 'regular_time' : 'penalties',
        'discrepancy_reason' => 'Sesuai berita acara.',
    ];
    if ($penalties !== null) {
        $data['penalties_played'] = true;
        $data['home_penalty_score'] = $penalties[0];
        $data['away_penalty_score'] = $penalties[1];
    }
    $draft = $results->saveDraft($match->refresh(), $data, $actor);
    $results->confirm($draft, $actor);
}

/**
 * Plays a single-leg knockout tie so that its home side wins 1–0.
 */
function thirdWinHome(CompetitionBracketTie $tie, LtsUser $actor): void
{
    thirdPlay($tie->refresh()->matches()->firstOrFail(), 1, 0, $actor);
}

/** @return array{CompetitionCategory, CompetitionBracket, LtsUser} */
function thirdStartedFourTeamCup(bool $thirdPlace = true): array
{
    [$category] = thirdCup(4, thirdPlace: $thirdPlace);
    $actor = thirdActor();

    return [$category, thirdStart($category, $actor), $actor];
}

function thirdTie(CompetitionBracket $bracket, CompetitionRoundKind $kind, ?int $sortOrder = null, int $tieNumber = 1): CompetitionBracketTie
{
    return CompetitionBracketTie::query()
        ->where('competition_bracket_id', $bracket->getKey())
        ->where('tie_number', $tieNumber)
        ->whereHas('round', function ($query) use ($kind, $sortOrder): void {
            $query->where('kind', $kind->value);
            if ($sortOrder !== null) {
                $query->where('sort_order', $sortOrder);
            }
        })
        ->firstOrFail();
}

test('age groups offer a third place match by default', function (): void {
    $competition = Competition::factory()->create(['type' => CompetitionType::Tournament]);
    $template = CompetitionTemplate::factory()->create(['format' => CompetitionTemplateFormat::SingleMatch, 'is_active' => true]);
    $category = CompetitionCategory::factory()->for($competition)->create([
        'competition_age_group_id' => CompetitionAgeGroup::query()->firstOrCreate(['age' => 12], ['name' => 'U12', 'is_active' => true])->getKey(),
        'competition_template_id' => $template->getKey(),
        'team_limit' => 4,
    ]);

    expect($category->refresh()->has_third_place_match)->toBeTrue();
});

test('bracket slots come from the winner unless stated otherwise', function (): void {
    [$category] = thirdCup(2);
    $bracket = CompetitionBracket::query()->create([
        'competition_category_id' => $category->getKey(),
        'competition_template_id' => $category->competition_template_id,
        'status' => 'generated',
    ]);
    $round = CompetitionRound::factory()->for($category, 'category')->create(['name' => 'Final', 'sort_order' => 1]);
    $tie = CompetitionBracketTie::query()->create([
        'competition_bracket_id' => $bracket->getKey(),
        'competition_round_id' => $round->getKey(),
        'tie_number' => 1,
        'sort_order' => 1,
    ])->refresh();

    expect($tie->home_source_outcome)->toBe(CompetitionBracketSourceOutcome::Winner)
        ->and($tie->away_source_outcome)->toBe(CompetitionBracketSourceOutcome::Winner);
});

test('the third place option cannot change after the bracket exists', function (): void {
    [$category] = thirdCup(4);
    CompetitionBracket::query()->create([
        'competition_category_id' => $category->getKey(),
        'competition_template_id' => $category->competition_template_id,
        'status' => 'generated',
    ]);

    expect(fn () => $category->refresh()->update(['has_third_place_match' => false]))
        ->toThrow(ValidationException::class, 'Pilihan perebutan juara 3 tidak dapat diubah setelah bagan dibuat.');
});

test('a four team cup gets a third place round fed by the semifinal losers', function (): void {
    [$category] = thirdCup(4);
    $bracket = app(CompetitionBracketService::class)->generate($category, thirdActor());

    $placementRound = CompetitionRound::query()->where('competition_category_id', $category->getKey())
        ->where('kind', CompetitionRoundKind::Placement->value)->first();
    $finalOrder = CompetitionRound::query()->where('competition_category_id', $category->getKey())
        ->where('kind', CompetitionRoundKind::Knockout->value)->max('sort_order');
    $semis = CompetitionBracketTie::query()->where('competition_bracket_id', $bracket->getKey())
        ->whereHas('round', fn ($query) => $query->where('sort_order', 1))->orderBy('tie_number')->get();
    $thirdPlace = thirdTie($bracket, CompetitionRoundKind::Placement);

    expect($placementRound)->not->toBeNull()
        ->and($placementRound->name)->toBe('Perebutan Juara 3')
        ->and($placementRound->sort_order)->toBe((int) $finalOrder + 1)
        ->and($thirdPlace->home_source_tie_id)->toBe($semis[0]->getKey())
        ->and($thirdPlace->away_source_tie_id)->toBe($semis[1]->getKey())
        ->and($thirdPlace->home_source_outcome)->toBe(CompetitionBracketSourceOutcome::Loser)
        ->and($thirdPlace->away_source_outcome)->toBe(CompetitionBracketSourceOutcome::Loser)
        ->and($thirdPlace->home_entry_id)->toBeNull()
        ->and($thirdPlace->away_entry_id)->toBeNull()
        ->and($thirdPlace->matches()->count())->toBe(0);
});

test('no third place round when the option is off', function (): void {
    [$category] = thirdCup(4, thirdPlace: false);
    app(CompetitionBracketService::class)->generate($category, thirdActor());

    expect(CompetitionRound::query()->where('competition_category_id', $category->getKey())
        ->where('kind', CompetitionRoundKind::Placement->value)->exists())->toBeFalse();
});

test('no third place round with only three teams', function (): void {
    [$category] = thirdCup(3);
    app(CompetitionBracketService::class)->generate($category, thirdActor());

    expect(CompetitionRound::query()->where('competition_category_id', $category->getKey())
        ->where('kind', CompetitionRoundKind::Placement->value)->exists())->toBeFalse();
});

test('the final is a single match even in a two leg cup', function (): void {
    [$category] = thirdCup(4, CompetitionTemplateFormat::HomeAway);
    $actor = thirdActor();
    $bracket = thirdStart($category, $actor);

    foreach ([1, 2] as $number) {
        $semi = thirdTie($bracket, CompetitionRoundKind::Knockout, 1, $number);
        $legs = $semi->matches()->get();
        expect($legs)->toHaveCount(2);
        thirdPlay($legs[0], 1, 0, $actor);
        thirdPlay($legs[1]->refresh(), 0, 0, $actor);
    }

    expect(thirdTie($bracket, CompetitionRoundKind::Knockout, 2)->matches()->count())->toBe(1);
});

test('a legacy two leg final is still decided on aggregate', function (): void {
    [$category, $entries] = thirdCup(4, CompetitionTemplateFormat::HomeAway);
    [$a, $b, $c, $d] = $entries;
    $bracket = CompetitionBracket::query()->create([
        'competition_category_id' => $category->getKey(),
        'competition_template_id' => $category->competition_template_id,
        'status' => 'locked',
    ]);
    $semiRound = CompetitionRound::factory()->for($category, 'category')->create(['name' => 'Semifinal', 'sort_order' => 1]);
    $finalRound = CompetitionRound::factory()->for($category, 'category')->create(['name' => 'Final', 'sort_order' => 2]);
    $semiOne = CompetitionBracketTie::query()->create([
        'competition_bracket_id' => $bracket->getKey(), 'competition_round_id' => $semiRound->getKey(),
        'tie_number' => 1, 'sort_order' => 1, 'home_entry_id' => $a->getKey(), 'away_entry_id' => $b->getKey(),
        'winner_entry_id' => $a->getKey(), 'resolved_at' => now(),
    ]);
    $semiTwo = CompetitionBracketTie::query()->create([
        'competition_bracket_id' => $bracket->getKey(), 'competition_round_id' => $semiRound->getKey(),
        'tie_number' => 2, 'sort_order' => 2, 'home_entry_id' => $c->getKey(), 'away_entry_id' => $d->getKey(),
        'winner_entry_id' => $c->getKey(), 'resolved_at' => now(),
    ]);
    $final = CompetitionBracketTie::query()->create([
        'competition_bracket_id' => $bracket->getKey(), 'competition_round_id' => $finalRound->getKey(),
        'tie_number' => 1, 'sort_order' => 1, 'home_source_tie_id' => $semiOne->getKey(), 'away_source_tie_id' => $semiTwo->getKey(),
        'home_entry_id' => $a->getKey(), 'away_entry_id' => $c->getKey(),
    ]);
    $legs = collect([[1, $a, $c], [2, $c, $a]])->map(fn (array $leg): CompetitionMatch => CompetitionMatch::query()->create([
        'competition_category_id' => $category->getKey(),
        'competition_round_id' => $finalRound->getKey(),
        'competition_bracket_tie_id' => $final->getKey(),
        'leg_number' => $leg[0],
        'match_number' => 10 + $leg[0],
        'home_source_type' => 'direct',
        'home_entry_id' => $leg[1]->getKey(),
        'away_source_type' => 'direct',
        'away_entry_id' => $leg[2]->getKey(),
    ]));
    Competition::query()->whereKey($category->competition_id)->update(['status' => CompetitionStatus::Active->value]);
    $actor = thirdActor();

    thirdPlay($legs[0], 1, 0, $actor);
    expect($final->fresh()->winner_entry_id)->toBeNull();

    thirdPlay($legs[1], 1, 1, $actor);
    expect($final->fresh()->winner_entry_id)->toBe($a->getKey());
});

test('semifinal losers meet in the third place match', function (): void {
    [, $bracket, $actor] = thirdStartedFourTeamCup();
    $semiOne = thirdTie($bracket, CompetitionRoundKind::Knockout, 1, 1);
    $semiTwo = thirdTie($bracket, CompetitionRoundKind::Knockout, 1, 2);

    thirdWinHome($semiOne, $actor);
    thirdWinHome($semiTwo, $actor);

    $thirdPlace = thirdTie($bracket, CompetitionRoundKind::Placement);
    expect($thirdPlace->home_entry_id)->toBe($semiOne->away_entry_id)
        ->and($thirdPlace->away_entry_id)->toBe($semiTwo->away_entry_id)
        ->and($thirdPlace->matches()->count())->toBe(1);
});

test('the age group finishes only after the final and the third place match', function (): void {
    [$category, $bracket, $actor] = thirdStartedFourTeamCup();
    thirdWinHome(thirdTie($bracket, CompetitionRoundKind::Knockout, 1, 1), $actor);
    thirdWinHome(thirdTie($bracket, CompetitionRoundKind::Knockout, 1, 2), $actor);

    $final = thirdTie($bracket, CompetitionRoundKind::Knockout, 2);
    thirdWinHome($final, $actor);
    $category->refresh();

    expect($category->champion_entry_id)->toBe($final->home_entry_id)
        ->and($category->runner_up_entry_id)->toBe($final->away_entry_id)
        ->and($category->finished_at)->toBeNull();

    $thirdPlace = thirdTie($bracket, CompetitionRoundKind::Placement);
    thirdWinHome($thirdPlace, $actor);
    $category->refresh();

    expect($category->third_place_entry_id)->toBe($thirdPlace->home_entry_id)
        ->and($category->finished_at)->not->toBeNull()
        ->and($category->champion_entry_id)->toBe($final->home_entry_id);
});

test('SSBs hear about their titles only once third place is settled too', function (): void {
    [$category, $bracket, $actor] = thirdStartedFourTeamCup();
    CompetitionEntry::query()->where('competition_category_id', $category->getKey())->get()
        ->each(fn (CompetitionEntry $entry) => subscriptionAdmin((string) $entry->tenant_id));
    $titles = fn (): array => Notification::query()->where('type', 'competition_entry_podium')->get()
        ->map(fn (Notification $notification): string => (string) $notification->title_id)->sort()->values()->all();

    thirdWinHome(thirdTie($bracket, CompetitionRoundKind::Knockout, 1, 1), $actor);
    thirdWinHome(thirdTie($bracket, CompetitionRoundKind::Knockout, 1, 2), $actor);
    thirdWinHome(thirdTie($bracket, CompetitionRoundKind::Knockout, 2), $actor);

    expect($titles())->toBe([]);

    thirdWinHome(thirdTie($bracket, CompetitionRoundKind::Placement), $actor);

    expect($titles())->toBe(['Tim Anda meraih juara 1', 'Tim Anda meraih juara 2', 'Tim Anda meraih juara 3']);
});

test('a cup without a third place match finishes at the final', function (): void {
    [$category, $bracket, $actor] = thirdStartedFourTeamCup(thirdPlace: false);
    thirdWinHome(thirdTie($bracket, CompetitionRoundKind::Knockout, 1, 1), $actor);
    thirdWinHome(thirdTie($bracket, CompetitionRoundKind::Knockout, 1, 2), $actor);
    thirdWinHome(thirdTie($bracket, CompetitionRoundKind::Knockout, 2), $actor);
    $category->refresh();

    expect($category->finished_at)->not->toBeNull()
        ->and($category->third_place_entry_id)->toBeNull();
});

test('reopening a semifinal clears the third place slot', function (): void {
    [, $bracket, $actor] = thirdStartedFourTeamCup();
    $semiOne = thirdTie($bracket, CompetitionRoundKind::Knockout, 1, 1);
    thirdWinHome($semiOne, $actor);
    thirdWinHome(thirdTie($bracket, CompetitionRoundKind::Knockout, 1, 2), $actor);

    $result = $semiOne->matches()->firstOrFail()->result()->firstOrFail();
    app(MatchResultService::class)->reopen($result, 'Koreksi skor.', $actor);

    $thirdPlace = thirdTie($bracket, CompetitionRoundKind::Placement);
    expect($thirdPlace->home_entry_id)->toBeNull()
        ->and($thirdPlace->away_entry_id)->not->toBeNull()
        ->and($thirdPlace->matches()->count())->toBe(0);
});

test('reopening the third place result clears only third place', function (): void {
    [$category, $bracket, $actor] = thirdStartedFourTeamCup();
    thirdWinHome(thirdTie($bracket, CompetitionRoundKind::Knockout, 1, 1), $actor);
    thirdWinHome(thirdTie($bracket, CompetitionRoundKind::Knockout, 1, 2), $actor);
    thirdWinHome(thirdTie($bracket, CompetitionRoundKind::Knockout, 2), $actor);
    $thirdPlace = thirdTie($bracket, CompetitionRoundKind::Placement);
    thirdWinHome($thirdPlace, $actor);
    $champion = $category->refresh()->champion_entry_id;
    $runnerUp = $category->runner_up_entry_id;

    $result = $thirdPlace->matches()->firstOrFail()->result()->firstOrFail();
    app(MatchResultService::class)->reopen($result, 'Koreksi skor.', $actor);
    $category->refresh();

    expect($category->third_place_entry_id)->toBeNull()
        ->and($category->finished_at)->toBeNull()
        ->and($category->champion_entry_id)->toBe($champion)
        ->and($category->runner_up_entry_id)->toBe($runnerUp);
});

test('a disqualified semifinal loser does not play for third place', function (): void {
    [, $bracket, $actor] = thirdStartedFourTeamCup();
    $semiOne = thirdTie($bracket, CompetitionRoundKind::Knockout, 1, 1);
    $semiTwo = thirdTie($bracket, CompetitionRoundKind::Knockout, 1, 2);
    $disqualified = CompetitionEntry::query()->findOrFail($semiOne->away_entry_id);

    app(CompetitionEntryLifecycleService::class)->disqualify($disqualified, $actor, 'Pelanggaran berat.');
    thirdWinHome($semiTwo, $actor);

    $thirdPlace = thirdTie($bracket, CompetitionRoundKind::Placement);
    expect($thirdPlace->winner_entry_id)->toBe($semiTwo->away_entry_id)
        ->and($thirdPlace->matches()->count())->toBe(0);
});

test('a team disqualified after the other semifinal is played still forfeits third place', function (): void {
    [, $bracket, $actor] = thirdStartedFourTeamCup();
    $semiOne = thirdTie($bracket, CompetitionRoundKind::Knockout, 1, 1);
    $semiTwo = thirdTie($bracket, CompetitionRoundKind::Knockout, 1, 2);
    thirdWinHome($semiTwo, $actor);
    $disqualified = CompetitionEntry::query()->findOrFail($semiOne->away_entry_id);

    app(CompetitionEntryLifecycleService::class)->disqualify($disqualified, $actor, 'Pelanggaran berat.');

    $thirdPlace = thirdTie($bracket, CompetitionRoundKind::Placement);
    expect($thirdPlace->winner_entry_id)->toBe($semiTwo->away_entry_id)
        ->and($thirdPlace->matches()->count())->toBe(0);
});
