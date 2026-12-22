<?php

use App\Enums\CompetitionMatchStatus;
use App\Enums\CompetitionStatus;
use App\Enums\CompetitionType;
use App\Filament\Lts\Resources\Matches\CompetitionMatches\Pages\ViewCompetitionMatchOperations;
use App\Models\Competition;
use App\Models\CompetitionCategory;
use App\Models\CompetitionEntry;
use App\Models\CompetitionMatch;
use App\Models\CompetitionPlayerStatistic;
use App\Models\CompetitionRoster;
use App\Models\CompetitionRound;
use App\Models\LtsPermission;
use App\Models\LtsRole;
use App\Models\LtsUser;
use App\Models\MatchResult;
use App\Services\CompetitionEntryLifecycleService;
use App\Services\CompetitionLifecycleService;
use App\Services\CompetitionMatchService;
use App\Services\CompetitionRosterService;
use App\Services\LtsAuthorizationSynchronizer;
use App\Services\MatchEventService;
use App\Services\MatchLineupService;
use App\Services\MatchLiveSnapshotService;
use App\Services\MatchResultService;
use App\Services\PlayerStatisticsService;
use App\Support\LtsPermissionCatalog;
use Filament\Facades\Filament;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Symfony\Component\HttpKernel\Exception\HttpException;

it('only enters completed through the official result phase and allows controlled reopening', function (): void {
    expect(CompetitionMatchStatus::AwaitingResult->canTransitionTo(CompetitionMatchStatus::Completed))->toBeTrue()
        ->and(CompetitionMatchStatus::Completed->canTransitionTo(CompetitionMatchStatus::AwaitingResult))->toBeFalse()
        ->and(CompetitionMatchStatus::Draft->canTransitionTo(CompetitionMatchStatus::Completed))->toBeFalse();
});

it('switches the shared match snapshot from provisional to official when a result is confirmed', function (): void {
    [$match, $actor] = task14AwaitingFixture(withGoalEvent: true);
    $snapshots = app(MatchLiveSnapshotService::class);
    $provisional = $snapshots->forMatch($match);

    expect($provisional['score_state'])->toBe('provisional')
        ->and($provisional['home']['score'])->toBe(1)
        ->and($provisional['away']['score'])->toBe(0)
        ->and($provisional['polling_required'])->toBeTrue();

    $results = app(MatchResultService::class);
    $draft = $results->saveDraft($match, [
        'home_score' => 2,
        'away_score' => 1,
        'decision_method' => 'regular_time',
        'discrepancy_reason' => 'Hasil resmi diverifikasi dengan berita acara wasit.',
    ], $actor);
    $results->confirm($draft, $actor);
    $official = $snapshots->forMatch($match->fresh());

    expect($official['score_state'])->toBe('official')
        ->and($official['score_label'])->toBe('Hasil resmi')
        ->and($official['home']['score'])->toBe(2)
        ->and($official['away']['score'])->toBe(1)
        ->and($official['polling_required'])->toBeFalse();
});

it('saves a draft only after the match awaits a result and ignores forged status input', function (): void {
    [$match, $actor] = task14AwaitingFixture();
    expect(MatchResult::query()->where('competition_match_id', $match->getKey())->exists())->toBeFalse();

    $result = app(MatchResultService::class)->saveDraft($match, [
        'home_score' => 2,
        'away_score' => 1,
        'decision_method' => 'regular_time',
        'status' => 'confirmed',
    ], $actor);

    expect($result->status->value)->toBe('draft')
        ->and($match->refresh()->status)->toBe(CompetitionMatchStatus::AwaitingResult)
        ->and($match->getAttributes())->not->toHaveKey('home_score');
});

it('rejects result drafts before a match enters awaiting result', function (): void {
    [$match, $actor, $category, , , $third, $fourth] = task14AwaitingFixture();
    $scheduled = app(CompetitionMatchService::class)->createDraft(
        $category,
        5,
        null,
        null,
        ['source_type' => 'direct', 'entry_id' => $third->getKey()],
        ['source_type' => 'direct', 'entry_id' => $fourth->getKey()],
        $actor
    );
    $scheduled = app(CompetitionMatchService::class)->schedule($scheduled, now()->addDays(2), null, null, $actor);

    expect(fn () => app(MatchResultService::class)->saveDraft($scheduled, [
        'home_score' => 0,
        'away_score' => 0,
        'decision_method' => 'regular_time',
    ], $actor))->toThrow(ValidationException::class);
});

it('requires a discrepancy reason before confirming an official score that differs from events', function (): void {
    [$match, $actor] = task14AwaitingFixture();
    $service = app(MatchResultService::class);
    $result = $service->saveDraft($match, [
        'home_score' => 2,
        'away_score' => 1,
        'decision_method' => 'regular_time',
    ], $actor);

    expect(fn () => $service->confirm($result, $actor))->toThrow(ValidationException::class);

    $result = $service->saveDraft($match, [
        'home_score' => 2,
        'away_score' => 1,
        'decision_method' => 'regular_time',
        'discrepancy_reason' => 'Lembar hasil wasit telah diperiksa.',
    ], $actor);
    $confirmed = $service->confirm($result, $actor);

    expect($confirmed->status->value)->toBe('confirmed')
        ->and($confirmed->confirmed_by_lts_user_id)->toBe($actor->getKey())
        ->and($match->refresh()->status)->toBe(CompetitionMatchStatus::Completed)
        ->and($confirmed->outcome()->value)->toBe('home_win');
});

it('requires a valid unequal penalty tally only for penalty decisions', function (): void {
    [$match, $actor] = task14AwaitingFixture();
    $service = app(MatchResultService::class);

    expect(fn () => $service->saveDraft($match, [
        'home_score' => 1,
        'away_score' => 1,
        'decision_method' => 'penalties',
        'home_penalty_score' => 4,
        'away_penalty_score' => 4,
    ], $actor))->toThrow(ValidationException::class);

    expect(fn () => $service->saveDraft($match, [
        'home_score' => 1,
        'away_score' => 0,
        'decision_method' => 'regular_time',
        'home_penalty_score' => 1,
        'away_penalty_score' => null,
    ], $actor))->toThrow(ValidationException::class);
});

it('uses an unequal penalty tally to derive the official winner while keeping the base score tied', function (): void {
    [$match, $actor] = task14AwaitingFixture();
    $service = app(MatchResultService::class);
    $result = $service->saveDraft($match, [
        'home_score' => 1,
        'away_score' => 1,
        'decision_method' => 'penalties',
        'home_penalty_score' => 5,
        'away_penalty_score' => 4,
        'discrepancy_reason' => 'Hasil telah diperiksa dengan lembar wasit.',
    ], $actor);

    expect($service->confirm($result, $actor)->outcome()->value)->toBe('home_win')
        ->and($result->refresh()->home_score)->toBe(1)
        ->and($result->away_score)->toBe(1)
        ->and($result->home_penalty_score)->toBe(5);
});

it('does not confirm a draw when a downstream bracket slot requires a winner or loser', function (): void {
    [$match, $actor, $category, $home, $away, $third, , , $nextRound] = task14AwaitingFixture();
    $dependent = app(CompetitionMatchService::class)->createDraft(
        $category,
        2,
        null,
        $nextRound,
        ['source_type' => 'winner', 'source_match_id' => $match->getKey()],
        ['source_type' => 'direct', 'entry_id' => $third->getKey()],
        $actor
    );
    $result = app(MatchResultService::class)->saveDraft($match, [
        'home_score' => 0,
        'away_score' => 0,
        'decision_method' => 'regular_time',
    ], $actor);

    expect(fn () => app(MatchResultService::class)->confirm($result, $actor))->toThrow(ValidationException::class)
        ->and($match->refresh()->status)->toBe(CompetitionMatchStatus::AwaitingResult)
        ->and($result->refresh()->status->value)->toBe('draft')
        ->and($dependent->refresh()->home_entry_id)->toBeNull();
});

it('rolls back result confirmation when bracket resolution creates a participant collision', function (): void {
    [$match, $actor, $category, $home, , , , , $nextRound] = task14AwaitingFixture();
    $dependent = app(CompetitionMatchService::class)->createDraft(
        $category,
        2,
        null,
        $nextRound,
        ['source_type' => 'winner', 'source_match_id' => $match->getKey()],
        ['source_type' => 'direct', 'entry_id' => $home->getKey()],
        $actor
    );
    $result = app(MatchResultService::class)->saveDraft($match, [
        'home_score' => 1,
        'away_score' => 0,
        'decision_method' => 'regular_time',
        'discrepancy_reason' => 'Hasil diperiksa terhadap lembar wasit.',
    ], $actor);

    expect(fn () => app(MatchResultService::class)->confirm($result, $actor))->toThrow(ValidationException::class)
        ->and($match->refresh()->status)->toBe(CompetitionMatchStatus::AwaitingResult)
        ->and($result->refresh()->status->value)->toBe('draft')
        ->and($dependent->refresh()->home_entry_id)->toBeNull();
});

it('resolves bracket winner and loser slots from a confirmed official outcome', function (): void {
    [$match, $actor, $category, $home, $away, $third, $fourth, $sourceRound, $nextRound] = task14AwaitingFixture();
    $matches = app(CompetitionMatchService::class);
    $winnerFixture = $matches->createDraft(
        $category,
        2,
        null,
        $nextRound,
        ['source_type' => 'winner', 'source_match_id' => $match->getKey()],
        ['source_type' => 'direct', 'entry_id' => $third->getKey()],
        $actor
    );
    $loserFixture = $matches->createDraft(
        $category,
        3,
        null,
        $nextRound,
        ['source_type' => 'loser', 'source_match_id' => $match->getKey()],
        ['source_type' => 'direct', 'entry_id' => $fourth->getKey()],
        $actor
    );
    $winnerFixture = $matches->schedule($winnerFixture, now()->addDay(), null, null, $actor);
    $loserFixture = $matches->schedule($loserFixture, now()->addDay(), null, null, $actor);

    $result = app(MatchResultService::class)->saveDraft($match, [
        'home_score' => 2,
        'away_score' => 0,
        'decision_method' => 'regular_time',
        'discrepancy_reason' => 'Lembar hasil wasit telah diperiksa.',
    ], $actor);
    app(MatchResultService::class)->confirm($result, $actor);

    expect($winnerFixture->refresh()->home_entry_id)->toBe($home->getKey())
        ->and($loserFixture->refresh()->home_entry_id)->toBe($away->getKey())
        ->and($winnerFixture->home_source_match_id)->toBe($match->getKey());
});

it('reopens a confirmed result and clears only safe downstream resolved slots', function (): void {
    [$match, $actor, $category, $home, $away, $third, $fourth, $sourceRound, $nextRound] = task14AwaitingFixture();
    $dependent = app(CompetitionMatchService::class)->createDraft(
        $category,
        2,
        null,
        $nextRound,
        ['source_type' => 'winner', 'source_match_id' => $match->getKey()],
        ['source_type' => 'direct', 'entry_id' => $third->getKey()],
        $actor
    );
    $resultService = app(MatchResultService::class);
    $result = $resultService->saveDraft($match, [
        'home_score' => 2,
        'away_score' => 0,
        'decision_method' => 'regular_time',
        'discrepancy_reason' => 'Lembar hasil wasit telah diperiksa.',
    ], $actor);
    $resultId = $result->getKey();
    $resultService->confirm($result, $actor);

    $reopened = $resultService->reopen($result->refresh(), 'Koreksi berita acara.', $actor);

    expect($reopened->status->value)->toBe('draft')
        ->and($reopened->reopen_reason)->toBe('Koreksi berita acara.')
        ->and($match->refresh()->status)->toBe(CompetitionMatchStatus::AwaitingResult)
        ->and($dependent->refresh()->home_entry_id)->toBeNull()
        ->and($dependent->home_source_match_id)->toBe($match->getKey())
        ->and($dependent->away_entry_id)->toBe($third->getKey());

    $corrected = $resultService->saveDraft($match, [
        'home_score' => 0,
        'away_score' => 1,
        'decision_method' => 'regular_time',
        'discrepancy_reason' => 'Koreksi berdasarkan berita acara yang ditandatangani.',
    ], $actor);
    $resultService->confirm($corrected, $actor);

    expect($corrected->getKey())->toBe($resultId)
        ->and($corrected->refresh()->status->value)->toBe('confirmed')
        ->and($dependent->refresh()->home_entry_id)->toBe($away->getKey());
});

it('blocks reopening when a downstream match already has a lineup', function (): void {
    [$match, $actor, $category, $home, , $third, , , $nextRound, $thirdRoster] = task14AwaitingFixture();
    $dependent = app(CompetitionMatchService::class)->createDraft(
        $category,
        2,
        null,
        $nextRound,
        ['source_type' => 'winner', 'source_match_id' => $match->getKey()],
        ['source_type' => 'direct', 'entry_id' => $third->getKey()],
        $actor
    );
    $dependent = app(CompetitionMatchService::class)->schedule($dependent, now()->addDay(), null, null, $actor);
    $resultService = app(MatchResultService::class);
    $result = $resultService->saveDraft($match, [
        'home_score' => 1,
        'away_score' => 0,
        'decision_method' => 'regular_time',
        'discrepancy_reason' => 'Hasil diperiksa terhadap lembar wasit.',
    ], $actor);
    $resultService->confirm($result, $actor);
    app(MatchLineupService::class)->add($dependent, $thirdRoster, 'starter', false, 1, $actor);

    expect(fn () => $resultService->reopen($result->refresh(), 'Perlu koreksi.', $actor))->toThrow(ValidationException::class)
        ->and($match->refresh()->status)->toBe(CompetitionMatchStatus::Completed)
        ->and($result->refresh()->status->value)->toBe('confirmed')
        ->and($dependent->refresh()->home_entry_id)->toBe($home->getKey());
});

it('blocks competition completion while a non-cancelled match lacks an official result', function (): void {
    [$match, $actor, $category] = task14AwaitingFixture();
    $competition = $category->competition;

    expect(fn () => app(CompetitionLifecycleService::class)->transition($competition, CompetitionStatus::Completed))
        ->toThrow(ValidationException::class);
});

it('ignores cancelled matches when completing a competition', function (): void {
    [$match, $actor, $category, , , $third, $fourth] = task14AwaitingFixture();
    $result = app(MatchResultService::class)->saveDraft($match, [
        'home_score' => 0,
        'away_score' => 0,
        'decision_method' => 'regular_time',
    ], $actor);
    app(MatchResultService::class)->confirm($result, $actor);
    $cancelled = app(CompetitionMatchService::class)->createDraft(
        $category,
        6,
        null,
        null,
        ['source_type' => 'direct', 'entry_id' => $third->getKey()],
        ['source_type' => 'direct', 'entry_id' => $fourth->getKey()],
        $actor
    );
    app(CompetitionMatchService::class)->cancel($cancelled, 'Pertandingan dibatalkan.', $actor);
    CompetitionCategory::query()->whereKey($category->getKey())->update(['finished_at' => now()]);

    expect(app(CompetitionLifecycleService::class)->transition($category->competition, CompetitionStatus::Completed)->status)
        ->toBe(CompetitionStatus::Completed);
});

it('keeps results.manage in the established Competition Admin and Match Operator bundles only', function (): void {
    $roles = LtsPermissionCatalog::roles();

    expect($roles['competition-admin']['permissions'])->toContain('results.manage')
        ->and($roles['match-operator']['permissions'])->toContain('results.manage')
        ->and($roles['content-admin']['permissions'])->not->toContain('results.manage')
        ->and($roles['finance-admin']['permissions'])->not->toContain('results.manage');
});

it('denies result mutations without results.manage permission', function (): void {
    [$match] = task14AwaitingFixture();
    $viewer = LtsUser::factory()->create();

    expect(fn () => app(MatchResultService::class)->saveDraft($match, [
        'home_score' => 0,
        'away_score' => 0,
        'decision_method' => 'regular_time',
    ], $viewer))->toThrow(HttpException::class);
});

it('renders official result and result actions inside the LTS operations page only', function (): void {
    [$match, $actor] = task14AwaitingFixture();

    $this->actingAs($actor, 'lts')
        ->get('/lts/matches/' . $match->getKey() . '/operations')
        ->assertOk()
        ->assertSee('Skor sementara')
        ->assertSee('Simpan Draf Hasil')
        ->assertSee('Konfirmasi Hasil');

    $this->actingAs($actor, 'lts')->get('/platform/matches/' . $match->getKey() . '/operations')->assertNotFound();
    $this->actingAs($actor, 'lts')->get('/app/matches/' . $match->getKey() . '/operations')->assertNotFound();

    $service = app(MatchResultService::class);
    $result = $service->saveDraft($match, [
        'home_score' => 0,
        'away_score' => 0,
        'decision_method' => 'regular_time',
    ], $actor);
    $service->confirm($result, $actor);

    $this->actingAs($actor, 'lts')
        ->get('/lts/matches/' . $match->getKey() . '/operations')
        ->assertOk()
        ->assertSee('Hasil Resmi')
        ->assertSee('Cara penentuan')
        ->assertSee('Dikonfirmasi oleh')
        ->assertSee('Buka Kembali Hasil');
});

it('opens the result review form with provisional event score defaults and conditional penalty fields', function (): void {
    [$match, $actor] = task14AwaitingFixture(withGoalEvent: true);
    $this->actingAs($actor, 'lts');
    Filament::setCurrentPanel(Filament::getPanel('lts'));

    Livewire::test(ViewCompetitionMatchOperations::class, ['record' => $match->getKey()])
        ->callAction('saveResultDraft', [
            'home_score' => 1,
            'away_score' => 0,
            'decision_method' => 'regular_time',
            'discrepancy_reason' => null,
            'notes' => null,
        ])
        ->assertHasNoActionErrors();

    expect(MatchResult::query()->where('competition_match_id', $match->getKey())->value('home_score'))->toBe(1);
});

it('shows the score evidence photo and the confirmation time in WIB on the match page', function (): void {
    Storage::fake('lts-private');
    Storage::disk('lts-private')->put('competition-match-evidence/score.webp', 'image');
    [$match, $actor] = task14AwaitingFixture();
    $actor->roles()->first()->permissions()->attach(LtsPermission::query()->where('key', 'matches.view')->value('id'));
    $this->travelTo(Carbon::parse('2026-12-22 09:45:00', 'UTC'));
    $results = app(MatchResultService::class);
    $result = $results->saveDraft($match, [
        'home_score' => 0,
        'away_score' => 0,
        'decision_method' => 'regular_time',
        'evidence_path' => 'competition-match-evidence/score.webp',
    ], $actor);
    $results->confirm($result, $actor);
    $url = route('lts.match-results.evidence', $result);

    $this->actingAs($actor, 'lts')
        ->get('/lts/matches/' . $match->getKey() . '/operations')
        ->assertOk()
        ->assertSee('Foto bukti skor')
        ->assertSee($url, false)
        ->assertSee('Waktu konfirmasi (WIB)')
        ->assertSee('22 Des 2026 16:45');

    $this->actingAs($actor, 'lts')->get($url)->assertOk()->assertHeader('X-Content-Type-Options', 'nosniff');
});

it('keeps the score evidence photo private', function (): void {
    Storage::fake('lts-private');
    Storage::disk('lts-private')->put('competition-match-evidence/score.webp', 'image');
    [$match, $actor] = task14AwaitingFixture();
    $result = app(MatchResultService::class)->saveDraft($match, [
        'home_score' => 0,
        'away_score' => 0,
        'decision_method' => 'regular_time',
        'evidence_path' => 'competition-match-evidence/score.webp',
    ], $actor);
    $url = route('lts.match-results.evidence', $result);

    $this->get($url)->assertRedirect();
    $this->actingAs(LtsUser::factory()->create(), 'lts')->get($url)->assertForbidden();

    Storage::disk('lts-private')->delete('competition-match-evidence/score.webp');

    $this->actingAs($actor, 'lts')->get($url)->assertNotFound();
});

it('prevents direct edits and hard deletion of a confirmed result', function (): void {
    [$match, $actor] = task14AwaitingFixture();
    $service = app(MatchResultService::class);
    $result = $service->saveDraft($match, [
        'home_score' => 0,
        'away_score' => 0,
        'decision_method' => 'regular_time',
    ], $actor);
    $service->confirm($result, $actor);
    $result->refresh();
    $result->home_score = 4;

    expect(fn () => $result->save())->toThrow(ValidationException::class)
        ->and(fn () => MatchResult::query()->whereKey($result->getKey())->firstOrFail()->delete())->toThrow(ValidationException::class);
});

it('allows competition completion when there are no matches', function (): void {
    $competition = setCompetitionStatus(Competition::factory()->create(), CompetitionStatus::Active);

    expect(app(CompetitionLifecycleService::class)->transition($competition, CompetitionStatus::Completed)->status)
        ->toBe(CompetitionStatus::Completed);
});

it('leaves factual events read-only after a result is reopened', function (): void {
    [$match, $actor] = task14AwaitingFixture(withGoalEvent: true);
    $resultService = app(MatchResultService::class);
    $result = $resultService->saveDraft($match, [
        'home_score' => 1,
        'away_score' => 0,
        'decision_method' => 'regular_time',
    ], $actor);
    $resultService->confirm($result, $actor);
    $resultService->reopen($result->refresh(), 'Koreksi berita acara.', $actor);
    $event = $match->events()->firstOrFail();

    expect(fn () => app(MatchEventService::class)->update($event, [
        'type' => 'goal',
        'competition_entry_id' => $event->competition_entry_id,
        'primary_competition_roster_id' => $event->primary_competition_roster_id,
        'secondary_competition_roster_id' => null,
        'minute' => 20,
        'stoppage_minute' => null,
        'notes' => null,
    ], $actor))->toThrow(ValidationException::class);
});

it('includes confirmed match facts and removes them again when the result is reopened', function (): void {
    [$match, $actor, $category, $home] = task14AwaitingFixture(withGoalEvent: true);
    $service = app(MatchResultService::class);
    $result = $service->saveDraft($match, [
        'home_score' => 1,
        'away_score' => 0,
        'decision_method' => 'regular_time',
    ], $actor);

    $service->confirm($result, $actor);
    expect(CompetitionPlayerStatistic::query()->where('competition_category_id', $category->getKey())->where('competition_roster_id', $match->events()->firstOrFail()->primary_competition_roster_id)->value('goals'))->toBe(1);

    $service->reopen($result->refresh(), 'Koreksi berita acara.', $actor);
    expect(CompetitionPlayerStatistic::query()->where('competition_category_id', $category->getKey())->exists())->toBeFalse();

    $corrected = $service->saveDraft($match->refresh(), [
        'home_score' => 1,
        'away_score' => 0,
        'decision_method' => 'regular_time',
    ], $actor);
    $service->confirm($corrected, $actor);

    expect(CompetitionPlayerStatistic::query()->where('competition_category_id', $category->getKey())->sum('goals'))->toBe(1);
});

it('rolls back result confirmation when player statistics rebuild fails', function (): void {
    [$match, $actor, $category] = task14AwaitingFixture(withGoalEvent: true);
    $service = app(MatchResultService::class);
    $result = $service->saveDraft($match, [
        'home_score' => 1,
        'away_score' => 0,
        'decision_method' => 'regular_time',
    ], $actor);
    $statistics = Mockery::mock(PlayerStatisticsService::class);
    $statistics->shouldReceive('rebuildCategory')->once()->andThrow(new RuntimeException('Statistics projection unavailable.'));
    app()->instance(PlayerStatisticsService::class, $statistics);

    expect(fn () => app(MatchResultService::class)->confirm($result, $actor))->toThrow(RuntimeException::class);
    expect($match->refresh()->status)->toBe(CompetitionMatchStatus::AwaitingResult)
        ->and($result->refresh()->status->value)->toBe('draft')
        ->and(CompetitionPlayerStatistic::query()->where('competition_category_id', $category->getKey())->exists())->toBeFalse();
});

/** @return array{CompetitionMatch, LtsUser, CompetitionCategory, CompetitionEntry, CompetitionEntry, CompetitionEntry, CompetitionEntry, CompetitionRound, CompetitionRound, CompetitionRoster} */
function task14AwaitingFixture(bool $withGoalEvent = false): array
{
    app(LtsAuthorizationSynchronizer::class)->sync();
    $actor = LtsUser::factory()->create();
    $role = LtsRole::factory()->create();
    $permissions = LtsPermission::query()->whereIn('key', [
        'entries.manage', 'matches.manage', 'match-events.manage', 'results.manage', 'rosters.manage', 'rosters.verify',
    ])->pluck('id')->all();
    $role->permissions()->attach($permissions);
    $actor->roles()->attach($role->getKey());

    $competition = setCompetitionStatus(Competition::factory()->create(), CompetitionStatus::Registration);
    $category = CompetitionCategory::factory()->for($competition)->create();
    $home = task14ApprovedEntry($competition, $category, $actor, 'Home');
    $away = task14ApprovedEntry($competition, $category, $actor, 'Away');
    $third = task14ApprovedEntry($competition, $category, $actor, 'Third');
    $fourth = task14ApprovedEntry($competition, $category, $actor, 'Fourth');
    $sourceRound = CompetitionRound::factory()->for($category, 'category')->create(['sort_order' => 1]);
    $nextRound = CompetitionRound::factory()->for($category, 'category')->create(['sort_order' => 2]);
    $homeRoster = task14VerifiedRoster($home, $actor);
    $awayRoster = task14VerifiedRoster($away, $actor);
    $thirdRoster = task14VerifiedRoster($third, $actor);
    setCompetitionStatus($competition, CompetitionStatus::Active);
    $matches = app(CompetitionMatchService::class);
    $match = $matches->createDraft(
        $category,
        1,
        null,
        $sourceRound,
        ['source_type' => 'direct', 'entry_id' => $home->getKey()],
        ['source_type' => 'direct', 'entry_id' => $away->getKey()],
        $actor
    );
    $match = $matches->schedule($match, now()->addHour(), null, null, $actor);
    $lineups = app(MatchLineupService::class);
    $lineups->add($match, $homeRoster, 'starter', false, 1, $actor);
    $lineups->add($match, $awayRoster, 'starter', false, 1, $actor);
    $match = $matches->start($match, $actor);
    if ($withGoalEvent) {
        app(MatchEventService::class)->create($match, [
            'type' => 'goal',
            'competition_entry_id' => $home->getKey(),
            'primary_competition_roster_id' => $homeRoster->getKey(),
            'secondary_competition_roster_id' => null,
            'minute' => 20,
            'stoppage_minute' => null,
            'notes' => null,
        ], $actor);
    }
    $match = $matches->end($match, $actor);

    return [$match, $actor, $category, $home, $away, $third, $fourth, $sourceRound, $nextRound, $thirdRoster];
}

function task14ApprovedEntry(Competition $competition, CompetitionCategory $category, LtsUser $actor, string $name): CompetitionEntry
{
    $service = app(CompetitionEntryLifecycleService::class);
    $entry = competitionEntryDraft($competition, $category, 'Task 14 ' . $name);
    $service->submit($entry);
    $service->startReview($entry);

    return $service->approve($entry, $actor);
}

function task14VerifiedRoster(CompetitionEntry $entry, LtsUser $actor): CompetitionRoster
{
    $student = competitionEligibleStudent($entry);
    $service = app(CompetitionRosterService::class);

    return $service->verify($service->add($entry, $student, $actor), $actor);
}

it('shows clear modal validation errors and saves confirmed match results cleanly', function (): void {
    app(LtsAuthorizationSynchronizer::class)->sync();
    $actor = LtsUser::factory()->create();
    $role = LtsRole::factory()->create();
    $permissions = LtsPermission::query()->whereIn('key', [
        'entries.manage', 'matches.manage', 'match-events.manage', 'results.manage', 'rosters.manage', 'rosters.verify',
    ])->pluck('id')->all();
    $role->permissions()->attach($permissions);
    $actor->roles()->attach($role->getKey());

    $competition = Competition::factory()->create(['type' => CompetitionType::League]);
    $category = CompetitionCategory::factory()->for($competition)->create(['is_active' => true]);
    setCompetitionStatus($competition, CompetitionStatus::Registration);
    $home = task14ApprovedEntry($competition, $category, $actor, 'Home');
    $away = task14ApprovedEntry($competition, $category, $actor, 'Away');
    $round = CompetitionRound::factory()->for($category, 'category')->create(['sort_order' => 1]);
    $homeRoster = task14VerifiedRoster($home, $actor);
    $awayRoster = task14VerifiedRoster($away, $actor);
    setCompetitionStatus($competition, CompetitionStatus::Active);

    $matches = app(CompetitionMatchService::class);
    $match = $matches->createDraft(
        $category,
        1,
        null,
        $round,
        ['source_type' => 'direct', 'entry_id' => $home->getKey()],
        ['source_type' => 'direct', 'entry_id' => $away->getKey()],
        $actor,
    );
    $match = $matches->schedule($match, now()->addHour(), null, null, $actor);
    app(MatchLineupService::class)->add($match, $homeRoster, 'starter', false, 1, $actor);
    app(MatchLineupService::class)->add($match, $awayRoster, 'starter', false, 1, $actor);
    $match = $matches->start($match, $actor);
    app(MatchEventService::class)->create($match, [
        'type' => 'goal',
        'competition_entry_id' => $home->getKey(),
        'primary_competition_roster_id' => $homeRoster->getKey(),
        'secondary_competition_roster_id' => null,
        'minute' => 20,
        'stoppage_minute' => null,
        'notes' => null,
    ], $actor);
    $match = $matches->end($match, $actor);

    $this->actingAs($actor, 'lts');
    Filament::setCurrentPanel(Filament::getPanel('lts'));

    // Skor 1-1 berasal dari kronologi; skor penalti yang sama ditolak dengan pesan jelas pada away_penalty_score
    Livewire::test(ViewCompetitionMatchOperations::class, ['record' => $match->getKey()])
        ->callAction('confirmResult', [
            'actual_started_at' => now()->subMinutes(90)->format('Y-m-d H:i:s'),
            'actual_ended_at' => now()->format('Y-m-d H:i:s'),
            'goals' => [[
                'type' => 'goal',
                'competition_entry_id' => $away->getKey(),
                'competition_roster_id' => $awayRoster->getKey(),
                'period' => 'regular_time',
                'minute' => 80,
            ]],
            'penalties_played' => true,
            'home_penalty_score' => 4,
            'away_penalty_score' => 4,
        ])
        ->assertHasActionErrors(['away_penalty_score']);

    Livewire::test(ViewCompetitionMatchOperations::class, ['record' => $match->getKey()])
        ->callAction('confirmResult', [
            'actual_started_at' => now()->subMinutes(90)->format('Y-m-d H:i:s'),
            'actual_ended_at' => now()->format('Y-m-d H:i:s'),
            'goals' => [[
                'type' => 'goal',
                'competition_entry_id' => $away->getKey(),
                'competition_roster_id' => $awayRoster->getKey(),
                'period' => 'regular_time',
                'minute' => 80,
            ]],
            'penalties_played' => true,
            'home_penalty_score' => 5,
            'away_penalty_score' => 4,
        ])
        ->assertHasNoActionErrors();

    $confirmed = MatchResult::query()->where('competition_match_id', $match->getKey())->firstOrFail();

    expect($confirmed->home_score)->toBe(1)
        ->and($confirmed->away_score)->toBe(1)
        ->and($confirmed->home_penalty_score)->toBe(5)
        ->and($confirmed->away_penalty_score)->toBe(4);
});
