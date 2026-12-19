<?php

use App\Enums\CompetitionBracketStatus;
use App\Enums\CompetitionCategoryFormat;
use App\Enums\CompetitionRoundKind;
use App\Enums\CompetitionStatus;
use App\Models\CompetitionBracket;
use App\Models\CompetitionBracketTie;
use App\Models\CompetitionMatch;
use App\Models\CompetitionPlayerStatistic;
use App\Models\CompetitionRound;
use App\Models\MatchEvent;
use App\Models\Notification;
use App\Services\CompetitionBracketService;
use App\Services\CompetitionCategoryFinishService;
use App\Services\CompetitionLifecycleService;
use App\Services\CompetitionMatchService;
use App\Services\CompetitionPhaseService;
use App\Services\CompetitionStandingOverrideService;
use App\Services\MatchResultService;
use Illuminate\Validation\ValidationException;

beforeEach(fn () => restoreActiveEntryUniqueIndex());

test('a league plus playoff runs from registration through the table and the playoff to a crowned champion', function (): void {
    $strength = ['Garuda', 'Elang', 'Rajawali', 'Kasuari', 'Merpati'];
    [$competition, $category, $operator, $entries] = e2eLeague($strength, qualifiers: 4);
    $phase = app(CompetitionPhaseService::class);
    $finish = app(CompetitionCategoryFinishService::class);

    // 1. Format dikenali sebagai Liga lalu playoff dan jadwal liga dibuat: 5 tim, 10 pertandingan.
    expect($category->format())->toBe(CompetitionCategoryFormat::LeaguePlayoff)
        ->and(e2eLeagueMatches($category))->toHaveCount(10);

    // 2. Juara tidak bisa ditetapkan dari klasemen, dan fase liga belum bisa ditutup.
    expect($finish->leagueFinishBlocker($category))->toContain('playoff')
        ->and($phase->closeBlocker($category))->toBe('Masih ada 10 pertandingan yang belum punya hasil resmi.');

    // 3. Musim liga dimainkan; klasemen sesuai kekuatan tim.
    e2eFinishLeaguePhase($category, $operator, $strength);
    $standings = e2eStandingsByTeam($category);
    foreach ($strength as $index => $team) {
        expect($standings[$team]->rank)->toBe($index + 1)
            ->and($standings[$team]->played)->toBe(4)
            ->and($standings[$team]->points)->toBe(12 - (3 * $index))
            ->and($standings[$team]->is_tied)->toBeFalse();
    }

    // 4. Empat tim teratas lolos; peringkat 5 tersingkir; tidak ada yang langsung ke final.
    $qualifiers = $phase->qualifiers($category->refresh());
    expect($qualifiers->map(fn (array $qualifier): string => e2eShortName($qualifier['entry']))->all())->toBe(['Garuda', 'Elang', 'Rajawali', 'Kasuari'])
        ->and($qualifiers->contains(fn (array $qualifier): bool => $qualifier['advances_directly']))->toBeFalse()
        ->and($phase->closeBlocker($category))->toBeNull();

    // 5. Kompetisi belum bisa diselesaikan sebelum playoff dimainkan.
    $lifecycle = app(CompetitionLifecycleService::class);
    $bracket = $phase->closePhase($category, $operator);
    $category->refresh();
    expect($category->isFirstPhaseClosed())->toBeTrue()
        ->and($bracket->status)->toBe(CompetitionBracketStatus::Generated)
        ->and($category->finished_at)->toBeNull()
        ->and(fn () => $lifecycle->transition($competition->refresh(), CompetitionStatus::Completed))->toThrow(ValidationException::class);

    // 6. Bagan playoff: peringkat 1 melawan 4, peringkat 2 melawan 3; peringkat 5 tidak ikut.
    $semiOne = e2ePlayoffTie($category, CompetitionRoundKind::Knockout, 1, 1);
    $semiTwo = e2ePlayoffTie($category, CompetitionRoundKind::Knockout, 1, 2);
    $final = e2ePlayoffTie($category, CompetitionRoundKind::Knockout, 2);
    $third = e2ePlayoffTie($category, CompetitionRoundKind::Placement, 3);
    expect(e2eTieTeams($semiOne))->toBe(['Garuda', 'Kasuari'])
        ->and(e2eTieTeams($semiTwo))->toBe(['Elang', 'Rajawali'])
        ->and(CompetitionBracketTie::query()->where('competition_bracket_id', $bracket->getKey())->where(fn ($query) => $query->where('home_entry_id', $entries['Merpati']->getKey())->orWhere('away_entry_id', $entries['Merpati']->getKey()))->exists())->toBeFalse();

    // 7. Playoff baru bisa dijadwalkan setelah bagan dikunci.
    $semiOneMatch = e2eTieOnlyMatch($semiOne);
    expect(fn () => app(CompetitionMatchService::class)->schedule($semiOneMatch, now()->addHour(), null, null, $operator))
        ->toThrow(ValidationException::class, 'Kunci susunan bagan');
    app(CompetitionBracketService::class)->lock($bracket, $operator);

    // 8. Hasil liga tidak bisa dikoreksi selama fase liga tertutup.
    $leagueMatch = e2eLeagueMatches($category)->first();
    expect(fn () => app(MatchResultService::class)->reopen($leagueMatch->result, 'Salah input.', $operator))
        ->toThrow(ValidationException::class, 'Fase liga sudah ditutup');

    // 9. Semifinal 1: Garuda menang 2-0 atas Kasuari.
    e2ePlayLeagueMatch($semiOneMatch, $operator, ['Garuda' => 2, 'Kasuari' => 0]);
    expect($semiOne->refresh()->winner_entry_id)->toBe($entries['Garuda']->getKey());

    // 10. Semifinal 2: Elang melawan Rajawali seri 1-1; Rajawali menang adu penalti.
    $semiTwoMatch = e2eTieOnlyMatch($semiTwo);
    $homeIsRajawali = e2eShortName($semiTwoMatch->homeEntry) === 'Rajawali';
    [$homeRoster] = e2eRosterIds($semiTwoMatch->homeEntry);
    [$awayRoster] = e2eRosterIds($semiTwoMatch->awayEntry);
    e2ePlayMatch($semiTwoMatch, $operator, [
        e2eEvent('goal', $semiTwoMatch->homeEntry, $homeRoster, 20),
        e2eEvent('goal', $semiTwoMatch->awayEntry, $awayRoster, 70),
    ], [
        'home_score' => 1, 'away_score' => 1,
        'decision_method' => 'penalties', 'penalties_played' => true,
        'home_penalty_score' => $homeIsRajawali ? 4 : 3,
        'away_penalty_score' => $homeIsRajawali ? 3 : 4,
    ]);
    expect($semiTwo->refresh()->winner_entry_id)->toBe($entries['Rajawali']->getKey());

    // 11. Final berisi Garuda dan Rajawali; perebutan juara 3 berisi Kasuari dan Elang.
    expect(e2eTieTeams($final))->toBe(['Garuda', 'Rajawali'])
        ->and(e2eTieTeams($third))->toBe(['Elang', 'Kasuari']);

    // 12. Juara 3: Elang menang 2-1.
    e2ePlayLeagueMatch(e2eTieOnlyMatch($third), $operator, ['Elang' => 2, 'Kasuari' => 1]);
    expect($category->refresh()->finished_at)->toBeNull();

    // 13. Final: Rajawali, peringkat 3 klasemen, mengalahkan Garuda 1-0 dan menjadi juara.
    e2ePlayLeagueMatch(e2eTieOnlyMatch($final), $operator, ['Rajawali' => 1, 'Garuda' => 0]);
    $category->refresh();
    expect($category->champion_entry_id)->toBe($entries['Rajawali']->getKey())
        ->and($category->runner_up_entry_id)->toBe($entries['Garuda']->getKey())
        ->and($category->third_place_entry_id)->toBe($entries['Elang']->getKey())
        ->and($category->finished_at)->not->toBeNull();

    // 14. Klasemen liga tidak berubah oleh pertandingan playoff.
    $after = e2eStandingsByTeam($category);
    foreach ($strength as $index => $team) {
        expect($after[$team]->played)->toBe(4)
            ->and($after[$team]->rank)->toBe($index + 1);
    }

    // 15. Statistik pemain mencakup liga dan playoff: 12 gol liga + 8 gol playoff.
    $matchIds = CompetitionMatch::query()->where('competition_category_id', $category->getKey())->pluck('id');
    expect(MatchEvent::query()->whereIn('competition_match_id', $matchIds)->where('type', 'goal')->count())->toBe(20)
        ->and((int) CompetitionPlayerStatistic::query()->where('competition_category_id', $category->getKey())->sum('goals'))->toBe(20);

    // 16. Kompetisi selesai; halaman publik menampilkan klasemen, bagan, dan juara.
    $competition = $lifecycle->transition($competition->refresh(), CompetitionStatus::Completed);
    expect($competition->status)->toBe(CompetitionStatus::Completed);
    $parameters = ['competition' => $competition->slug, 'category' => $category->slug];
    $this->get(route('public.competitions.standings', $parameters))
        ->assertOk()
        ->assertSeeInOrder(['Garuda U12', 'Elang U12', 'Rajawali U12', 'Kasuari U12', 'Merpati U12']);
    $this->get(route('public.competitions.bracket', $parameters))
        ->assertOk()
        ->assertSee('Rajawali U12')
        ->assertSee('Perebutan Juara 3');
    $this->get(route('public.competitions.show', $parameters))
        ->assertOk()
        ->assertSee('Kejuaraan selesai')
        ->assertSee('Rajawali U12');

    // 17. Tiap SSB menerima pemberitahuan jadwal dan hasil untuk setiap pertandingannya, liga maupun playoff.
    foreach ($entries as $entry) {
        $matchCount = CompetitionMatch::query()
            ->where(fn ($query) => $query->where('home_entry_id', $entry->getKey())->orWhere('away_entry_id', $entry->getKey()))
            ->count();
        $types = Notification::query()->where('tenant_id', $entry->tenant_id)->pluck('type');

        expect($types->filter(fn (string $type): bool => $type === 'competition_match_scheduled'))->toHaveCount($matchCount)
            ->and($types->filter(fn (string $type): bool => $type === 'competition_match_completed'))->toHaveCount($matchCount);
    }
});

test('with three qualifiers the top team skips the first playoff round', function (): void {
    $strength = ['Garuda', 'Elang', 'Rajawali', 'Kasuari'];
    [, $category, $operator, $entries] = e2eLeague($strength, qualifiers: 3);
    $phase = app(CompetitionPhaseService::class);
    e2eFinishLeaguePhase($category, $operator, $strength);

    $qualifiers = $phase->qualifiers($category->refresh());
    expect($qualifiers->pluck('advances_directly')->all())->toBe([true, false, false]);

    $bracket = $phase->closePhase($category, $operator);
    $category->refresh();
    $final = e2ePlayoffTie($category, CompetitionRoundKind::Knockout, 2);
    $semi = e2ePlayoffTie($category, CompetitionRoundKind::Knockout, 1, 2);

    expect(e2eTieTeams($semi))->toBe(['Elang', 'Rajawali'])
        ->and($final->refresh()->home_entry_id)->toBe($entries['Garuda']->getKey())
        ->and($final->away_entry_id)->toBeNull()
        ->and(CompetitionRound::query()->where('competition_category_id', $category->getKey())->where('kind', CompetitionRoundKind::Placement->value)->exists())->toBeFalse();

    app(CompetitionBracketService::class)->lock($bracket, $operator);
    e2ePlayLeagueMatch(e2eTieOnlyMatch($semi), $operator, ['Elang' => 1, 'Rajawali' => 0]);
    expect(e2eTieTeams($final))->toBe(['Elang', 'Garuda']);

    e2ePlayLeagueMatch(e2eTieOnlyMatch($final), $operator, ['Elang' => 2, 'Garuda' => 1]);
    $category->refresh();

    expect($category->champion_entry_id)->toBe($entries['Elang']->getKey())
        ->and($category->runner_up_entry_id)->toBe($entries['Garuda']->getKey())
        ->and($category->third_place_entry_id)->toBeNull()
        ->and($category->finished_at)->not->toBeNull();
});

test('teams level across the qualification line must be ordered by hand before the league phase closes', function (): void {
    [, $category, $operator, $entries] = e2eLeague(['Garuda', 'Elang', 'Rajawali', 'Kasuari'], qualifiers: 3);
    foreach (e2eLeagueMatches($category) as $match) {
        e2ePlayMatch($match, $operator, [], ['home_score' => 0, 'away_score' => 0]);
    }
    $phase = app(CompetitionPhaseService::class);
    $standings = e2eStandingsByTeam($category);

    expect($phase->closeBlocker($category->refresh()))->toContain('garis lolos')
        ->and(fn () => $phase->closePhase($category, $operator))->toThrow(ValidationException::class, 'garis lolos');

    $order = [$entries['Elang']->getKey(), $entries['Rajawali']->getKey(), $entries['Garuda']->getKey(), $entries['Kasuari']->getKey()];
    app(CompetitionStandingOverrideService::class)->decide($standings['Garuda'], $order, $operator);
    $phase->closePhase($category->refresh(), $operator);

    $qualifiers = $phase->qualifiers($category->refresh());
    expect($qualifiers->map(fn (array $qualifier): string => e2eShortName($qualifier['entry']))->all())->toBe(['Elang', 'Rajawali', 'Garuda'])
        ->and(e2eTieTeams(e2ePlayoffTie($category, CompetitionRoundKind::Knockout, 1, 2)))->toBe(['Garuda', 'Rajawali']);
});

test('the league phase cannot close with fewer approved teams than qualifiers', function (): void {
    $strength = ['Garuda', 'Elang', 'Rajawali'];
    [, $category, $operator] = e2eLeague($strength, qualifiers: 4);
    e2eFinishLeaguePhase($category, $operator, $strength);
    $phase = app(CompetitionPhaseService::class);

    expect($phase->closeBlocker($category->refresh()))->toContain('kurang dari jumlah tim lolos')
        ->and(fn () => $phase->closePhase($category, $operator))->toThrow(ValidationException::class, 'kurang dari jumlah tim lolos');
    expect($category->refresh()->isFirstPhaseClosed())->toBeFalse()
        ->and(CompetitionBracket::query()->where('competition_category_id', $category->getKey())->exists())->toBeFalse();
});

test('reopening the league phase lets a result be corrected and the playoff follow the new table', function (): void {
    $strength = ['Garuda', 'Elang', 'Rajawali', 'Kasuari', 'Merpati'];
    [, $category, $operator, $entries] = e2eLeague($strength, qualifiers: 4);
    e2eFinishLeaguePhase($category, $operator, $strength);
    $phase = app(CompetitionPhaseService::class);

    $phase->closePhase($category, $operator);
    expect(e2eTieTeams(e2ePlayoffTie($category->refresh(), CompetitionRoundKind::Knockout, 1, 1)))->toBe(['Garuda', 'Kasuari']);

    $phase->reopenPhase($category, $operator);
    expect($category->refresh()->isFirstPhaseClosed())->toBeFalse()
        ->and(CompetitionBracket::query()->where('competition_category_id', $category->getKey())->exists())->toBeFalse()
        ->and(CompetitionRound::query()->where('competition_category_id', $category->getKey())->exists())->toBeFalse();

    $decider = e2eLeagueMatches($category)->first(fn (CompetitionMatch $match): bool => collect([e2eShortName($match->homeEntry), e2eShortName($match->awayEntry)])->sort()->values()->all() === ['Kasuari', 'Merpati']);
    $results = app(MatchResultService::class);
    $results->reopen($decider->result, 'Berita acara menyatakan Merpati menang.', $operator);
    $merpatiIsHome = e2eShortName($decider->homeEntry) === 'Merpati';
    $draft = $results->saveDraft($decider->refresh(), [
        'home_score' => $merpatiIsHome ? 1 : 0,
        'away_score' => $merpatiIsHome ? 0 : 1,
        'decision_method' => 'regular_time',
        'discrepancy_reason' => 'Koreksi berita acara.',
    ], $operator);
    $results->confirm($draft, $operator);

    $standings = e2eStandingsByTeam($category);
    expect($standings['Merpati']->rank)->toBe(4)
        ->and($standings['Kasuari']->rank)->toBe(5);

    $bracket = $phase->closePhase($category->refresh(), $operator);
    expect(e2eTieTeams(e2ePlayoffTie($category->refresh(), CompetitionRoundKind::Knockout, 1, 1)))->toBe(['Garuda', 'Merpati']);

    app(CompetitionBracketService::class)->lock($bracket, $operator);
    expect(fn () => $phase->reopenPhase($category, $operator))->toThrow(ValidationException::class, 'sudah dikunci');
});

test('neither the bracket nor the league phase can be reopened once a playoff match has been played', function (): void {
    $strength = ['Garuda', 'Elang', 'Rajawali', 'Kasuari'];
    [, $category, $operator] = e2eLeague($strength, qualifiers: 4);
    e2eFinishLeaguePhase($category, $operator, $strength);
    $phase = app(CompetitionPhaseService::class);
    $bracket = $phase->closePhase($category, $operator);
    $brackets = app(CompetitionBracketService::class);
    $brackets->lock($bracket, $operator);
    e2ePlayLeagueMatch(e2eTieOnlyMatch(e2ePlayoffTie($category->refresh(), CompetitionRoundKind::Knockout, 1, 1)), $operator, ['Garuda' => 1, 'Kasuari' => 0]);

    expect(fn () => $brackets->reopen($bracket->refresh(), $operator))
        ->toThrow(ValidationException::class, 'sebelum pertandingan dijadwalkan');
    expect(fn () => $phase->reopenPhase($category, $operator))
        ->toThrow(ValidationException::class, 'sudah dikunci');
    expect($category->refresh()->isFirstPhaseClosed())->toBeTrue()
        ->and($bracket->refresh()->status)->toBe(CompetitionBracketStatus::Locked);
});
