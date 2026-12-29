<?php

use App\Enums\CompetitionBracketStatus;
use App\Enums\CompetitionEntryStatus;
use App\Enums\CompetitionMatchStatus;
use App\Enums\CompetitionRosterStatus;
use App\Enums\CompetitionStatus;
use App\Enums\CompetitionTemplateFormat;
use App\Enums\CompetitionType;
use App\Enums\MatchEventType;
use App\Filament\Lts\Pages\CompetitionBracket as CompetitionBracketPage;
use App\Filament\Lts\Resources\Matches\CompetitionMatches\Pages\ViewCompetitionMatchOperations;
use App\Filament\Lts\Resources\Matches\CompetitionMatches\RelationManagers\MatchEventsRelationManager;
use App\Filament\Lts\Resources\Matches\CompetitionMatches\RelationManagers\MatchLineupsRelationManager;
use App\Models\Competition;
use App\Models\CompetitionAgeGroup;
use App\Models\CompetitionBracket;
use App\Models\CompetitionBracketTie;
use App\Models\CompetitionCategory;
use App\Models\CompetitionEntry;
use App\Models\CompetitionMatch;
use App\Models\CompetitionPlayerStatistic;
use App\Models\CompetitionRoster;
use App\Models\CompetitionRound;
use App\Models\CompetitionTemplate;
use App\Models\LtsRole;
use App\Models\LtsUser;
use App\Models\MatchEvent;
use App\Models\MatchLineup;
use App\Models\MatchPenaltyKick;
use App\Models\MatchResult;
use App\Models\Student;
use App\Models\Tenant;
use App\Models\TournamentTeam;
use App\Services\LtsAuthorizationSynchronizer;
use App\Services\MatchEventScoreProjection;
use App\Services\MatchEventService;
use App\Services\MatchLineupService;
use App\Services\MatchLiveSnapshotService;
use App\Services\PenaltyShootoutService;
use App\Support\MatchResultFormSupport;
use Filament\Actions\Testing\TestAction;
use Filament\Facades\Filament;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;

/** @return array{LtsUser, CompetitionMatch, CompetitionRoster, CompetitionRoster} */
function cupMatchAwaitingResult(): array
{
    app(LtsAuthorizationSynchronizer::class)->sync();

    $actor = LtsUser::factory()->create();
    $actor->roles()->attach(LtsRole::query()->where('key', 'superadmin')->value('id'));

    $competition = Competition::factory()->create([
        'type' => CompetitionType::Tournament,
        'status' => CompetitionStatus::Active,
    ]);

    $ageGroup = CompetitionAgeGroup::factory()->create(['age' => 12, 'name' => 'U12', 'is_active' => true]);
    $template = CompetitionTemplate::factory()->create([
        'format' => CompetitionTemplateFormat::SingleMatch,
        'is_active' => true,
    ]);
    $category = CompetitionCategory::factory()->for($competition)->create([
        'competition_age_group_id' => $ageGroup->getKey(),
        'competition_template_id' => $template->getKey(),
        'team_limit' => 4,
        'is_active' => true,
    ]);

    $makeApprovedParticipant = function (string $name) use ($category): array {
        $tenant = Tenant::factory()->create(['name' => $name, 'status' => 'active']);
        $team = TournamentTeam::factory()->create(['tenant_id' => $tenant->getKey(), 'name' => $name . ' U12']);
        $entry = CompetitionEntry::factory()->create([
            'competition_category_id' => $category->getKey(),
            'tenant_id' => $tenant->getKey(),
            'tournament_team_id' => $team->getKey(),
            'status' => CompetitionEntryStatus::Approved,
            'display_name' => $name,
        ]);
        CompetitionEntry::query()->whereKey($entry->getKey())->update(['status' => CompetitionEntryStatus::Approved->value]);
        $student = Student::factory()->create(['tenant_id' => $tenant->getKey(), 'name' => $name . ' Player']);
        $roster = CompetitionRoster::factory()->create([
            'competition_entry_id' => $entry->getKey(),
            'student_id' => $student->getKey(),
        ]);

        CompetitionRoster::query()->whereKey($roster->getKey())->update(['status' => CompetitionRosterStatus::Verified->value]);

        return [$entry, $roster->refresh()];
    };

    [$homeEntry, $homeRoster] = $makeApprovedParticipant('Kencana');
    [$awayEntry, $awayRoster] = $makeApprovedParticipant('Garuda');

    $bracket = CompetitionBracket::query()->create([
        'competition_category_id' => $category->getKey(),
        'competition_template_id' => $template->getKey(),
        'status' => 'locked',
    ]);
    $round = CompetitionRound::factory()->for($category, 'category')->create(['sort_order' => 1]);
    $tie = CompetitionBracketTie::query()->create([
        'competition_bracket_id' => $bracket->getKey(),
        'competition_round_id' => $round->getKey(),
        'tie_number' => 1,
        'sort_order' => 1,
        'home_entry_id' => $homeEntry->getKey(),
        'away_entry_id' => $awayEntry->getKey(),
    ]);

    $match = CompetitionMatch::factory()->create([
        'competition_category_id' => $category->getKey(),
        'competition_round_id' => $round->getKey(),
        'competition_bracket_tie_id' => $tie->getKey(),
        'leg_number' => 1,
        'home_entry_id' => $homeEntry->getKey(),
        'away_entry_id' => $awayEntry->getKey(),
        'actual_started_at' => now()->subMinutes(90),
        'actual_ended_at' => now(),
    ]);
    CompetitionMatch::query()->whereKey($match->getKey())->update(['status' => CompetitionMatchStatus::Live->value]);
    $match->refresh();

    $event = new MatchEvent([
        'competition_match_id' => $match->getKey(),
        'type' => 'goal',
        'competition_entry_id' => $homeEntry->getKey(),
        'primary_competition_roster_id' => $homeRoster->getKey(),
        'minute' => 15,
        'sequence_number' => 1,
    ]);
    $event->authorizeMutation();
    $event->save();

    CompetitionMatch::query()->whereKey($match->getKey())->update(['status' => CompetitionMatchStatus::AwaitingResult->value]);
    $match->refresh();

    Competition::query()->whereKey($competition->getKey())->update(['status' => CompetitionStatus::Active->value]);

    return [$actor, $match, $homeRoster, $awayRoster];
}

/** @return array<string, mixed> */
function awayGoalPayload(CompetitionRoster $awayRoster, int $minute = 70): array
{
    return [
        'type' => 'goal',
        'competition_entry_id' => $awayRoster->competition_entry_id,
        'competition_roster_id' => $awayRoster->getKey(),
        'period' => 'regular_time',
        'minute' => $minute,
    ];
}

test('result form derives the score from goals and surfaces clear validation errors for cup matches', function (): void {
    [$actor, $match, $homeRoster, $awayRoster] = cupMatchAwaitingResult();

    $this->actingAs($actor, 'lts');
    Filament::setCurrentPanel(Filament::getPanel('lts'));

    $times = [
        'actual_started_at' => $match->actual_started_at->format('Y-m-d H:i:s'),
        'actual_ended_at' => $match->actual_ended_at->format('Y-m-d H:i:s'),
    ];

    // 1. Away goal makes the cup match tied (1-1) but penalties are not filled
    Livewire::test(ViewCompetitionMatchOperations::class, ['record' => $match->getKey()])
        ->callAction('confirmResult', [...$times, 'goals' => [awayGoalPayload($awayRoster)], 'penalties_played' => false])
        ->assertHasActionErrors(['penalties_played'])
        ->assertNotified('Gagal mengonfirmasi hasil resmi');

    expect(MatchEvent::query()->where('competition_match_id', $match->getKey())->count())->toBe(1);

    // 2. A shoot-out that is still level is rejected on the kick list
    Livewire::test(ViewCompetitionMatchOperations::class, ['record' => $match->getKey()])
        ->callAction('confirmResult', [
            ...$times,
            'goals' => [awayGoalPayload($awayRoster)],
            ...penaltyShootoutPayload($homeRoster, $awayRoster, 4, 4),
        ])
        ->assertHasActionErrors(['penalty_kicks']);

    // 3. A decided shoot-out confirms cleanly; the score is 1-1 from events plus the added goal
    Livewire::test(ViewCompetitionMatchOperations::class, ['record' => $match->getKey()])
        ->callAction('confirmResult', [
            ...$times,
            'goals' => [awayGoalPayload($awayRoster)],
            ...penaltyShootoutPayload($homeRoster, $awayRoster, 5, 4),
        ])
        ->assertHasNoActionErrors()
        ->assertNotified('Hasil resmi dikonfirmasi');

    $confirmed = MatchResult::query()->where('competition_match_id', $match->getKey())->firstOrFail();

    expect($confirmed->home_score)->toBe(1)
        ->and($confirmed->away_score)->toBe(1)
        ->and($confirmed->home_penalty_score)->toBe(5)
        ->and($confirmed->away_penalty_score)->toBe(4)
        ->and($match->fresh()->status)->toBe(CompetitionMatchStatus::Completed);
});

test('result form confirms a decisive cup score from existing goals without adding new ones', function (): void {
    [$actor, $match] = cupMatchAwaitingResult();

    $this->actingAs($actor, 'lts');
    Filament::setCurrentPanel(Filament::getPanel('lts'));

    Livewire::test(ViewCompetitionMatchOperations::class, ['record' => $match->getKey()])
        ->callAction('confirmResult', [
            'actual_started_at' => $match->actual_started_at->format('Y-m-d H:i:s'),
            'actual_ended_at' => $match->actual_ended_at->format('Y-m-d H:i:s'),
            'penalties_played' => false,
        ])
        ->assertHasNoActionErrors()
        ->assertNotified('Hasil resmi dikonfirmasi');

    $confirmed = MatchResult::query()->where('competition_match_id', $match->getKey())->firstOrFail();

    expect($confirmed->home_score)->toBe(1)
        ->and($confirmed->away_score)->toBe(0);
});

test('result form compresses the score photo to WebP', function (): void {
    Storage::fake('lts-private');
    [$actor, $match] = cupMatchAwaitingResult();

    $this->actingAs($actor, 'lts');
    Filament::setCurrentPanel(Filament::getPanel('lts'));

    Livewire::test(ViewCompetitionMatchOperations::class, ['record' => $match->getKey()])
        ->callAction('saveResultDraft', [
            'actual_started_at' => $match->actual_started_at->format('Y-m-d H:i:s'),
            'actual_ended_at' => $match->actual_ended_at->format('Y-m-d H:i:s'),
            'evidence_path' => UploadedFile::fake()->image('skor.jpg', 2000, 1000),
        ])
        ->assertHasNoActionErrors();

    $path = MatchResult::query()->where('competition_match_id', $match->getKey())->value('evidence_path');

    expect($path)->toStartWith('competition-match-evidence/')->toEndWith('.webp')
        ->and(Storage::disk('lts-private')->mimeType($path))->toBe('image/webp');
});

test('score preview shows both teams and counts goals added in the form', function (): void {
    [$actor, $match, $homeRoster, $awayRoster] = cupMatchAwaitingResult();

    $this->actingAs($actor, 'lts');
    Filament::setCurrentPanel(Filament::getPanel('lts'));

    Livewire::test(ViewCompetitionMatchOperations::class, ['record' => $match->getKey()])
        ->mountAction('confirmResult')
        ->assertSee('Kencana')
        ->assertSee('Garuda')
        ->assertSee('1 – 0')
        ->assertDontSee('Skor kandang')
        ->assertDontSee('Skor tandang');

    $homeEntryId = $homeRoster->competition_entry_id;

    expect(MatchResultFormSupport::scoreWithPendingGoals($match, []))->toBe(['home' => 1, 'away' => 0])
        ->and(MatchResultFormSupport::scoreWithPendingGoals($match, [awayGoalPayload($awayRoster)]))->toBe(['home' => 1, 'away' => 1])
        ->and(MatchResultFormSupport::scoreWithPendingGoals($match, [awayGoalPayload($awayRoster), ['competition_entry_id' => $homeEntryId], ['competition_entry_id' => '']]))
        ->toBe(['home' => 2, 'away' => 1]);
});

test('cup bracket page result form derives the score, shows clear errors and saves a valid result', function (): void {
    [$actor, $match, $homeRoster, $awayRoster] = cupMatchAwaitingResult();

    $this->actingAs($actor, 'lts');
    Filament::setCurrentPanel(Filament::getPanel('lts'));

    $arguments = ['matchId' => $match->getKey()];
    $page = fn () => Livewire::test(CompetitionBracketPage::class)
        ->set('categoryId', $match->competition_category_id);

    $page()->callAction('matchInput', [
        'goals' => [awayGoalPayload($awayRoster)],
        'penalties_played' => false,
    ], $arguments)
        ->assertHasActionErrors(['penalties_played'])
        ->assertNotified('Hasil belum bisa dikonfirmasi');

    $page()->callAction('matchInput', [
        'goals' => [awayGoalPayload($awayRoster)],
        ...penaltyShootoutPayload($homeRoster, $awayRoster, 3, 3),
    ], $arguments)->assertHasActionErrors(['penalty_kicks']);

    $page()->callAction('matchInput', [
        'goals' => [awayGoalPayload($awayRoster, 80)],
        ...penaltyShootoutPayload($homeRoster, $awayRoster, 5, 4),
    ], $arguments)
        ->assertHasNoActionErrors()
        ->assertNotified('Hasil dikonfirmasi dan pemenang diteruskan ke babak berikutnya');

    expect($match->fresh()->status)->toBe(CompetitionMatchStatus::Completed)
        ->and(MatchEvent::query()->where('competition_match_id', $match->getKey())->where('minute', 80)->exists())->toBeTrue();
});

test('lineup tab lists verified rosters even without a lineup and shows lineup info when present', function (): void {
    [$actor, $match, $homeRoster, $awayRoster] = cupMatchAwaitingResult();

    $this->actingAs($actor, 'lts');
    Filament::setCurrentPanel(Filament::getPanel('lts'));

    $manager = fn () => Livewire::test(MatchLineupsRelationManager::class, [
        'ownerRecord' => $match,
        'pageClass' => ViewCompetitionMatchOperations::class,
    ]);

    $manager()->assertCanSeeTableRecords([$homeRoster, $awayRoster])
        ->assertSee('Belum masuk susunan');

    $lineup = new MatchLineup(['competition_roster_id' => $homeRoster->getKey(), 'role' => 'starter', 'is_captain' => true, 'sort_order' => 1]);
    $lineup->competition_match_id = $match->getKey();
    $lineup->authorizeMutation();
    $lineup->save();

    $manager()->assertCanSeeTableRecords([$homeRoster, $awayRoster])
        ->assertSee('Kapten')
        ->assertSee('Belum masuk susunan');
});

test('goal scorer options come from verified rosters without requiring a lineup', function (): void {
    [$actor, $match, $homeRoster] = cupMatchAwaitingResult();
    CompetitionMatch::query()->whereKey($match->getKey())->update(['status' => CompetitionMatchStatus::Live->value]);

    $this->actingAs($actor, 'lts');
    Filament::setCurrentPanel(Filament::getPanel('lts'));

    Livewire::test(MatchEventsRelationManager::class, [
        'ownerRecord' => $match->fresh(),
        'pageClass' => ViewCompetitionMatchOperations::class,
    ])->callAction(TestAction::make('recordEvent')->table(), [
        'type' => 'goal',
        'competition_entry_id' => $homeRoster->competition_entry_id,
        'primary_competition_roster_id' => $homeRoster->getKey(),
        'minute' => 30,
    ])->assertHasNoActionErrors();

    expect(MatchEvent::query()->where('competition_match_id', $match->getKey())->where('minute', 30)->exists())->toBeTrue();
});

test('recording an event explains on the form why the service refused it', function (): void {
    [$actor, $match, $homeRoster] = cupMatchAwaitingResult();
    CompetitionMatch::query()->whereKey($match->getKey())->update(['status' => CompetitionMatchStatus::Live->value]);
    $eventsBefore = MatchEvent::query()->where('competition_match_id', $match->getKey())->count();

    $this->actingAs($actor, 'lts');
    Filament::setCurrentPanel(Filament::getPanel('lts'));

    $manager = fn () => Livewire::test(MatchEventsRelationManager::class, [
        'ownerRecord' => $match->fresh(),
        'pageClass' => ViewCompetitionMatchOperations::class,
    ]);
    $event = [
        'type' => 'goal',
        'competition_entry_id' => $homeRoster->competition_entry_id,
        'primary_competition_roster_id' => $homeRoster->getKey(),
        'minute' => 90,
    ];

    $manager()->callAction(TestAction::make('recordEvent')->table(), [...$event, 'stoppage_minute' => 16])
        ->assertHasActionErrors(['stoppage_minute']);

    $manager()->callAction(TestAction::make('recordEvent')->table(), [...$event, 'type' => 'second_yellow_red'])
        ->assertNotified('Peristiwa belum bisa dicatat');

    expect(MatchEvent::query()->where('competition_match_id', $match->getKey())->count())->toBe($eventsBefore);

    $manager()->callAction(TestAction::make('recordEvent')->table(), [...$event, 'stoppage_minute' => 15])
        ->assertHasNoActionErrors()
        ->assertNotified('Peristiwa dicatat');
});

test('lineup table can be filtered per team of the match', function (): void {
    [$actor, $match, $homeRoster, $awayRoster] = cupMatchAwaitingResult();
    CompetitionMatch::query()->whereKey($match->getKey())->update(['status' => CompetitionMatchStatus::Scheduled->value]);

    $this->actingAs($actor, 'lts');
    Filament::setCurrentPanel(Filament::getPanel('lts'));

    $component = Livewire::test(MatchLineupsRelationManager::class, [
        'ownerRecord' => $match->fresh(),
        'pageClass' => ViewCompetitionMatchOperations::class,
    ]);

    $component->assertSet('activeTab', 'all')
        ->assertSee(['Semua tim', $homeRoster->entry->display_name, $awayRoster->entry->display_name, '0 inti · 0 cadangan'])
        ->assertCanSeeTableRecords([$homeRoster, $awayRoster])
        ->set('activeTab', 'home')
        ->assertCanSeeTableRecords([$homeRoster])
        ->assertCanNotSeeTableRecords([$awayRoster])
        ->callAction(TestAction::make('addToLineup')->table($homeRoster), ['role' => 'starter', 'is_captain' => false, 'sort_order' => 1])
        ->assertSee('1 inti · 0 cadangan')
        ->set('activeTab', 'away')
        ->assertCanSeeTableRecords([$awayRoster])
        ->assertCanNotSeeTableRecords([$homeRoster]);
});

test('a team cannot field more than eleven starters while substitutes stay unlimited', function (): void {
    [$actor, $match, $homeRoster] = cupMatchAwaitingResult();
    CompetitionMatch::query()->whereKey($match->getKey())->update(['status' => CompetitionMatchStatus::Scheduled->value]);

    foreach (range(1, 12) as $number) {
        $roster = CompetitionRoster::factory()->create([
            'competition_entry_id' => $homeRoster->competition_entry_id,
            'student_id' => Student::factory()->create(['tenant_id' => $homeRoster->entry->tenant_id])->getKey(),
        ]);
        CompetitionRoster::query()->whereKey($roster->getKey())->update(['status' => CompetitionRosterStatus::Verified->value]);
    }

    $service = app(MatchLineupService::class);
    $match = $match->fresh();

    expect(fn () => $service->autoFill($match, $actor, 12))->toThrow(ValidationException::class, 'Jumlah starter harus 1 sampai 11 pemain.');

    $service->autoFill($match, $actor);

    $homeLineups = fn () => MatchLineup::query()->where('competition_match_id', $match->getKey())
        ->whereHas('roster', fn ($query) => $query->where('competition_entry_id', $homeRoster->competition_entry_id));

    expect($homeLineups()->where('role', 'starter')->count())->toBe(11)
        ->and($homeLineups()->where('role', 'substitute')->count())->toBe(2);

    $substitute = $homeLineups()->where('role', 'substitute')->firstOrFail();

    expect(fn () => $service->update($substitute, 'starter', false, $substitute->sort_order, $actor))
        ->toThrow(ValidationException::class, 'Starter maksimal 11 pemain per tim.');

    $starter = $homeLineups()->where('role', 'starter')->where('is_captain', false)->firstOrFail();
    $service->update($starter, 'starter', false, 30, $actor);
    $service->update($starter, 'substitute', false, 30, $actor);
    $service->update($substitute, 'starter', false, $substitute->sort_order, $actor);

    expect($homeLineups()->where('role', 'starter')->count())->toBe(11);
});

test('the card rules of football are enforced on recorded events', function (): void {
    [$actor, $match, $homeRoster] = cupMatchAwaitingResult();
    CompetitionMatch::query()->whereKey($match->getKey())->update(['status' => CompetitionMatchStatus::Live->value]);
    $match = $match->fresh();
    $record = fn (string $type, int $minute) => app(MatchEventService::class)->create($match, [
        'type' => $type,
        'competition_entry_id' => (string) $homeRoster->competition_entry_id,
        'primary_competition_roster_id' => (string) $homeRoster->getKey(),
        'secondary_competition_roster_id' => null,
        'minute' => $minute,
        'stoppage_minute' => null,
        'notes' => null,
    ], $actor);

    $record('yellow_card', 20);

    expect(fn () => $record('yellow_card', 30))->toThrow(ValidationException::class, 'sudah mendapat kartu kuning');

    $record('red_card', 40);

    expect(fn () => $record('goal', 50))->toThrow(ValidationException::class, 'sudah mendapat kartu merah');

    $record('goal', 10);

    expect(MatchEvent::query()->where('competition_match_id', $match->getKey())->whereIn('minute', [30, 50])->count())->toBe(0);
});

test('events are checked in match order however the rows were filled in', function (): void {
    $ordered = MatchResultFormSupport::inTimelineOrder([
        ['minute' => 5, 'period' => 'extra_time_first'],
        ['minute' => 80],
        ['minute' => 45, 'stoppage_minute' => 2],
        ['minute' => 45],
    ]);

    expect(array_map(fn (array $event): string => $event['minute'] . '+' . ($event['stoppage_minute'] ?? 0), $ordered))
        ->toBe(['45+0', '45+2', '80+0', '5+0']);
});

test('the live event form flags an impossible minute before saving', function (): void {
    [$actor, $match] = cupMatchAwaitingResult();
    CompetitionMatch::query()->whereKey($match->getKey())->update(['status' => CompetitionMatchStatus::Live->value]);
    $category = $match->category;

    $this->actingAs($actor, 'lts');
    Filament::setCurrentPanel(Filament::getPanel('lts'));

    $component = Livewire::withQueryParams(['category' => $category->getKey()])
        ->test(CompetitionBracketPage::class)
        ->mountAction('matchInput', ['matchId' => (string) $match->getKey()])
        ->assertMountedActionModalDontSee('Extra time babak 1');

    $component->set('mountedActions.0.data.events', ['row' => ['type' => 'goal', 'period' => 'regular_time']])
        ->set('mountedActions.0.data.events.row.minute', 95)
        ->assertHasErrors(['mountedActions.0.data.events.row.minute'])
        ->set('mountedActions.0.data.events.row.minute', 55)
        ->assertHasNoErrors(['mountedActions.0.data.events.row.minute'])
        ->assertMountedActionModalDontSee('Tambahan waktu (+ menit)')
        ->set('mountedActions.0.data.events.row.minute', 45)
        ->assertMountedActionModalSee('Tambahan waktu (+ menit)')
        ->set('mountedActions.0.data.events.row.stoppage_minute', 16)
        ->assertHasErrors(['mountedActions.0.data.events.row.stoppage_minute'])
        ->set('mountedActions.0.data.events.row.stoppage_minute', 15)
        ->assertHasNoErrors(['mountedActions.0.data.events.row.stoppage_minute'])
        ->set('mountedActions.0.data.events.row.minute', 60)
        ->assertSet('mountedActions.0.data.events.row.stoppage_minute', null)
        ->set('mountedActions.0.data.extra_time_played', true)
        ->assertMountedActionModalSee('Extra time babak 1')
        ->set('mountedActions.0.data.events.row.period', 'extra_time_first')
        ->set('mountedActions.0.data.events.row.minute', 55)
        ->assertHasErrors(['mountedActions.0.data.events.row.minute'])
        ->set('mountedActions.0.data.events.row.minute', 15)
        ->set('mountedActions.0.data.events.row.stoppage_minute', 11)
        ->assertHasErrors(['mountedActions.0.data.events.row.stoppage_minute'])
        ->set('mountedActions.0.data.events.row.stoppage_minute', 10)
        ->assertHasNoErrors(['mountedActions.0.data.events.row.stoppage_minute']);
});

test('event dropdowns only offer players who can take that event at that minute', function (): void {
    [$actor, $match, $homeRoster] = cupMatchAwaitingResult();
    CompetitionMatch::query()->whereKey($match->getKey())->update(['status' => CompetitionMatchStatus::Scheduled->value]);
    $bench = CompetitionRoster::factory()->create([
        'competition_entry_id' => $homeRoster->competition_entry_id,
        'student_id' => Student::factory()->create(['tenant_id' => $homeRoster->entry->tenant_id])->getKey(),
    ]);
    CompetitionRoster::query()->whereKey($bench->getKey())->update(['status' => CompetitionRosterStatus::Verified->value]);
    $lineups = app(MatchLineupService::class);
    $lineups->add($match->fresh(), $homeRoster, 'starter', false, 1, $actor);
    $lineups->add($match->fresh(), $bench->fresh(), 'substitute', false, 2, $actor);
    CompetitionMatch::query()->whereKey($match->getKey())->update(['status' => CompetitionMatchStatus::Live->value]);

    $this->actingAs($actor, 'lts');
    Filament::setCurrentPanel(Filament::getPanel('lts'));

    $component = Livewire::withQueryParams(['category' => $match->competition_category_id])
        ->test(CompetitionBracketPage::class)
        ->mountAction('matchInput', ['matchId' => (string) $match->getKey()]);
    $teamId = (string) $homeRoster->competition_entry_id;
    $row = fn (string $type, int $minute, array $extra = []): array => [
        'type' => $type, 'competition_entry_id' => $teamId, 'period' => 'regular_time', 'minute' => $minute, ...$extra,
    ];
    $field = function (array $rows, string $name) use ($component) {
        $component->set('mountedActions.0.data.events', $rows);

        return $component->instance()->getSchema('mountedActionSchema0')->getFlatFields(withHidden: true)["events.current.{$name}"];
    };
    $players = fn (array $rows, string $name = 'competition_roster_id'): array => array_keys($field($rows, $name)->getOptions());
    $starterId = (string) $homeRoster->getKey();
    $benchId = (string) $bench->getKey();
    $redCard = ['card' => $row('red_card', 40, ['competition_roster_id' => $starterId])];
    $swap = ['swap' => $row('substitution', 50, ['competition_roster_id' => $starterId, 'secondary_competition_roster_id' => $benchId])];

    expect($players(['current' => $row('substitution', 60)]))->toBe([$starterId])
        ->and($players(['current' => $row('substitution', 60)], 'secondary_competition_roster_id'))->toBe([$benchId])
        ->and($players([...$swap, 'current' => $row('substitution', 60)]))->toBe([$benchId])
        ->and($players([...$redCard, 'current' => $row('goal', 30)]))->toContain($starterId)
        ->and($players([...$redCard, 'current' => $row('goal', 60)]))->not->toContain($starterId)
        ->and($field(['current' => $row('goal', 60)], 'type')->isOptionDisabled('second_yellow_red', 'x'))->toBeTrue();

    $yellow = ['card' => $row('yellow_card', 20, ['competition_roster_id' => $starterId])];

    expect($field([...$yellow, 'current' => $row('goal', 60)], 'type')->isOptionDisabled('second_yellow_red', 'x'))->toBeFalse()
        ->and($players([...$yellow, 'current' => $row('yellow_card', 60)]))->not->toContain($starterId)
        ->and($players([...$yellow, 'current' => $row('second_yellow_red', 60)]))->toBe([$starterId]);
});

test('service errors for match events land on the matching form field', function (string $field): void {
    expect(MatchResultFormSupport::mapToMountedAction([$field => ['Pesan']]))
        ->toBe(["mountedActions.0.data.{$field}" => ['Pesan']]);
})->with(['type', 'competition_entry_id', 'primary_competition_roster_id', 'secondary_competition_roster_id', 'minute', 'stoppage_minute', 'competition_roster_id', 'is_captain', 'sort_order']);

test('a second captain is refused with a message instead of silently', function (): void {
    [$actor, $match, $homeRoster] = cupMatchAwaitingResult();
    CompetitionMatch::query()->whereKey($match->getKey())->update(['status' => CompetitionMatchStatus::Scheduled->value]);
    $secondRoster = CompetitionRoster::factory()->create([
        'competition_entry_id' => $homeRoster->competition_entry_id,
        'student_id' => Student::factory()->create(['tenant_id' => $homeRoster->entry->tenant_id])->getKey(),
    ]);
    CompetitionRoster::query()->whereKey($secondRoster->getKey())->update(['status' => CompetitionRosterStatus::Verified->value]);

    $this->actingAs($actor, 'lts');
    Filament::setCurrentPanel(Filament::getPanel('lts'));

    $addAsCaptain = fn (CompetitionRoster $roster) => Livewire::test(MatchLineupsRelationManager::class, [
        'ownerRecord' => $match->fresh(),
        'pageClass' => ViewCompetitionMatchOperations::class,
    ])->callAction(TestAction::make('addToLineup')->table($roster), ['role' => 'starter', 'is_captain' => true, 'sort_order' => 1]);

    $addAsCaptain($homeRoster)->assertHasNoActionErrors()->assertNotified('Pemain masuk susunan');
    $addAsCaptain($secondRoster->refresh())->assertHasActionErrors(['is_captain'])->assertNotified('Susunan belum bisa disimpan');
});

test('the bracket card shows the penalty score of a match decided on penalties', function (): void {
    [$actor, $match, $homeRoster, $awayRoster] = cupMatchAwaitingResult();
    $this->actingAs($actor, 'lts');
    Filament::setCurrentPanel(Filament::getPanel('lts'));

    Livewire::test(ViewCompetitionMatchOperations::class, ['record' => $match->getKey()])
        ->callAction('confirmResult', [
            'actual_started_at' => $match->actual_started_at->format('Y-m-d H:i:s'),
            'actual_ended_at' => $match->actual_ended_at->format('Y-m-d H:i:s'),
            'goals' => [awayGoalPayload($awayRoster)],
            ...penaltyShootoutPayload($homeRoster, $awayRoster, 5, 4),
        ])->assertHasNoActionErrors();
    CompetitionMatch::query()->whereKey($match->getKey())->update(['kickoff_at' => '2026-12-28 08:00:00']);

    Livewire::withQueryParams(['category' => $match->competition_category_id])->test(CompetitionBracketPage::class)
        ->assertSee('Adu penalti 5 – 4')
        ->assertSee('28 Des 2026, 15:00 WIB');
});

test('result form records missing goal scorers into the match timeline', function (): void {
    [$actor, $match, $homeRoster, $awayRoster] = cupMatchAwaitingResult();

    $this->actingAs($actor, 'lts');
    Filament::setCurrentPanel(Filament::getPanel('lts'));

    Livewire::test(ViewCompetitionMatchOperations::class, ['record' => $match->getKey()])
        ->callAction('confirmResult', [
            'actual_started_at' => $match->actual_started_at->format('Y-m-d H:i:s'),
            'actual_ended_at' => $match->actual_ended_at->format('Y-m-d H:i:s'),
            'goals' => [[...awayGoalPayload($awayRoster, 90), 'stoppage_minute' => 2]],
            ...penaltyShootoutPayload($homeRoster, $awayRoster, 5, 4),
        ])
        ->assertHasNoActionErrors()
        ->assertNotified('Hasil resmi dikonfirmasi');

    $goal = MatchEvent::query()->where('competition_match_id', $match->getKey())->where('minute', 90)->firstOrFail();

    expect($goal->type->value)->toBe('goal')
        ->and($goal->primary_competition_roster_id)->toBe($awayRoster->getKey())
        ->and($goal->competition_entry_id)->toBe($awayRoster->competition_entry_id)
        ->and($goal->stoppage_minute)->toBe(2)
        ->and(MatchEvent::query()->where('competition_match_id', $match->getKey())->count())->toBe(2)
        ->and($match->fresh()->status)->toBe(CompetitionMatchStatus::Completed);
});

test('result form rolls back goals when the result cannot be confirmed', function (): void {
    [$actor, $match, , $awayRoster] = cupMatchAwaitingResult();

    $this->actingAs($actor, 'lts');
    Filament::setCurrentPanel(Filament::getPanel('lts'));

    Livewire::test(ViewCompetitionMatchOperations::class, ['record' => $match->getKey()])
        ->callAction('confirmResult', [
            'actual_started_at' => $match->actual_started_at->format('Y-m-d H:i:s'),
            'actual_ended_at' => $match->actual_ended_at->format('Y-m-d H:i:s'),
            'goals' => [[...awayGoalPayload($awayRoster), 'period' => 'extra_time_first', 'minute' => 5]],
            'extra_time_played' => false,
            'penalties_played' => false,
        ])
        ->assertHasActionErrors(['goals'])
        ->assertNotified('Gagal mengonfirmasi hasil resmi');

    expect(MatchEvent::query()->where('competition_match_id', $match->getKey())->count())->toBe(1)
        ->and($match->fresh()->status)->toBe(CompetitionMatchStatus::AwaitingResult);
});

test('the regular timeline tab stays locked while the match awaits a result', function (): void {
    [$actor, $match, $homeRoster] = cupMatchAwaitingResult();

    $this->actingAs($actor, 'lts');
    Filament::setCurrentPanel(Filament::getPanel('lts'));

    Livewire::test(MatchEventsRelationManager::class, [
        'ownerRecord' => $match,
        'pageClass' => ViewCompetitionMatchOperations::class,
    ])->assertActionHidden(TestAction::make('recordEvent')->table());

    $event = new MatchEvent([
        'competition_entry_id' => $homeRoster->competition_entry_id,
        'type' => 'goal',
        'primary_competition_roster_id' => $homeRoster->getKey(),
        'minute' => 20,
    ]);
    $event->competition_match_id = $match->getKey();
    $event->sequence_number = 9;
    $event->authorizeMutation();

    expect(fn () => $event->save())->toThrow(ValidationException::class);
});

test('public match snapshot and card show the winner decided by penalties and dim the loser', function (): void {
    [$actor, $match, $homeRoster, $awayRoster] = cupMatchAwaitingResult();

    $this->actingAs($actor, 'lts');
    Filament::setCurrentPanel(Filament::getPanel('lts'));

    Livewire::test(ViewCompetitionMatchOperations::class, ['record' => $match->getKey()])
        ->callAction('confirmResult', [
            'actual_started_at' => $match->actual_started_at->format('Y-m-d H:i:s'),
            'actual_ended_at' => $match->actual_ended_at->format('Y-m-d H:i:s'),
            'goals' => [awayGoalPayload($awayRoster)],
            ...penaltyShootoutPayload($homeRoster, $awayRoster, 4, 5),
        ])
        ->assertHasNoActionErrors();

    $match = $match->fresh(['homeEntry.tenant', 'awayEntry.tenant', 'result', 'category.competition', 'round']);
    $snapshot = app(MatchLiveSnapshotService::class)->forMatch($match);
    $html = Blade::render('<x-football.match-card :match="$match" />', ['match' => $match]);

    expect($snapshot['winner'])->toBe('away')
        ->and($snapshot['score_state'])->toBe('official')
        ->and(substr_count($html, 'Pemenang'))->toBe(1)
        ->and($html)->toContain('menang adu penalti')
        ->and($html)->toContain('4–5')
        ->and($html)->toContain('text-slate-500');

    $this->get(route('public.matches.show', ['match' => $match->getKey()]))
        ->assertOk()
        ->assertSee('Pemenang')
        ->assertSee('menang adu penalti');
});

test('public match snapshot reports home win draw and no winner before confirmation', function (): void {
    [$actor, $match] = cupMatchAwaitingResult();

    expect(app(MatchLiveSnapshotService::class)->forMatch($match->fresh())['winner'])->toBeNull();

    $this->actingAs($actor, 'lts');
    Filament::setCurrentPanel(Filament::getPanel('lts'));

    Livewire::test(ViewCompetitionMatchOperations::class, ['record' => $match->getKey()])
        ->callAction('confirmResult', [
            'actual_started_at' => $match->actual_started_at->format('Y-m-d H:i:s'),
            'actual_ended_at' => $match->actual_ended_at->format('Y-m-d H:i:s'),
            'penalties_played' => false,
        ])
        ->assertHasNoActionErrors();

    $match = $match->fresh(['homeEntry.tenant', 'awayEntry.tenant', 'result', 'category.competition', 'round']);
    $html = Blade::render('<x-football.match-card :match="$match" />', ['match' => $match]);

    expect(app(MatchLiveSnapshotService::class)->forMatch($match)['winner'])->toBe('home')
        ->and(substr_count($html, 'Pemenang'))->toBe(1)
        ->and($html)->not->toContain('menang adu penalti')
        ->and($html)->not->toContain('>Seri<');
});

test('public match page merges several goals of one scorer into a single row with comma separated minutes', function (): void {
    [$actor, $match, , $awayRoster] = cupMatchAwaitingResult();

    $this->actingAs($actor, 'lts');
    Filament::setCurrentPanel(Filament::getPanel('lts'));

    Livewire::test(ViewCompetitionMatchOperations::class, ['record' => $match->getKey()])
        ->callAction('confirmResult', [
            'actual_started_at' => $match->actual_started_at->format('Y-m-d H:i:s'),
            'actual_ended_at' => $match->actual_ended_at->format('Y-m-d H:i:s'),
            'goals' => [awayGoalPayload($awayRoster, 70), awayGoalPayload($awayRoster, 85)],
            'penalties_played' => false,
        ])
        ->assertHasNoActionErrors();

    $html = $this->get(route('public.matches.show', ['match' => $match->getKey()]))
        ->assertOk()
        ->getContent();

    expect(substr_count($html, "70\u{2032}, 85\u{2032}"))->toBe(1);
});

test('live events preview counts only goals and lists scorers and cards', function (): void {
    [$actor, $match, $homeRoster, $awayRoster] = cupMatchAwaitingResult();
    $match = $match->fresh(['homeEntry.tenant', 'awayEntry.tenant']);

    $pending = [
        ['type' => 'goal', 'competition_entry_id' => (string) $match->away_entry_id, 'competition_roster_id' => $awayRoster->getKey(), 'minute' => 10],
        ['type' => 'yellow_card', 'competition_entry_id' => (string) $match->away_entry_id, 'competition_roster_id' => $awayRoster->getKey(), 'minute' => 20],
        ['type' => 'own_goal', 'competition_entry_id' => (string) $match->home_entry_id, 'competition_roster_id' => $awayRoster->getKey(), 'minute' => 30],
    ];

    $existing = app(MatchEventScoreProjection::class)->forMatch($match);
    $score = MatchResultFormSupport::scoreWithPendingGoals($match, $pending);

    expect($score['away'])->toBe($existing['away_goals'] + 1)
        ->and($score['home'])->toBe($existing['home_goals'] + 1);
});

test('locking the bracket starts a competition that is still in registration', function (): void {
    [$actor, $match] = cupMatchAwaitingResult();
    $category = $match->category;
    $competition = $category->competition;

    CompetitionBracket::query()->where('competition_category_id', $category->getKey())->update(['status' => 'generated']);
    Competition::query()->whereKey($competition->getKey())->update(['status' => CompetitionStatus::Registration->value]);

    $this->actingAs($actor, 'lts');
    Filament::setCurrentPanel(Filament::getPanel('lts'));

    Livewire::test(CompetitionBracketPage::class, ['categoryId' => (string) $category->getKey()])
        ->call('lock')
        ->assertNotified('Bagan dikunci dan kompetisi kini Berjalan');

    expect($competition->fresh()->status)->toBe(CompetitionStatus::Active);
});

test('locking and reopening the bracket asks for confirmation through a Filament modal', function (): void {
    [$actor, $match] = cupMatchAwaitingResult();
    $category = $match->category;

    CompetitionBracket::query()->where('competition_category_id', $category->getKey())->update(['status' => 'generated']);

    $this->actingAs($actor, 'lts');
    Filament::setCurrentPanel(Filament::getPanel('lts'));

    $page = Livewire::test(CompetitionBracketPage::class, ['categoryId' => (string) $category->getKey()]);

    $page->mountAction('lockBracket')
        ->assertActionMounted('lockBracket')
        ->assertNotNotified();

    expect($page->instance()->getMountedAction()->getModalDescription())->toBe('Setelah dikunci, tim tidak dapat dipindah dan bagan langsung tampil di halaman publik. Jadwal pertandingan bisa diisi setelah ini.');

    expect(CompetitionBracket::query()->where('competition_category_id', $category->getKey())->value('status'))->toBe(CompetitionBracketStatus::Generated);

    $page->callMountedAction()->assertNotified();

    expect(CompetitionBracket::query()->where('competition_category_id', $category->getKey())->value('status'))->not->toBe(CompetitionBracketStatus::Generated);
});

test('bracket page lists quick-pick categories and selects one with progress summary', function (): void {
    [$actor, $match] = cupMatchAwaitingResult();
    $category = $match->category;

    $this->actingAs($actor, 'lts');
    Filament::setCurrentPanel(Filament::getPanel('lts'));

    Livewire::test(CompetitionBracketPage::class)
        ->assertSee('Pilih cepat')
        ->assertSee($category->competition->name)
        ->call('selectCategory', (string) $category->getKey())
        ->assertSet('categoryId', (string) $category->getKey())
        ->assertDontSee('Pilih cepat')
        ->assertSee('pertandingan selesai');
});

test('bracket page rejects selecting a category that is not a cup category', function (): void {
    [$actor] = cupMatchAwaitingResult();

    $this->actingAs($actor, 'lts');
    Filament::setCurrentPanel(Filament::getPanel('lts'));

    $page = Livewire::test(CompetitionBracketPage::class);

    $page->call('selectCategory', (string) Str::uuid())->assertNotFound();

    expect($page->get('categoryId'))->toBeNull();
});

test('public competition pages render the redesigned hero, tabs and match filters', function (): void {
    [, $match] = cupMatchAwaitingResult();
    $competition = $match->category->competition;
    $category = $match->category;

    $this->get(route('public.competitions.index'))
        ->assertOk()
        ->assertSee($competition->name)
        ->assertSee('Lihat detail kompetisi')
        ->assertSee('Kategori tersedia');

    $this->get(route('public.competitions.matches', ['competition' => $competition->slug, 'category' => $category->slug]))
        ->assertOk()
        ->assertSee('Tim terdaftar')
        ->assertSee('Filter status pertandingan')
        ->assertSee('Jadwal pertandingan');
});

test('public competition list shows the newest competition first', function (): void {
    [, $match] = cupMatchAwaitingResult();
    $newest = $match->category->competition;
    $oldest = Competition::factory()->create(['name' => 'Kompetisi Lama Arsip', 'type' => CompetitionType::League]);
    Competition::query()->whereKey($oldest->getKey())->update(['status' => CompetitionStatus::Active->value, 'created_at' => now()->subYear()]);
    Competition::query()->whereKey($newest->getKey())->update(['created_at' => now()]);

    $this->get(route('public.competitions.index'))
        ->assertOk()
        ->assertSeeInOrder([$newest->name, 'Kompetisi Lama Arsip']);
});

test('featured competition is shown first with the featured label while others follow', function (): void {
    [, $match] = cupMatchAwaitingResult();
    $newest = $match->category->competition;
    $featured = Competition::factory()->create(['name' => 'Kompetisi Pilihan Utama', 'type' => CompetitionType::League, 'is_featured' => true]);
    Competition::query()->whereKey($featured->getKey())->update(['status' => CompetitionStatus::Active->value, 'created_at' => now()->subYear()]);
    Competition::query()->whereKey($newest->getKey())->update(['created_at' => now()]);

    $this->get(route('public.competitions.index'))
        ->assertOk()
        ->assertSeeInOrder(['Unggulan', 'Kompetisi Pilihan Utama', $newest->name]);
});

test('the newest competition leads without the featured label when none is featured', function (): void {
    [, $match] = cupMatchAwaitingResult();

    $this->get(route('public.competitions.index'))
        ->assertOk()
        ->assertSee($match->category->competition->name)
        ->assertDontSee('Unggulan');
});

test('featuring a competition unfeatures the previously featured one', function (): void {
    $first = Competition::factory()->create(['is_featured' => true]);
    $second = Competition::factory()->create(['is_featured' => true]);

    expect($first->refresh()->is_featured)->toBeFalse()
        ->and($second->refresh()->is_featured)->toBeTrue();

    $first->update(['is_featured' => true]);

    expect($first->refresh()->is_featured)->toBeTrue()
        ->and($second->refresh()->is_featured)->toBeFalse()
        ->and(Competition::query()->where('is_featured', true)->count())->toBe(1);
});

test('updating other fields or unfeaturing does not change the featured competition', function (): void {
    $featured = Competition::factory()->create(['is_featured' => true]);
    $other = Competition::factory()->create();

    $other->update(['season_label' => '2028']);
    expect($featured->refresh()->is_featured)->toBeTrue();

    $featured->update(['is_featured' => false]);
    expect(Competition::query()->where('is_featured', true)->count())->toBe(0);
});

test('competition featured flag defaults to false and persists when set', function (): void {
    expect(Competition::factory()->create(['is_featured' => true])->refresh()->is_featured)->toBeTrue()
        ->and(Competition::factory()->create()->refresh()->is_featured)->toBeFalse();
});

function addAwayBenchPlayer(CompetitionRoster $awayRoster): CompetitionRoster
{
    $student = Student::factory()->create(['tenant_id' => $awayRoster->entry->tenant_id, 'name' => 'Garuda Bench']);
    $bench = CompetitionRoster::factory()->create(['competition_entry_id' => $awayRoster->competition_entry_id, 'student_id' => $student->getKey()]);
    CompetitionRoster::query()->whereKey($bench->getKey())->update(['status' => CompetitionRosterStatus::Verified->value]);

    return $bench->refresh();
}

function putInLineup(CompetitionMatch $match, CompetitionRoster $roster, string $role): void
{
    $lineup = new MatchLineup(['competition_roster_id' => $roster->getKey(), 'role' => $role, 'is_captain' => false, 'sort_order' => 1]);
    $lineup->competition_match_id = $match->getKey();
    $lineup->authorizeMutation();
    $lineup->save();
}

test('result form records a full chronology: cards and substitutions, not only goals', function (): void {
    [$actor, $match, , $awayRoster] = cupMatchAwaitingResult();
    $bench = addAwayBenchPlayer($awayRoster);
    putInLineup($match, $awayRoster, 'starter');
    putInLineup($match, $bench, 'substitute');

    $this->actingAs($actor, 'lts');
    Filament::setCurrentPanel(Filament::getPanel('lts'));

    $times = [
        'actual_started_at' => $match->actual_started_at->format('Y-m-d H:i:s'),
        'actual_ended_at' => $match->actual_ended_at->format('Y-m-d H:i:s'),
    ];
    $awayEntryId = $awayRoster->competition_entry_id;

    Livewire::test(ViewCompetitionMatchOperations::class, ['record' => $match->getKey()])
        ->callAction('saveResultDraft', [
            ...$times,
            'goals' => [
                ['type' => 'yellow_card', 'competition_entry_id' => $awayEntryId, 'competition_roster_id' => $awayRoster->getKey(), 'period' => 'regular_time', 'minute' => 30],
                ['type' => 'substitution', 'competition_entry_id' => $awayEntryId, 'competition_roster_id' => $awayRoster->getKey(), 'secondary_competition_roster_id' => $bench->getKey(), 'period' => 'regular_time', 'minute' => 60],
            ],
        ])
        ->assertHasNoActionErrors()
        ->assertNotified('Draf hasil disimpan');

    $events = MatchEvent::query()->where('competition_match_id', $match->getKey())->orderBy('minute')->get();
    $substitution = $events->firstWhere('type.value', 'substitution');

    expect($events->pluck('type.value')->all())->toBe(['goal', 'yellow_card', 'substitution'])
        ->and((string) $substitution->primary_competition_roster_id)->toBe((string) $awayRoster->getKey())
        ->and((string) $substitution->secondary_competition_roster_id)->toBe((string) $bench->getKey());

    $draft = MatchResult::query()->where('competition_match_id', $match->getKey())->firstOrFail();

    expect($draft->home_score)->toBe(1)->and($draft->away_score)->toBe(0);
});

test('result form rejects a substitution when the players are not in the match lineup', function (): void {
    [$actor, $match, , $awayRoster] = cupMatchAwaitingResult();
    $bench = addAwayBenchPlayer($awayRoster);

    $this->actingAs($actor, 'lts');
    Filament::setCurrentPanel(Filament::getPanel('lts'));

    Livewire::test(ViewCompetitionMatchOperations::class, ['record' => $match->getKey()])
        ->callAction('saveResultDraft', [
            'actual_started_at' => $match->actual_started_at->format('Y-m-d H:i:s'),
            'actual_ended_at' => $match->actual_ended_at->format('Y-m-d H:i:s'),
            'goals' => [
                ['type' => 'substitution', 'competition_entry_id' => $awayRoster->competition_entry_id, 'competition_roster_id' => $awayRoster->getKey(), 'secondary_competition_roster_id' => $bench->getKey(), 'period' => 'regular_time', 'minute' => 60],
            ],
        ])
        ->assertNotified('Gagal menyimpan draf hasil');

    expect(MatchEvent::query()->where('competition_match_id', $match->getKey())->count())->toBe(1);
});

test('the result form chronology offers every event type', function (): void {
    [$actor, $match] = cupMatchAwaitingResult();

    $this->actingAs($actor, 'lts');

    $repeater = MatchResultFormSupport::goalsRepeater($match);
    $type = collect($repeater->getDefaultChildComponents())->first(fn ($component) => $component->getName() === 'type');

    expect($repeater->getLabel())->toBe('Kejadian yang belum tercatat')
        ->and(array_keys($type->getOptions()))->toEqualCanonicalizing(array_map(fn (MatchEventType $case): string => $case->value, MatchEventType::cases()));
});

test('the live bracket form uses the same full chronology: cards and substitutions are recorded with the result', function (): void {
    [$actor, $match, , $awayRoster] = cupMatchAwaitingResult();
    $bench = addAwayBenchPlayer($awayRoster);
    putInLineup($match, $awayRoster, 'starter');
    putInLineup($match, $bench, 'substitute');
    CompetitionMatch::query()->whereKey($match->getKey())->update(['status' => CompetitionMatchStatus::Live->value]);

    $this->actingAs($actor, 'lts');
    Filament::setCurrentPanel(Filament::getPanel('lts'));

    $awayEntryId = $awayRoster->competition_entry_id;

    Livewire::test(CompetitionBracketPage::class)
        ->set('categoryId', $match->competition_category_id)
        ->callAction('liveMatchInput', [
            'events' => [
                ['type' => 'yellow_card', 'competition_entry_id' => $awayEntryId, 'competition_roster_id' => $awayRoster->getKey(), 'period' => 'regular_time', 'minute' => 30],
                ['type' => 'substitution', 'competition_entry_id' => $awayEntryId, 'competition_roster_id' => $awayRoster->getKey(), 'secondary_competition_roster_id' => $bench->getKey(), 'period' => 'regular_time', 'minute' => 60],
            ],
            'penalties_played' => false,
        ], ['matchId' => $match->getKey()])
        ->assertHasNoActionErrors();

    $types = MatchEvent::query()->where('competition_match_id', $match->getKey())->orderBy('minute')->pluck('type')->map(fn ($type) => $type->value)->all();

    expect($types)->toBe(['goal', 'yellow_card', 'substitution'])
        ->and($match->fresh()->status)->toBe(CompetitionMatchStatus::Completed);

    $repeater = MatchResultFormSupport::eventsRepeater($match);

    expect($repeater->getLabel())->toBe('Daftar kejadian');
});

test('injury time is only accepted at the end of each half: up to 15 in normal time and 10 in extra time', function (): void {
    [$actor, $match, $homeRoster] = cupMatchAwaitingResult();
    CompetitionMatch::query()->whereKey($match->getKey())->update(['status' => CompetitionMatchStatus::Live->value]);
    $events = app(MatchEventService::class);
    $record = fn (int $minute, ?int $stoppage) => $events->create($match->fresh(), [
        'type' => 'yellow_card',
        'competition_entry_id' => (string) $homeRoster->competition_entry_id,
        'primary_competition_roster_id' => (string) $homeRoster->getKey(),
        'secondary_competition_roster_id' => null,
        'minute' => $minute,
        'stoppage_minute' => $stoppage,
        'notes' => null,
    ], $actor);

    expect(fn () => $record(30, 2))->toThrow(ValidationException::class)
        ->and(fn () => $record(90, 16))->toThrow(ValidationException::class)
        ->and(fn () => $record(105, 11))->toThrow(ValidationException::class)
        ->and(fn () => $record(120, 11))->toThrow(ValidationException::class)
        ->and($record(45, 15)->stoppage_minute)->toBe(15);

    $match->events()->delete();
});

test('a penalty goal counts for the scoring team, for the scorer, and is shown on the public page', function (): void {
    [$actor, $match, , $awayRoster] = cupMatchAwaitingResult();
    CompetitionMatch::query()->whereKey($match->getKey())->update(['status' => CompetitionMatchStatus::Live->value]);

    $this->actingAs($actor, 'lts');
    Filament::setCurrentPanel(Filament::getPanel('lts'));

    $awayEntryId = (string) $awayRoster->competition_entry_id;

    Livewire::test(CompetitionBracketPage::class)
        ->set('categoryId', $match->competition_category_id)
        ->callAction('liveMatchInput', [
            'events' => [
                ['type' => 'penalty_goal', 'competition_entry_id' => $awayEntryId, 'competition_roster_id' => $awayRoster->getKey(), 'period' => 'regular_time', 'minute' => 45, 'stoppage_minute' => 3],
                ['type' => 'goal', 'competition_entry_id' => $awayEntryId, 'competition_roster_id' => $awayRoster->getKey(), 'period' => 'regular_time', 'minute' => 80],
            ],
        ], ['matchId' => $match->getKey()])
        ->assertHasNoActionErrors();

    $result = MatchResult::query()->where('competition_match_id', $match->getKey())->firstOrFail();
    $penaltyGoal = MatchEvent::query()->where('competition_match_id', $match->getKey())->where('type', 'penalty_goal')->firstOrFail();
    $snapshot = app(MatchLiveSnapshotService::class)->forMatch($match->fresh());

    expect([$result->home_score, $result->away_score])->toBe([1, 2])
        ->and([$penaltyGoal->minute, $penaltyGoal->stoppage_minute])->toBe([45, 3])
        ->and(CompetitionPlayerStatistic::query()->where('competition_roster_id', $awayRoster->getKey())->value('goals'))->toBe(2)
        ->and(collect($snapshot['events'])->firstWhere('type', 'penalty_goal')['is_penalty_goal'])->toBeTrue();

    $this->get(route('public.matches.show', ['match' => $match->getKey()]))
        ->assertOk()
        ->assertSee('Gol penalti')
        ->assertSee('45′+3 (P)', false);
});

test('the live bracket form records the shoot-out kick by kick with alternating teams', function (): void {
    [$actor, $match, $homeRoster, $awayRoster] = cupMatchAwaitingResult();
    CompetitionMatch::query()->whereKey($match->getKey())->update(['status' => CompetitionMatchStatus::Live->value]);

    $this->actingAs($actor, 'lts');
    Filament::setCurrentPanel(Filament::getPanel('lts'));

    $awayEntryId = (string) $awayRoster->competition_entry_id;
    $equaliser = ['type' => 'goal', 'competition_entry_id' => $awayEntryId, 'competition_roster_id' => $awayRoster->getKey(), 'period' => 'regular_time', 'minute' => 80];
    $page = fn () => Livewire::test(CompetitionBracketPage::class)->set('categoryId', $match->competition_category_id);

    $page()->callAction('liveMatchInput', [
        'events' => [$equaliser],
        'penalties_played' => true,
        'penalty_first_entry_id' => $awayEntryId,
        'penalty_kicks' => [
            ['competition_roster_id' => $homeRoster->getKey(), 'outcome' => 'scored'],
            ['competition_roster_id' => $homeRoster->getKey(), 'outcome' => 'scored'],
        ],
    ], ['matchId' => $match->getKey()])
        ->assertHasActionErrors();

    expect($match->fresh()->status)->toBe(CompetitionMatchStatus::Live)
        ->and(MatchPenaltyKick::query()->count())->toBe(0);

    $page()->callAction('liveMatchInput', [
        'events' => [$equaliser],
        ...penaltyShootoutPayload($awayRoster, $homeRoster, 4, 3),
    ], ['matchId' => $match->getKey()])
        ->assertHasNoActionErrors()
        ->assertNotified('Hasil dikonfirmasi dan pemenang diteruskan ke babak berikutnya');

    $kicks = MatchPenaltyKick::query()->where('competition_match_id', $match->getKey())->orderBy('kick_number')->get();
    $result = MatchResult::query()->where('competition_match_id', $match->getKey())->firstOrFail();

    expect($kicks)->toHaveCount(8)
        ->and($kicks->pluck('competition_entry_id')->unique()->values()->all())->toBe([$awayEntryId, (string) $homeRoster->competition_entry_id])
        ->and($kicks->first()->competition_entry_id)->toBe($awayEntryId)
        ->and($kicks->where('is_scored', false)->pluck('kick_number')->all())->toBe([8])
        ->and([$result->home_penalty_score, $result->away_penalty_score])->toBe([3, 4])
        ->and($result->decision_method->value)->toBe('penalties');

    $snapshot = app(MatchLiveSnapshotService::class)->forMatch($match->fresh());

    expect($snapshot['penalty_rounds'])->toHaveCount(4)
        ->and($snapshot['penalty_rounds'][3]['home'])->toBe(['player_name' => 'Kencana Player', 'scored' => false])
        ->and($snapshot['penalty_rounds'][0]['away'])->toBe(['player_name' => 'Garuda Player', 'scored' => true]);

    $this->get(route('public.matches.show', ['match' => $match->getKey()]))
        ->assertOk()
        ->assertSee('Urutan adu penalti')
        ->assertSee('Garuda Player');
});

test('shoot-out kickers are offered from the team whose turn it is and sent-off players are left out', function (): void {
    [$actor, $match, $homeRoster, $awayRoster] = cupMatchAwaitingResult();
    CompetitionMatch::query()->whereKey($match->getKey())->update(['status' => CompetitionMatchStatus::Live->value]);

    $this->actingAs($actor, 'lts');
    Filament::setCurrentPanel(Filament::getPanel('lts'));

    $awayEntryId = (string) $awayRoster->competition_entry_id;
    $component = Livewire::withQueryParams(['category' => $match->competition_category_id])
        ->test(CompetitionBracketPage::class)
        ->mountAction('matchInput', ['matchId' => (string) $match->getKey()])
        ->set('mountedActions.0.data.events', ['goal' => ['type' => 'goal', 'competition_entry_id' => $awayEntryId, 'competition_roster_id' => $awayRoster->getKey(), 'period' => 'regular_time', 'minute' => 80]])
        ->set('mountedActions.0.data.penalties_played', true)
        ->set('mountedActions.0.data.penalty_first_entry_id', $awayEntryId)
        ->set('mountedActions.0.data.penalty_kicks', ['first' => ['outcome' => 'scored'], 'second' => ['outcome' => 'missed']])
        ->assertMountedActionModalSee('Tendangan ke-1 · Garuda')
        ->assertMountedActionModalSee('Tendangan ke-2 · Kencana');
    $kickers = fn (string $row): array => array_keys($component->instance()->getSchema('mountedActionSchema0')
        ->getFlatFields(withHidden: true)["penalty_kicks.{$row}.competition_roster_id"]->getOptions());

    expect($kickers('first'))->toBe([(string) $awayRoster->getKey()])
        ->and($kickers('second'))->toBe([(string) $homeRoster->getKey()]);

    $component->set('mountedActions.0.data.events.red', ['type' => 'red_card', 'competition_entry_id' => (string) $homeRoster->competition_entry_id, 'competition_roster_id' => $homeRoster->getKey(), 'period' => 'regular_time', 'minute' => 85]);

    expect($kickers('second'))->toBe([]);
});

test('the result form reopens with the recorded shoot-out kicks', function (): void {
    [$actor, $match, $homeRoster, $awayRoster] = cupMatchAwaitingResult();

    $this->actingAs($actor, 'lts');
    Filament::setCurrentPanel(Filament::getPanel('lts'));

    Livewire::test(ViewCompetitionMatchOperations::class, ['record' => $match->getKey()])
        ->callAction('saveResultDraft', [
            'actual_started_at' => $match->actual_started_at->format('Y-m-d H:i:s'),
            'actual_ended_at' => $match->actual_ended_at->format('Y-m-d H:i:s'),
            'goals' => [awayGoalPayload($awayRoster)],
            ...penaltyShootoutPayload($homeRoster, $awayRoster, 2, 1),
        ])
        ->assertHasNoActionErrors();

    expect(MatchResultFormSupport::penaltyDefaults($match->fresh()))->toBe([
        'penalty_first_entry_id' => (string) $homeRoster->competition_entry_id,
        'penalty_kicks' => [
            ['competition_roster_id' => (string) $homeRoster->getKey(), 'outcome' => 'scored'],
            ['competition_roster_id' => (string) $awayRoster->getKey(), 'outcome' => 'scored'],
            ['competition_roster_id' => (string) $homeRoster->getKey(), 'outcome' => 'scored'],
            ['competition_roster_id' => (string) $awayRoster->getKey(), 'outcome' => 'missed'],
        ],
    ])->and(MatchResult::query()->where('competition_match_id', $match->getKey())->value('home_penalty_score'))->toBe(2);
});

test('the shoot-out service refuses a kicker from the wrong team and a shoot-out without a winner', function (): void {
    [$actor, $match, $homeRoster, $awayRoster] = cupMatchAwaitingResult();
    $service = app(PenaltyShootoutService::class);
    $homeEntryId = (string) $homeRoster->competition_entry_id;

    expect(fn () => $service->record($match, $homeEntryId, [
        ['competition_roster_id' => (string) $awayRoster->getKey(), 'is_scored' => true],
    ], $actor))->toThrow(ValidationException::class, 'tendangan ke-1')
        ->and(fn () => $service->record($match, $homeEntryId, [
            ['competition_roster_id' => (string) $homeRoster->getKey(), 'is_scored' => true],
            ['competition_roster_id' => (string) $awayRoster->getKey(), 'is_scored' => true],
        ], $actor))->toThrow(ValidationException::class, 'masih seri')
        ->and($service->record($match, $homeEntryId, [
            ['competition_roster_id' => (string) $homeRoster->getKey(), 'is_scored' => false],
            ['competition_roster_id' => (string) $awayRoster->getKey(), 'is_scored' => true],
        ], $actor))->toBe(['home' => 0, 'away' => 1])
        ->and(MatchPenaltyKick::query()->where('competition_match_id', $match->getKey())->count())->toBe(2);
});
