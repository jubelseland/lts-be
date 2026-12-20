<?php

use App\Enums\CompetitionBracketStatus;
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
use App\Models\CompetitionPlayerStatistic;
use App\Models\CompetitionRoster;
use App\Models\CompetitionTemplate;
use App\Models\LtsUser;
use App\Models\MatchEvent;
use App\Models\Notification;
use App\Models\Tenant;
use App\Services\CompetitionBracketService;
use App\Services\CompetitionEntryLifecycleService;
use App\Services\CompetitionLifecycleService;
use App\Services\CompetitionMatchService;
use App\Services\MatchEventService;
use App\Services\MatchLineupService;
use App\Services\MatchResultService;
use App\Services\TenantCompetitionRegistrationService;
use Illuminate\Validation\ValidationException;

beforeEach(fn () => restoreActiveEntryUniqueIndex());

/** @return array{Competition, CompetitionCategory} */
function e2eKnockoutCompetition(int $teamLimit = 4): array
{
    $competition = Competition::factory()->create(['type' => CompetitionType::Tournament, 'status' => CompetitionStatus::Draft]);
    $category = CompetitionCategory::factory()->for($competition)->create([
        'competition_age_group_id' => CompetitionAgeGroup::query()->firstOrCreate(['age' => 12], ['name' => 'U12', 'is_active' => true])->getKey(),
        'competition_template_id' => CompetitionTemplate::factory()->create(['format' => CompetitionTemplateFormat::SingleMatch, 'is_active' => true])->getKey(),
        'team_limit' => $teamLimit,
        'has_third_place_match' => true,
        'registration_fee' => null,
    ]);

    return [$competition->refresh(), $category->refresh()];
}

function e2eTieMatch(CompetitionBracketTie $tie): CompetitionMatch
{
    return $tie->refresh()->matches()->firstOrFail();
}

test('a four team knockout cup runs from registration to a crowned champion', function (): void {
    $operator = e2eOperator();
    [$competition, $category] = e2eKnockoutCompetition();
    $lifecycle = app(CompetitionLifecycleService::class);
    $entries = app(CompetitionEntryLifecycleService::class);

    // 1. Pendaftaran dibuka dan empat SSB mendaftar sendiri lewat layanan pendaftaran tenant.
    $competition = $lifecycle->transition($competition, CompetitionStatus::Registration);
    $registered = [];
    foreach (['Garuda', 'Elang', 'Rajawali', 'Kasuari'] as $name) {
        [$tenant, $team] = e2eSsbWithTeam($name, 12);
        $entry = app(TenantCompetitionRegistrationService::class)->register($tenant, [
            'competition_id' => $competition->getKey(),
            'competition_category_id' => $category->getKey(),
            'tournament_team_id' => $team->getKey(),
        ]);
        expect($entry->status)->toBe(CompetitionEntryStatus::Submitted)
            ->and($entry->rosters()->count())->toBe(3);
        $registered[$name] = $entry;
    }

    // 2. Kompetisi belum bisa dimulai sebelum pendaftaran ditinjau.
    expect(fn () => $lifecycle->transition($competition->refresh(), CompetitionStatus::Active))
        ->toThrow(ValidationException::class, 'menunggu peninjauan');

    // 3. LTS meninjau dan menyetujui; roster ikut terverifikasi.
    foreach ($registered as $entry) {
        $entries->startReview($entry);
        $entries->approve($entry->refresh(), $operator);
    }
    foreach ($registered as $entry) {
        expect($entry->refresh()->status)->toBe(CompetitionEntryStatus::Approved)
            ->and(CompetitionRoster::query()->where('competition_entry_id', $entry->getKey())->verified()->count())->toBe(3);
    }

    // 4. Bagan dibuat, dikunci, lalu kompetisi dimulai; pendaftaran baru ditutup.
    $brackets = app(CompetitionBracketService::class);
    expect(fn () => $lifecycle->transition($competition->refresh(), CompetitionStatus::Active))
        ->toThrow(ValidationException::class, 'Kunci bagan');
    $bracket = $brackets->generate($category->refresh(), $operator);
    $brackets->lock($bracket, $operator);
    $competition = $lifecycle->transition($competition->refresh(), CompetitionStatus::Active);
    expect($competition->status)->toBe(CompetitionStatus::Active)
        ->and($bracket->refresh()->status)->toBe(CompetitionBracketStatus::Locked);

    $semiOne = CompetitionBracketTie::query()->where('competition_bracket_id', $bracket->getKey())
        ->whereHas('round', fn ($query) => $query->where('sort_order', 1))->where('tie_number', 1)->firstOrFail();
    $semiTwo = CompetitionBracketTie::query()->where('competition_bracket_id', $bracket->getKey())
        ->whereHas('round', fn ($query) => $query->where('sort_order', 1))->where('tie_number', 2)->firstOrFail();

    // 5. Semifinal 1: tuan rumah menang 2-0, lengkap dengan kartu kuning dan merah lawan.
    $m1 = e2eTieMatch($semiOne);
    [$h1, $h2] = e2eRosterIds($m1->homeEntry);
    [$a1, $a2] = e2eRosterIds($m1->awayEntry);
    $m1 = e2ePlayMatch($m1, $operator, [
        e2eEvent('goal', $m1->homeEntry, $h1, 10),
        e2eEvent('yellow_card', $m1->awayEntry, $a1, 30),
        e2eEvent('goal', $m1->homeEntry, $h2, 55),
        e2eEvent('red_card', $m1->awayEntry, $a2, 70),
    ], ['home_score' => 2, 'away_score' => 0]);

    $semiOne->refresh();
    expect($m1->status)->toBe(CompetitionMatchStatus::Completed)
        ->and($semiOne->winner_entry_id)->toBe($m1->home_entry_id);

    // 6. Final dan perebutan juara 3 belum terisi penuh sebelum semifinal 2 selesai.
    $finalTie = CompetitionBracketTie::query()->where('competition_bracket_id', $bracket->getKey())
        ->whereHas('round', fn ($query) => $query->where('kind', CompetitionRoundKind::Knockout->value)->where('sort_order', 2))->firstOrFail();
    $thirdTie = CompetitionBracketTie::query()->where('competition_bracket_id', $bracket->getKey())
        ->whereHas('round', fn ($query) => $query->where('kind', CompetitionRoundKind::Placement->value))->firstOrFail();
    expect($finalTie->refresh()->away_entry_id)->toBeNull()
        ->and($finalTie->matches()->count())->toBe(0)
        ->and($category->refresh()->finished_at)->toBeNull();

    // 7. Semifinal 2: imbang 1-1 lalu adu penalti 4-3 untuk tuan rumah.
    $m2 = e2eTieMatch($semiTwo);
    [$h1, $h2] = e2eRosterIds($m2->homeEntry);
    [$a1, $a2] = e2eRosterIds($m2->awayEntry);
    $m2 = e2ePlayMatch($m2, $operator, [
        e2eEvent('goal', $m2->homeEntry, $h1, 20),
        e2eEvent('goal', $m2->awayEntry, $a1, 80),
    ], [
        'home_score' => 1, 'away_score' => 1,
        'decision_method' => 'penalties', 'penalties_played' => true,
        'home_penalty_score' => 4, 'away_penalty_score' => 3,
    ]);
    expect($semiTwo->refresh()->winner_entry_id)->toBe($m2->home_entry_id);

    // 8. Final terisi dua pemenang semifinal; perebutan juara 3 terisi dua yang kalah.
    $finalTie->refresh();
    $thirdTie->refresh();
    expect($finalTie->home_entry_id)->toBe($semiOne->winner_entry_id)
        ->and($finalTie->away_entry_id)->toBe($semiTwo->winner_entry_id)
        ->and($thirdTie->home_entry_id)->not->toBeNull()
        ->and($thirdTie->away_entry_id)->not->toBeNull()
        ->and([$thirdTie->home_entry_id, $thirdTie->away_entry_id])->not->toContain($semiOne->winner_entry_id, $semiTwo->winner_entry_id)
        ->and($finalTie->matches()->count())->toBe(1)
        ->and($thirdTie->matches()->count())->toBe(1);

    // 9. Juara 3 dimainkan lebih dulu, termasuk gol bunuh diri; kompetisi belum boleh selesai.
    $mThird = e2eTieMatch($thirdTie);
    [$ah1] = e2eRosterIds($mThird->awayEntry);
    $mThird = e2ePlayMatch($mThird, $operator, [
        e2eEvent('own_goal', $mThird->homeEntry, $ah1, 33),
    ], ['home_score' => 1, 'away_score' => 0]);
    expect(fn () => $lifecycle->transition($competition->refresh(), CompetitionStatus::Completed))
        ->toThrow(ValidationException::class);
    expect($category->refresh()->finished_at)->toBeNull();

    // 10. Final dimenangkan tim tamu 2-1.
    $mFinal = e2eTieMatch($finalTie);
    [$fh1] = e2eRosterIds($mFinal->homeEntry);
    [$fa1, $fa2] = e2eRosterIds($mFinal->awayEntry);
    $mFinal = e2ePlayMatch($mFinal, $operator, [
        e2eEvent('goal', $mFinal->homeEntry, $fh1, 15),
        e2eEvent('goal', $mFinal->awayEntry, $fa1, 50),
        e2eEvent('goal', $mFinal->awayEntry, $fa2, 88),
    ], ['home_score' => 1, 'away_score' => 2]);

    // 11. Podium terisi otomatis dan kategori tercatat selesai.
    $category->refresh();
    $champion = $mFinal->awayEntry;
    $runnerUp = $mFinal->homeEntry;
    $thirdPlace = $mThird->homeEntry;
    expect($category->champion_entry_id)->toBe($champion->getKey())
        ->and($category->runner_up_entry_id)->toBe($runnerUp->getKey())
        ->and($category->third_place_entry_id)->toBe($thirdPlace->getKey())
        ->and($category->finished_at)->not->toBeNull();

    // 12. Statistik pemain mengikuti kronologi pertandingan.
    $stat = fn (string $rosterId): ?CompetitionPlayerStatistic => CompetitionPlayerStatistic::query()
        ->where('competition_category_id', $category->getKey())->where('competition_roster_id', $rosterId)->first();
    foreach ([$fa1, $fa2, $fh1] as $rosterId) {
        expect($stat($rosterId)->goals)->toBe(
            MatchEvent::query()->where('primary_competition_roster_id', $rosterId)->where('type', 'goal')->count(),
        );
    }
    expect(CompetitionPlayerStatistic::query()->where('competition_category_id', $category->getKey())->sum('goals'))->toBe(7)
        ->and(CompetitionPlayerStatistic::query()->where('competition_category_id', $category->getKey())->sum('yellow_cards'))->toBe(1)
        ->and(CompetitionPlayerStatistic::query()->where('competition_category_id', $category->getKey())->sum('straight_red_cards'))->toBe(1)
        ->and(CompetitionPlayerStatistic::query()->where('competition_category_id', $category->getKey())->sum('own_goals'))->toBe(1);

    // 13. Kompetisi diselesaikan dan halaman publik menampilkan juara.
    $competition = $lifecycle->transition($competition->refresh(), CompetitionStatus::Completed);
    expect($competition->status)->toBe(CompetitionStatus::Completed)
        ->and(CompetitionMatch::query()->where('competition_category_id', $category->getKey())->where('status', CompetitionMatchStatus::Completed->value)->count())->toBe(4);

    $this->get(route('public.competitions.show', ['competition' => $competition->slug, 'category' => $category->slug]))
        ->assertOk()
        ->assertSee($champion->display_name)
        ->assertSee('Kejuaraan selesai');
    $this->get(route('public.competitions.bracket', ['competition' => $competition->slug, 'category' => $category->slug]))
        ->assertOk()
        ->assertSee($champion->display_name);

    // 14. Admin setiap SSB menerima pemberitahuan persetujuan, jadwal, dan hasil resmi pertandingannya.
    foreach ($registered as $entry) {
        $types = Notification::query()->where('tenant_id', $entry->tenant_id)->pluck('type');
        $playedMatches = CompetitionMatch::query()
            ->where(fn ($query) => $query->where('home_entry_id', $entry->getKey())->orWhere('away_entry_id', $entry->getKey()))
            ->count();

        expect($types->filter(fn (string $type): bool => $type === 'competition_match_scheduled'))->toHaveCount($playedMatches)
            ->and($types->filter(fn (string $type): bool => $type === 'competition_match_completed'))->toHaveCount($playedMatches);
    }
});

/**
 * Pendaftaran, persetujuan, bagan terkunci, dan kompetisi berjalan untuk empat SSB.
 *
 * @return array{Competition, CompetitionCategory, CompetitionBracket, LtsUser, array<string, CompetitionEntry>}
 */
function e2eStartedCup(): array
{
    $operator = e2eOperator();
    [$competition, $category] = e2eKnockoutCompetition();
    $lifecycle = app(CompetitionLifecycleService::class);
    $lifecycle->transition($competition, CompetitionStatus::Registration);

    $registered = [];
    foreach (['Garuda', 'Elang', 'Rajawali', 'Kasuari'] as $name) {
        [$tenant, $team] = e2eSsbWithTeam($name, 12);
        $entry = app(TenantCompetitionRegistrationService::class)->register($tenant, [
            'competition_id' => $competition->getKey(),
            'competition_category_id' => $category->getKey(),
            'tournament_team_id' => $team->getKey(),
        ]);
        app(CompetitionEntryLifecycleService::class)->startReview($entry);
        $registered[$name] = app(CompetitionEntryLifecycleService::class)->approve($entry->refresh(), $operator);
    }

    $brackets = app(CompetitionBracketService::class);
    $bracket = $brackets->generate($category->refresh(), $operator);
    $brackets->lock($bracket, $operator);
    $competition = $lifecycle->transition($competition->refresh(), CompetitionStatus::Active);

    return [$competition, $category->refresh(), $bracket->refresh(), $operator, $registered];
}

function e2eRoundTie(CompetitionBracket $bracket, CompetitionRoundKind $kind, int $sortOrder, int $tieNumber = 1): CompetitionBracketTie
{
    return CompetitionBracketTie::query()->where('competition_bracket_id', $bracket->getKey())
        ->where('tie_number', $tieNumber)
        ->whereHas('round', fn ($query) => $query->where('kind', $kind->value)->where('sort_order', $sortOrder))
        ->firstOrFail();
}

/** Memainkan semifinal 1 dan 2 dengan tuan rumah menang 1-0, lalu mengembalikan kedua pertandingannya. */
function e2ePlayBothSemifinals(CompetitionBracket $bracket, LtsUser $operator): void
{
    foreach ([1, 2] as $tieNumber) {
        $match = e2eTieMatch(e2eRoundTie($bracket, CompetitionRoundKind::Knockout, 1, $tieNumber));
        [$home] = e2eRosterIds($match->homeEntry);
        e2ePlayMatch($match, $operator, [e2eEvent('goal', $match->homeEntry, $home, 10)], ['home_score' => 1, 'away_score' => 0]);
    }
}

test('a knockout match cannot end level without a penalty shootout', function (): void {
    [, , $bracket, $operator] = e2eStartedCup();
    $match = e2eTieMatch(e2eRoundTie($bracket, CompetitionRoundKind::Knockout, 1));

    expect(fn () => e2ePlayMatch($match, $operator, [], ['home_score' => 1, 'away_score' => 1, 'discrepancy_reason' => 'Tanpa event.']))
        ->toThrow(ValidationException::class, 'memerlukan skor adu penalti');

    $tie = e2eRoundTie($bracket, CompetitionRoundKind::Knockout, 1);
    expect($tie->refresh()->winner_entry_id)->toBeNull()
        ->and($match->refresh()->status)->not->toBe(CompetitionMatchStatus::Completed);
});

test('an official score that differs from the recorded events must be explained', function (): void {
    [, , $bracket, $operator] = e2eStartedCup();
    $match = e2eTieMatch(e2eRoundTie($bracket, CompetitionRoundKind::Knockout, 1));
    [$home] = e2eRosterIds($match->homeEntry);

    expect(fn () => e2ePlayMatch($match, $operator, [e2eEvent('goal', $match->homeEntry, $home, 10)], ['home_score' => 2, 'away_score' => 0]))
        ->toThrow(ValidationException::class, 'Jelaskan perbedaan');

    $match->refresh();
    expect($match->status)->toBe(CompetitionMatchStatus::AwaitingResult);

    $results = app(MatchResultService::class);
    $draft = $results->saveDraft($match, ['home_score' => 2, 'away_score' => 0, 'decision_method' => 'regular_time', 'discrepancy_reason' => 'Satu gol belum sempat dicatat.'], $operator);
    $results->confirm($draft, $operator);

    expect($match->refresh()->status)->toBe(CompetitionMatchStatus::Completed);
});

test('match events can only be recorded while the match is live', function (): void {
    [, , $bracket, $operator] = e2eStartedCup();
    $match = e2eTieMatch(e2eRoundTie($bracket, CompetitionRoundKind::Knockout, 1));
    [$home] = e2eRosterIds($match->homeEntry);
    $event = e2eEvent('goal', $match->homeEntry, $home, 5);
    $matches = app(CompetitionMatchService::class);

    expect(fn () => app(MatchEventService::class)->create($match, $event, $operator))
        ->toThrow(ValidationException::class, 'saat pertandingan berlangsung');

    $match = $matches->schedule($match, now()->addHour(), null, null, $operator);
    expect(fn () => app(MatchEventService::class)->create($match, $event, $operator))
        ->toThrow(ValidationException::class, 'saat pertandingan berlangsung');

    app(MatchLineupService::class)->autoFill($match, $operator, 2);
    $match = $matches->start($match, $operator);
    app(MatchEventService::class)->create($match, $event, $operator);
    $match = $matches->end($match, $operator);

    expect(fn () => app(MatchEventService::class)->create($match, e2eEvent('goal', $match->homeEntry, $home, 6), $operator))
        ->toThrow(ValidationException::class, 'saat pertandingan berlangsung')
        ->and($match->events()->count())->toBe(1);
});

test('registration is refused once the competition is running', function (): void {
    [$competition, $category] = e2eStartedCup();
    [$tenant, $team] = e2eSsbWithTeam('Terlambat', 12);

    expect(fn () => app(TenantCompetitionRegistrationService::class)->register($tenant, [
        'competition_id' => $competition->getKey(),
        'competition_category_id' => $category->getKey(),
        'tournament_team_id' => $team->getKey(),
    ]))->toThrow(ValidationException::class, 'belum membuka pendaftaran');

    expect(CompetitionEntry::query()->where('tenant_id', $tenant->getKey())->exists())->toBeFalse();
});

test('registration closes once the bracket exists even while registration is still open', function (): void {
    $operator = e2eOperator();
    [$competition, $category] = e2eKnockoutCompetition();
    app(CompetitionLifecycleService::class)->transition($competition, CompetitionStatus::Registration);
    $registrations = app(TenantCompetitionRegistrationService::class);

    foreach (['Garuda', 'Elang'] as $name) {
        [$tenant, $team] = e2eSsbWithTeam($name, 12);
        $entry = $registrations->register($tenant, [
            'competition_id' => $competition->getKey(),
            'competition_category_id' => $category->getKey(),
            'tournament_team_id' => $team->getKey(),
        ]);
        app(CompetitionEntryLifecycleService::class)->startReview($entry);
        app(CompetitionEntryLifecycleService::class)->approve($entry->refresh(), $operator);
    }
    app(CompetitionBracketService::class)->generate($category->refresh(), $operator);
    [$lateTenant, $lateTeam] = e2eSsbWithTeam('Terlambat', 12);

    expect(fn () => $registrations->register($lateTenant, [
        'competition_id' => $competition->getKey(),
        'competition_category_id' => $category->getKey(),
        'tournament_team_id' => $lateTeam->getKey(),
    ]))->toThrow(ValidationException::class, 'bagan kompetisi sudah dibuat');
});

test('a wrong semifinal result can be corrected before the next round starts and the bracket follows', function (): void {
    [, $category, $bracket, $operator] = e2eStartedCup();
    $semi = e2eRoundTie($bracket, CompetitionRoundKind::Knockout, 1);
    $match = e2eTieMatch($semi);
    [$home] = e2eRosterIds($match->homeEntry);
    $match = e2ePlayMatch($match, $operator, [e2eEvent('goal', $match->homeEntry, $home, 10)], ['home_score' => 1, 'away_score' => 0]);
    $originalWinner = $semi->refresh()->winner_entry_id;
    $final = e2eRoundTie($bracket, CompetitionRoundKind::Knockout, 2);

    expect($originalWinner)->toBe($match->home_entry_id)
        ->and($final->refresh()->home_entry_id)->toBe($originalWinner);

    $results = app(MatchResultService::class);
    $results->reopen($match->result, 'Gol dibatalkan wasit.', $operator);

    expect($semi->refresh()->winner_entry_id)->toBeNull()
        ->and($final->refresh()->home_entry_id)->toBeNull()
        ->and($match->refresh()->status)->toBe(CompetitionMatchStatus::AwaitingResult);

    $draft = $results->saveDraft($match, ['home_score' => 0, 'away_score' => 1, 'decision_method' => 'regular_time', 'discrepancy_reason' => 'Gol tuan rumah dianulir.'], $operator);
    $results->confirm($draft, $operator);

    expect($semi->refresh()->winner_entry_id)->toBe($match->away_entry_id)
        ->and($final->refresh()->home_entry_id)->toBe($match->away_entry_id)
        ->and($category->refresh()->finished_at)->toBeNull();
});

test('a semifinal result cannot be reopened after the final has been played', function (): void {
    [, , $bracket, $operator] = e2eStartedCup();
    e2ePlayBothSemifinals($bracket, $operator);
    $final = e2eRoundTie($bracket, CompetitionRoundKind::Knockout, 2);
    $finalMatch = e2eTieMatch($final);
    [$home] = e2eRosterIds($finalMatch->homeEntry);
    e2ePlayMatch($finalMatch, $operator, [e2eEvent('goal', $finalMatch->homeEntry, $home, 12)], ['home_score' => 1, 'away_score' => 0]);

    $semiMatch = e2eTieMatch(e2eRoundTie($bracket, CompetitionRoundKind::Knockout, 1));

    expect(fn () => app(MatchResultService::class)->reopen($semiMatch->result, 'Salah input.', $operator))
        ->toThrow(ValidationException::class, 'babak berikutnya sudah dimulai');
    expect($semiMatch->refresh()->status)->toBe(CompetitionMatchStatus::Completed);
});

test('reopening the final withdraws the champion and the finished mark of the category', function (): void {
    [$competition, $category, $bracket, $operator] = e2eStartedCup();
    e2ePlayBothSemifinals($bracket, $operator);
    $thirdMatch = e2eTieMatch(e2eRoundTie($bracket, CompetitionRoundKind::Placement, 3));
    [$thirdHome] = e2eRosterIds($thirdMatch->homeEntry);
    e2ePlayMatch($thirdMatch, $operator, [e2eEvent('goal', $thirdMatch->homeEntry, $thirdHome, 9)], ['home_score' => 1, 'away_score' => 0]);
    $finalMatch = e2eTieMatch(e2eRoundTie($bracket, CompetitionRoundKind::Knockout, 2));
    [$home] = e2eRosterIds($finalMatch->homeEntry);
    $finalMatch = e2ePlayMatch($finalMatch, $operator, [e2eEvent('goal', $finalMatch->homeEntry, $home, 12)], ['home_score' => 1, 'away_score' => 0]);

    expect($category->refresh()->champion_entry_id)->toBe($finalMatch->home_entry_id)
        ->and($category->finished_at)->not->toBeNull();

    app(MatchResultService::class)->reopen($finalMatch->result, 'Hasil final perlu dikoreksi.', $operator);

    $category->refresh();
    expect($category->champion_entry_id)->toBeNull()
        ->and($category->runner_up_entry_id)->toBeNull()
        ->and($category->finished_at)->toBeNull()
        ->and(fn () => app(CompetitionLifecycleService::class)->transition($competition->refresh(), CompetitionStatus::Completed))
        ->toThrow(ValidationException::class, 'tanpa hasil resmi terkonfirmasi');
});
