<?php

use App\Enums\CompetitionMatchStatus;
use App\Enums\CompetitionStatus;
use App\Models\Competition;
use App\Models\CompetitionCategory;
use App\Models\CompetitionEntry;
use App\Models\CompetitionMatch;
use App\Models\CompetitionRoster;
use App\Models\LtsPermission;
use App\Models\LtsRole;
use App\Models\LtsUser;
use App\Models\Student;
use App\Services\MatchLiveSnapshotService;
use Filament\Facades\Filament;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

it('builds a provisional live snapshot with ordered public events and no private fields', function (): void {
    [$match, $home, $away, $homeRoster, $awayRoster] = task18SnapshotFixture(CompetitionMatchStatus::Live);
    task18Event($match, $home, $homeRoster, 'goal', 12, null, 'secret note one');
    task18Event($match, $home, $homeRoster, 'yellow_card', 12, null, 'secret note two');
    task18Event($match, $home, $homeRoster, 'red_card', 12, 2, 'secret note stoppage');
    task18Event($match, $home, $homeRoster, 'goal', 45, 2, 'secret note three');
    task18Event($match, $home, $awayRoster, 'own_goal', 60, null, 'secret note four');

    $snapshot = app(MatchLiveSnapshotService::class)->forMatch($match);

    expect($snapshot['home']['score'])->toBe(3)
        ->and($snapshot['away']['score'])->toBe(0)
        ->and($snapshot['score_state'])->toBe('provisional')
        ->and($snapshot['score_label'])->toBe('Skor sementara')
        ->and($snapshot['polling_required'])->toBeTrue()
        ->and($snapshot['events'])->toHaveCount(5)
        ->and(array_column($snapshot['events'], 'minute'))->toBe([12, 12, 12, 45, 60])
        ->and(array_column($snapshot['events'], 'stoppage_minute'))->toBe([null, null, 2, 2, null])
        ->and($snapshot['events'][0]['type_label'])->toBe('Gol')
        ->and($snapshot['events'][4]['is_own_goal'])->toBeTrue()
        ->and($snapshot['events'][4]['player_name'])->toBe($awayRoster->student->name)
        ->and($snapshot['events'][4]['team_name'])->toBe($home->display_name)
        ->and(json_encode($snapshot))->not->toContain('secret note')
        ->and(json_encode($snapshot))->not->toContain((string) $homeRoster->getKey())
        ->and(json_encode($snapshot))->not->toContain((string) $awayRoster->getKey());
});

it('uses only a confirmed official score after completion and keeps penalties separate', function (): void {
    [$match] = task18SnapshotFixture(CompetitionMatchStatus::Completed);
    DB::table('match_results')->insert([
        'id' => (string) Str::uuid(),
        'competition_match_id' => $match->getKey(),
        'status' => 'confirmed',
        'home_score' => 1,
        'away_score' => 1,
        'decision_method' => 'penalties',
        'home_penalty_score' => 5,
        'away_penalty_score' => 4,
        'confirmed_at' => now(),
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    $snapshot = app(MatchLiveSnapshotService::class)->forMatch($match);

    expect($snapshot['home']['score'])->toBe(1)
        ->and($snapshot['away']['score'])->toBe(1)
        ->and($snapshot['score_state'])->toBe('official')
        ->and($snapshot['score_label'])->toBe('Hasil resmi')
        ->and($snapshot['penalties'])->toBe(['home' => 5, 'away' => 4])
        ->and($snapshot['polling_required'])->toBeFalse();
});

it('does not invent a score or poll a scheduled match', function (): void {
    [$match] = task18SnapshotFixture(CompetitionMatchStatus::Scheduled);

    $snapshot = app(MatchLiveSnapshotService::class)->forMatch($match);

    expect($snapshot['home']['score'])->toBeNull()
        ->and($snapshot['away']['score'])->toBeNull()
        ->and($snapshot['score_state'])->toBeNull()
        ->and($snapshot['polling_required'])->toBeFalse();
});

it('labels awaiting-result score as provisional and uses the same score in the internal monitor', function (): void {
    [$match, $home, , $roster] = task18SnapshotFixture(CompetitionMatchStatus::AwaitingResult);
    task18Event($match, $home, $roster, 'goal', 33, null, null);

    $service = app(MatchLiveSnapshotService::class);
    $detailSnapshot = $service->forMatch($match);
    $monitorSnapshot = $service->monitor(['status' => 'awaiting_result'])[0];

    expect($detailSnapshot['score_state'])->toBe('provisional')
        ->and($detailSnapshot['score_label'])->toBe('Menunggu hasil resmi · Skor sementara')
        ->and($detailSnapshot['awaiting_official_result'])->toBeTrue()
        ->and($detailSnapshot['polling_required'])->toBeTrue()
        ->and($detailSnapshot['home']['score'])->toBe($monitorSnapshot['home']['score'])
        ->and($detailSnapshot['score_state'])->toBe($monitorSnapshot['score_state']);
});

it('serves snapshots only for publicly visible matches without private event attributes', function (): void {
    [$match, $home, , $homeRoster] = task18SnapshotFixture(CompetitionMatchStatus::Live);
    task18Event($match, $home, $homeRoster, 'goal', 7, null, 'must not leak');
    $matchUpdatedAt = $match->fresh()->updated_at;
    $eventCount = DB::table('match_events')->where('competition_match_id', $match->getKey())->count();

    $response = $this->getJson(route('public.matches.live', ['match' => $match->getKey()]));

    $response->assertOk()
        ->assertHeader('Cache-Control', 'no-store, private')
        ->assertJsonPath('match.status', 'live')
        ->assertJsonPath('home.score', 1)
        ->assertJsonPath('score_state', 'provisional')
        ->assertJsonMissingPath('events.0.notes')
        ->assertJsonMissingPath('events.0.primary_competition_roster_id')
        ->assertDontSee('must not leak');

    expect(DB::table('matches')->where('id', $match->getKey())->value('updated_at'))->toEqual($matchUpdatedAt)
        ->and(DB::table('match_events')->where('competition_match_id', $match->getKey())->count())->toBe($eventCount)
        ->and(DB::table('match_results')->where('competition_match_id', $match->getKey())->exists())->toBeFalse();
});

it('hides draft matches and matches in draft competitions from the snapshot endpoint', function (): void {
    [$draftMatch] = task18SnapshotFixture(CompetitionMatchStatus::Draft);
    [$hiddenCompetitionMatch] = task18SnapshotFixture(CompetitionMatchStatus::Live, CompetitionStatus::Draft);

    $this->getJson(route('public.matches.live', ['match' => $draftMatch->getKey()]))->assertNotFound();
    $this->getJson(route('public.matches.live', ['match' => $hiddenCompetitionMatch->getKey()]))->assertNotFound();
});

it('renders the live score and event timeline on the server and polls only the match detail', function (): void {
    [$match, $home, , $roster] = task18SnapshotFixture(CompetitionMatchStatus::Live);
    task18Event($match, $home, $roster, 'goal', 21, null, null);

    $this->get(route('public.matches.show', ['match' => $match->getKey()]))
        ->assertOk()
        ->assertSee('Skor sementara')
        ->assertSee('aria-live="polite"', false)
        ->assertSee('Home Player')
        ->assertSee('matchLiveSnapshot', false)
        ->assertSee('data-live-url="' . route('public.matches.live', ['match' => $match->getKey()]) . '"', false);

    $this->get(route('public.matches.index'))->assertOk()->assertDontSee('/live');
});

it('denies the internal monitor to LTS users without matches.view', function (): void {
    [$match] = task18SnapshotFixture(CompetitionMatchStatus::Live);
    $unauthorized = LtsUser::factory()->create();

    $this->actingAs($unauthorized, 'lts');
    Filament::setCurrentPanel(Filament::getPanel('lts'));
    $this->get('/lts/matches?tampilan=kartu')->assertForbidden();
});

it('allows matches.view users to read the monitor without mutation controls', function (): void {
    [$match] = task18SnapshotFixture(CompetitionMatchStatus::Live);
    $permission = LtsPermission::factory()->create(['key' => 'matches.view']);
    $role = LtsRole::factory()->create();
    $role->permissions()->attach($permission);
    $viewer = LtsUser::factory()->create();
    $viewer->roles()->attach($role);
    expect($viewer->fresh()->hasPermission('matches.view'))->toBeTrue();

    $this->actingAs($viewer, 'lts');
    Filament::setCurrentPanel(Filament::getPanel('lts'));
    $this->get('/lts/matches?tampilan=kartu')
        ->assertOk()
        ->assertSee('Match Monitor')
        ->assertSee('Skor sementara')
        ->assertSee($match->category->competition->name)
        ->assertDontSee('Tambah Gol')
        ->assertDontSee('Akhiri pertandingan');

    $this->get('/platform/match-monitor')->assertNotFound();
    $this->get('/app/match-monitor')->assertNotFound();
});

/** @return array{CompetitionMatch, CompetitionEntry, CompetitionEntry, CompetitionRoster, CompetitionRoster} */
function task18SnapshotFixture(
    CompetitionMatchStatus $status,
    CompetitionStatus $competitionStatus = CompetitionStatus::Active,
): array {
    $competition = Competition::factory()->create();
    DB::table('competitions')->where('id', $competition->getKey())->update(['status' => $competitionStatus->value]);
    $category = CompetitionCategory::factory()->for($competition)->create();
    $home = CompetitionEntry::factory()->for($category, 'category')->create(['display_name' => 'Home United']);
    $away = CompetitionEntry::factory()->for($category, 'category')->create(['display_name' => 'Away City']);
    DB::table('competition_entries')->whereIn('id', [$home->getKey(), $away->getKey()])->update(['status' => 'approved']);
    $match = CompetitionMatch::factory()->forCategory($category)->withDirectEntries($home, $away)->create();
    DB::table('matches')->where('id', $match->getKey())->update([
        'status' => $status->value,
        'kickoff_at' => now()->addHour(),
    ]);
    $homePlayer = Student::factory()->create(['tenant_id' => $home->tenant_id, 'name' => 'Home Player']);
    $awayPlayer = Student::factory()->create(['tenant_id' => $away->tenant_id, 'name' => 'Away Player']);
    $homeRoster = CompetitionRoster::factory()->create(['competition_entry_id' => $home->getKey(), 'student_id' => $homePlayer->getKey()]);
    $awayRoster = CompetitionRoster::factory()->create(['competition_entry_id' => $away->getKey(), 'student_id' => $awayPlayer->getKey()]);

    return [$match->refresh(), $home->refresh(), $away->refresh(), $homeRoster, $awayRoster];
}

function task18Event(
    CompetitionMatch $match,
    CompetitionEntry $team,
    CompetitionRoster $actor,
    string $type,
    int $minute,
    ?int $stoppage,
    ?string $notes,
): void {
    DB::table('match_events')->insert([
        'id' => (string) Str::uuid(),
        'competition_match_id' => $match->getKey(),
        'competition_entry_id' => $team->getKey(),
        'type' => $type,
        'primary_competition_roster_id' => $actor->getKey(),
        'secondary_competition_roster_id' => null,
        'minute' => $minute,
        'stoppage_minute' => $stoppage,
        'sequence_number' => ((int) $match->events()->max('sequence_number')) + 1,
        'notes' => $notes,
        'created_by_lts_user_id' => null,
        'created_at' => now(),
        'updated_at' => now(),
    ]);
}
