<?php

use App\Enums\CompetitionMatchSlotSource;
use App\Enums\CompetitionMatchStatus;
use App\Enums\CompetitionStatus;
use App\Enums\MatchEventType;
use App\Filament\Lts\Resources\Matches\CompetitionMatches\Pages\ViewCompetitionMatchOperations;
use App\Models\Competition;
use App\Models\CompetitionCategory;
use App\Models\CompetitionEntry;
use App\Models\CompetitionMatch;
use App\Models\CompetitionRoster;
use App\Models\CompetitionRound;
use App\Models\LtsPermission;
use App\Models\LtsRole;
use App\Models\LtsUser;
use App\Services\CompetitionEntryLifecycleService;
use App\Services\CompetitionMatchService;
use App\Services\CompetitionRosterService;
use App\Services\LtsAuthorizationSynchronizer;
use App\Services\MatchEventScoreProjection;
use App\Services\MatchEventService;
use App\Services\MatchLineupService;
use App\Services\MatchPlayerStateService;
use Filament\Facades\Filament;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Symfony\Component\HttpKernel\Exception\HttpException;

it('models live and awaiting result as operational match statuses without official completion', function (): void {
    expect(CompetitionMatchStatus::Live->value)->toBe('live')
        ->and(CompetitionMatchStatus::AwaitingResult->value)->toBe('awaiting_result')
        ->and(CompetitionMatchStatus::Live->getLabel())->toBe('Live / Sedang Berlangsung')
        ->and(CompetitionMatchStatus::AwaitingResult->getLabel())->toBe('Menunggu Hasil')
        ->and(CompetitionMatchStatus::Scheduled->canTransitionTo(CompetitionMatchStatus::Live))->toBeTrue()
        ->and(CompetitionMatchStatus::Live->canTransitionTo(CompetitionMatchStatus::AwaitingResult))->toBeTrue()
        ->and(CompetitionMatchStatus::Live->canTransitionTo(CompetitionMatchStatus::Cancelled))->toBeFalse();
});

it('starts a match only while the competition is active and ends awaiting official result', function (): void {
    [$competition, $category, $home, $away, $homeRoster, $awayRoster, $manager] = matchOpsFixture();
    $match = matchOpsScheduledMatch($category, $home, $away, $manager);
    $matches = app(CompetitionMatchService::class);

    foreach ([CompetitionStatus::Registration, CompetitionStatus::Completed] as $blockedStatus) {
        setCompetitionStatus($competition, $blockedStatus);
        expect(fn () => $matches->start($match, $manager))->toThrow(ValidationException::class, 'Pertandingan baru bisa dimulai setelah kompetisi berstatus Berjalan.')
            ->and($match->refresh()->status)->toBe(CompetitionMatchStatus::Scheduled);
    }

    setCompetitionStatus($competition, CompetitionStatus::Active);

    $lineups = app(MatchLineupService::class);
    $lineups->add($match, $homeRoster, 'starter', false, 1, $manager);
    $lineups->add($match, $awayRoster, 'starter', false, 1, $manager);

    $live = $matches->start($match, $manager);
    $ended = $matches->end($live, $manager);

    expect($live->status)->toBe(CompetitionMatchStatus::Live)
        ->and($live->actual_started_at)->not->toBeNull()
        ->and($ended->status)->toBe(CompetitionMatchStatus::AwaitingResult)
        ->and($ended->actual_ended_at)->not->toBeNull()
        ->and(Schema::hasTable('match_results'))->toBeTrue()
        ->and($ended->result()->exists())->toBeFalse();
});

it('tells the operator why a match cannot start during registration', function (): void {
    [$competition, $category, $home, $away, , , $manager] = matchOpsFixture();
    $match = matchOpsScheduledMatch($category, $home, $away, $manager);
    Filament::setCurrentPanel(Filament::getPanel('lts'));

    Livewire::actingAs($manager, 'lts')->test(ViewCompetitionMatchOperations::class, ['record' => $match->getKey()])
        ->callAction('startMatch')
        ->assertNotified('Pertandingan belum bisa dimulai');

    expect($match->refresh()->status)->toBe(CompetitionMatchStatus::Scheduled);

    setCompetitionStatus($competition, CompetitionStatus::Active);

    Livewire::actingAs($manager, 'lts')->test(ViewCompetitionMatchOperations::class, ['record' => $match->getKey()])
        ->callAction('startMatch')
        ->assertNotified('Pertandingan dimulai');

    expect($match->refresh()->status)->toBe(CompetitionMatchStatus::Live);
});

it('exposes match operations only inside the LTS panel with provisional score and distinct lineup and event sections', function (): void {
    [$competition, $category, $home, $away, $homeRoster, $awayRoster, $manager] = matchOpsFixture();
    $match = matchOpsScheduledMatch($category, $home, $away, $manager);

    $this->actingAs($manager, 'lts')
        ->get('/lts/matches/' . $match->getKey() . '/operations')
        ->assertOk()
        ->assertSee('Susunan Kandang')
        ->assertSee('Susunan Tandang')
        ->assertSee('Susunan Pemain')
        ->assertSee('Kronologi Pertandingan')
        ->assertSee('Mulai pertandingan')
        ->assertDontSee('Hasil resmi');

    $this->actingAs($manager, 'lts')->get('/platform/matches/' . $match->getKey() . '/operations')->assertNotFound();
    $this->actingAs($manager, 'lts')->get('/app/matches/' . $match->getKey() . '/operations')->assertNotFound();
});

it('limits captains to one per side and rejects duplicate or ineligible lineup rosters', function (): void {
    [$competition, $category, $home, $away, $homeRoster, $awayRoster, $manager] = matchOpsFixture();
    $homeSecondRoster = matchOpsVerifiedRoster($home, $manager);
    $pendingRoster = matchOpsPendingRoster($home, $manager);
    $thirdEntry = matchOpsApprovedEntry($competition, $category, 'Third');
    $thirdRoster = matchOpsVerifiedRoster($thirdEntry, $manager);
    $match = matchOpsScheduledMatch($category, $home, $away, $manager);
    $lineups = app(MatchLineupService::class);
    $homeCaptain = $lineups->add($match, $homeRoster, 'starter', true, 1, $manager);
    $lineups->add($match, $awayRoster, 'starter', true, 1, $manager);

    expect(fn () => $lineups->add($match, $homeSecondRoster, 'substitute', true, 2, $manager))
        ->toThrow(ValidationException::class)
        ->and(fn () => $lineups->add($match, $homeRoster, 'substitute', false, 3, $manager))
        ->toThrow(ValidationException::class)
        ->and(fn () => $lineups->add($match, $pendingRoster, 'substitute', false, 4, $manager))
        ->toThrow(ValidationException::class)
        ->and(fn () => $lineups->add($match, $thirdRoster, 'substitute', false, 5, $manager))
        ->toThrow(ValidationException::class)
        ->and($homeCaptain->is_captain)->toBeTrue();
});

it('locks lineup changes once a match starts and blocks roster withdrawal until a scheduled lineup reference is removed', function (): void {
    [$competition, $category, $home, $away, $homeRoster, $awayRoster, $manager] = matchOpsFixture();
    $match = matchOpsScheduledMatch($category, $home, $away, $manager);
    $lineups = app(MatchLineupService::class);
    $homeLineup = $lineups->add($match, $homeRoster, 'starter', false, 1, $manager);
    $lineups->add($match, $awayRoster, 'starter', false, 1, $manager);

    expect(fn () => app(CompetitionRosterService::class)->withdraw($homeRoster, $manager, 'Roster salah.'))
        ->toThrow(ValidationException::class);

    $lineups->remove($homeLineup, $manager);
    app(CompetitionRosterService::class)->withdraw($homeRoster, $manager, 'Roster salah.');
    $homeRoster = matchOpsVerifiedRoster($home, $manager);
    $lineups->add($match, $homeRoster, 'starter', false, 1, $manager);
    setCompetitionStatus($competition, CompetitionStatus::Active);
    $live = app(CompetitionMatchService::class)->start($match, $manager);

    expect(fn () => $lineups->remove($live->lineups()->where('competition_roster_id', $homeRoster->getKey())->firstOrFail(), $manager))
        ->toThrow(ValidationException::class)
        ->and(fn () => app(CompetitionRosterService::class)->withdraw($homeRoster, $manager, 'Tidak boleh ditarik.'))
        ->toThrow(ValidationException::class);
});

it('rejects an unresolved bracket participant when starting a scheduled match', function (): void {
    [$competition, $category, $home, $away, $homeRoster, $awayRoster, $manager] = matchOpsFixture();
    $earlierRound = CompetitionRound::factory()->for($category, 'category')->create(['sort_order' => 1]);
    $laterRound = CompetitionRound::factory()->for($category, 'category')->create(['sort_order' => 2]);
    $matches = app(CompetitionMatchService::class);
    $source = $matches->createDraft(
        $category,
        1,
        null,
        $earlierRound,
        ['source_type' => 'direct', 'entry_id' => $home->getKey()],
        ['source_type' => 'direct', 'entry_id' => $away->getKey()],
        $manager,
    );
    $unresolved = $matches->createDraft(
        $category,
        2,
        null,
        $laterRound,
        ['source_type' => 'winner', 'source_match_id' => $source->getKey()],
        ['source_type' => 'direct', 'entry_id' => $home->getKey()],
        $manager,
    );

    setCompetitionStatus($competition, CompetitionStatus::Active);
    $unresolved = $matches->schedule($unresolved, now()->addHour(), null, null, $manager);

    expect(fn () => $matches->start($unresolved, $manager))->toThrow(ValidationException::class);
});

it('defines the factual event types including penalty goals', function (): void {
    expect(array_map(fn (MatchEventType $type): string => $type->value, MatchEventType::cases()))
        ->toBe(['goal', 'penalty_goal', 'own_goal', 'yellow_card', 'second_yellow_red', 'red_card', 'substitution']);
});

it('records goals and own goals as provisional beneficiary-side score only', function (): void {
    [$match, $home, $away, $homeRoster, $awayRoster, $manager] = matchOpsLiveFixture();
    $events = app(MatchEventService::class);

    $events->create($match, [
        'type' => 'goal',
        'competition_entry_id' => $home->getKey(),
        'primary_competition_roster_id' => $homeRoster->getKey(),
        'secondary_competition_roster_id' => null,
        'minute' => 12,
        'stoppage_minute' => null,
        'notes' => null,
    ], $manager);
    $events->create($match, [
        'type' => 'own_goal',
        'competition_entry_id' => $home->getKey(),
        'primary_competition_roster_id' => $awayRoster->getKey(),
        'secondary_competition_roster_id' => null,
        'minute' => 45,
        'stoppage_minute' => 2,
        'notes' => null,
    ], $manager);

    expect(app(MatchEventScoreProjection::class)->forMatch($match->refresh()))
        ->toBe(['home_goals' => 2, 'away_goals' => 0, 'label' => 'Skor sementara'])
        ->and(Schema::hasColumn('matches', 'home_score'))->toBeFalse()
        ->and(Schema::hasTable('match_results'))->toBeTrue()
        ->and($match->result()->exists())->toBeFalse();
});

it('accepts a goal from a verified substitute but rejects a substitution that takes a benched player off the field', function (): void {
    [$match, $home, $away, $homeRoster, $awayRoster, $substitute, $manager] = matchOpsLiveFixtureWithSubstitute();
    $events = app(MatchEventService::class);

    $goal = $events->create($match, [
        'type' => 'goal',
        'competition_entry_id' => $home->getKey(),
        'primary_competition_roster_id' => $substitute->getKey(),
        'secondary_competition_roster_id' => null,
        'minute' => 10,
        'stoppage_minute' => null,
        'notes' => null,
    ], $manager);

    expect($goal->primary_competition_roster_id)->toBe($substitute->getKey())
        ->and(fn () => $events->create($match, [
            'type' => 'substitution',
            'competition_entry_id' => $home->getKey(),
            'primary_competition_roster_id' => $substitute->getKey(),
            'secondary_competition_roster_id' => $homeRoster->getKey(),
            'minute' => 11,
            'stoppage_minute' => null,
            'notes' => null,
        ], $manager))->toThrow(ValidationException::class);
});

it('replays substitution and dismissal state before accepting later player events', function (): void {
    [$match, $home, $away, $homeRoster, $awayRoster, $substitute, $manager] = matchOpsLiveFixtureWithSubstitute();
    $events = app(MatchEventService::class);

    $events->create($match, [
        'type' => 'substitution',
        'competition_entry_id' => $home->getKey(),
        'primary_competition_roster_id' => $homeRoster->getKey(),
        'secondary_competition_roster_id' => $substitute->getKey(),
        'minute' => 60,
        'stoppage_minute' => null,
        'notes' => null,
    ], $manager);

    expect(app(MatchPlayerStateService::class)->forMatch($match)[$substitute->getKey()]['on_field'])->toBeTrue();

    $events->create($match, [
        'type' => 'red_card',
        'competition_entry_id' => $home->getKey(),
        'primary_competition_roster_id' => $substitute->getKey(),
        'secondary_competition_roster_id' => null,
        'minute' => 70,
        'stoppage_minute' => null,
        'notes' => null,
    ], $manager);

    expect(app(MatchPlayerStateService::class)->forMatch($match)[$substitute->getKey()])
        ->toBe(['on_field' => false, 'off_field' => true, 'dismissed' => true])
        ->and(fn () => $events->create($match, [
            'type' => 'yellow_card',
            'competition_entry_id' => $home->getKey(),
            'primary_competition_roster_id' => $substitute->getKey(),
            'secondary_competition_roster_id' => null,
            'minute' => 71,
            'stoppage_minute' => null,
            'notes' => null,
        ], $manager))->toThrow(ValidationException::class);
});

it('orders same-match events by football minute and server sequence while enforcing live-only mutation', function (): void {
    [$match, $home, $away, $homeRoster, $awayRoster, $manager] = matchOpsLiveFixture();
    $events = app(MatchEventService::class);
    $stoppageCard = $events->create($match, [
        'type' => 'yellow_card',
        'competition_entry_id' => $home->getKey(),
        'primary_competition_roster_id' => $homeRoster->getKey(),
        'secondary_competition_roster_id' => null,
        'minute' => 45,
        'stoppage_minute' => 2,
        'notes' => null,
    ], $manager);
    $regularGoal = $events->create($match, [
        'type' => 'goal',
        'competition_entry_id' => $away->getKey(),
        'primary_competition_roster_id' => $awayRoster->getKey(),
        'secondary_competition_roster_id' => null,
        'minute' => 45,
        'stoppage_minute' => null,
        'notes' => null,
    ], $manager);

    expect($match->orderedEvents()->pluck('id')->all())->toBe([$regularGoal->getKey(), $stoppageCard->getKey()])
        ->and($match->events()->pluck('sequence_number')->sort()->values()->all())->toBe([1, 2]);

    $awaiting = app(CompetitionMatchService::class)->end($match, $manager);

    expect(fn () => $events->create($awaiting, [
        'type' => 'goal',
        'competition_entry_id' => $home->getKey(),
        'primary_competition_roster_id' => $homeRoster->getKey(),
        'secondary_competition_roster_id' => null,
        'minute' => 46,
        'stoppage_minute' => null,
        'notes' => null,
    ], $manager))->toThrow(ValidationException::class)
        ->and(fn () => $events->update($regularGoal, ['notes' => 'Perbaikan setelah pertandingan.'], $manager))
        ->toThrow(ValidationException::class);
});

it('rejects forged cross-team event actors and operators without event permission', function (): void {
    [$match, $home, $away, $homeRoster, $awayRoster, $manager] = matchOpsLiveFixture();
    $events = app(MatchEventService::class);

    expect(fn () => $events->create($match, [
        'type' => 'goal',
        'competition_entry_id' => $home->getKey(),
        'primary_competition_roster_id' => $awayRoster->getKey(),
        'secondary_competition_roster_id' => null,
        'minute' => 5,
        'stoppage_minute' => null,
        'notes' => null,
    ], $manager))->toThrow(ValidationException::class)
        ->and(fn () => app(CompetitionMatchService::class)->end($match, matchOpsUserWithPermissions('matches.manage')))
        ->toThrow(HttpException::class)
        ->and(fn () => app(MatchLineupService::class)->add($match, $homeRoster, 'starter', false, 1, matchOpsUserWithPermissions('matches.manage')))
        ->toThrow(HttpException::class);
});

it('keeps match event permissions in the existing LTS role bundles', function (): void {
    app(LtsAuthorizationSynchronizer::class)->sync();

    foreach (['competition-admin', 'match-operator'] as $roleKey) {
        $permissionKeys = LtsRole::query()->where('key', $roleKey)->firstOrFail()->permissions()->pluck('key')->all();
        expect($permissionKeys)->toContain('match-events.manage');
    }

    foreach (['content-admin', 'finance-admin'] as $roleKey) {
        $permissionKeys = LtsRole::query()->where('key', $roleKey)->firstOrFail()->permissions()->pluck('key')->all();
        expect($permissionKeys)->not->toContain('match-events.manage');
    }

    $superAdmin = LtsUser::factory()->create();
    $superAdmin->roles()->attach(LtsRole::query()->where('key', 'superadmin')->value('id'));

    expect(LtsPermission::query()->where('key', 'matches.view')->exists())->toBeTrue()
        ->and(LtsPermission::query()->where('key', 'match-events.manage')->exists())->toBeTrue()
        ->and($superAdmin->hasPermission('match-events.manage'))->toBeTrue();
});

it('rejects an event correction that would make the remaining timeline invalid', function (): void {
    [$match, $home, $away, $homeRoster, $awayRoster, $substitute, $manager] = matchOpsLiveFixtureWithSubstitute();
    $events = app(MatchEventService::class);
    $substitution = $events->create($match, [
        'type' => 'substitution',
        'competition_entry_id' => $home->getKey(),
        'primary_competition_roster_id' => $homeRoster->getKey(),
        'secondary_competition_roster_id' => $substitute->getKey(),
        'minute' => 60,
        'stoppage_minute' => null,
        'notes' => null,
    ], $manager);
    $events->create($match, [
        'type' => 'substitution',
        'competition_entry_id' => $home->getKey(),
        'primary_competition_roster_id' => $substitute->getKey(),
        'secondary_competition_roster_id' => $homeRoster->getKey(),
        'minute' => 70,
        'stoppage_minute' => null,
        'notes' => null,
    ], $manager);

    expect(fn () => $events->delete($substitution, $manager))->toThrow(ValidationException::class)
        ->and($match->events()->count())->toBe(2);
});

/** @return array{Competition, CompetitionCategory, CompetitionEntry, CompetitionEntry, CompetitionRoster, CompetitionRoster, LtsUser} */
function matchOpsFixture(): array
{
    app(LtsAuthorizationSynchronizer::class)->sync();
    $manager = LtsUser::factory()->create();
    $role = LtsRole::factory()->create();
    $permissionIds = LtsPermission::query()->whereIn('key', ['matches.manage', 'match-events.manage', 'rosters.manage', 'rosters.verify'])->pluck('lts_permissions.id')->all();
    $role->permissions()->attach($permissionIds);
    $manager->roles()->attach($role->getKey());

    $competition = Competition::factory()->create();
    $category = CompetitionCategory::factory()->for($competition)->create();
    DB::table('competitions')->where('id', $competition->getKey())->update(['status' => CompetitionStatus::Registration->value]);
    $competition->refresh();
    $home = matchOpsApprovedEntry($competition, $category, 'Home');
    $away = matchOpsApprovedEntry($competition, $category, 'Away');
    $homeRoster = matchOpsVerifiedRoster($home, $manager);
    $awayRoster = matchOpsVerifiedRoster($away, $manager);

    return [$competition, $category, $home, $away, $homeRoster, $awayRoster, $manager];
}

function matchOpsUserWithPermissions(string ...$permissions): LtsUser
{
    app(LtsAuthorizationSynchronizer::class)->sync();
    $user = LtsUser::factory()->create();
    $role = LtsRole::factory()->create();
    $ids = LtsPermission::query()->whereIn('key', $permissions)->pluck('lts_permissions.id')->all();
    $role->permissions()->attach($ids);
    $user->roles()->attach($role->getKey());

    return $user;
}

function matchOpsApprovedEntry(Competition $competition, CompetitionCategory $category, string $name): CompetitionEntry
{
    $entries = app(CompetitionEntryLifecycleService::class);
    $entry = competitionEntryDraft($competition, $category, 'Operations ' . $name);
    $entries->submit($entry);
    $entries->startReview($entry);

    return $entries->approve($entry, LtsUser::factory()->create());
}

function matchOpsVerifiedRoster(CompetitionEntry $entry, LtsUser $manager): CompetitionRoster
{
    $student = competitionEligibleStudent($entry);
    $rosters = app(CompetitionRosterService::class);
    $roster = $rosters->add($entry, $student, $manager);

    return $rosters->verify($roster, $manager);
}

function matchOpsPendingRoster(CompetitionEntry $entry, LtsUser $manager): CompetitionRoster
{
    $student = competitionEligibleStudent($entry);

    return app(CompetitionRosterService::class)->add($entry, $student, $manager);
}

function matchOpsScheduledMatch(CompetitionCategory $category, CompetitionEntry $home, CompetitionEntry $away, LtsUser $actor): CompetitionMatch
{
    $matches = app(CompetitionMatchService::class);
    $match = $matches->createDraft(
        $category,
        1,
        null,
        null,
        ['source_type' => CompetitionMatchSlotSource::Direct->value, 'entry_id' => $home->getKey()],
        ['source_type' => CompetitionMatchSlotSource::Direct->value, 'entry_id' => $away->getKey()],
        $actor,
    );

    return $matches->schedule($match, now()->addHour(), null, null, $actor);
}

function matchOpsLiveFixture(): array
{
    [$competition, $category, $home, $away, $homeRoster, $awayRoster, $manager] = matchOpsFixture();
    setCompetitionStatus($competition, CompetitionStatus::Active);
    $match = matchOpsScheduledMatch($category, $home, $away, $manager);
    $lineups = app(MatchLineupService::class);
    $lineups->add($match, $homeRoster, 'starter', false, 1, $manager);
    $lineups->add($match, $awayRoster, 'starter', false, 1, $manager);
    $match = app(CompetitionMatchService::class)->start($match, $manager);

    return [$match, $home, $away, $homeRoster, $awayRoster, $manager];
}

function matchOpsLiveFixtureWithSubstitute(): array
{
    [$competition, $category, $home, $away, $homeRoster, $awayRoster, $manager] = matchOpsFixture();
    $substitute = matchOpsVerifiedRoster($home, $manager);
    setCompetitionStatus($competition, CompetitionStatus::Active);
    $match = matchOpsScheduledMatch($category, $home, $away, $manager);
    $lineups = app(MatchLineupService::class);
    $lineups->add($match, $homeRoster, 'starter', false, 1, $manager);
    $lineups->add($match, $awayRoster, 'starter', false, 1, $manager);
    $lineups->add($match, $substitute, 'substitute', false, 2, $manager);
    $match = app(CompetitionMatchService::class)->start($match, $manager);

    return [$match, $home, $away, $homeRoster, $awayRoster, $substitute, $manager];
}
