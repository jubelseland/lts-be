<?php

use App\Enums\CompetitionMatchStatus;
use App\Enums\CompetitionStatus;
use App\Enums\CompetitionTemplateFormat;
use App\Models\CompetitionMatch;
use App\Models\CompetitionPlayerStatistic;
use App\Models\CompetitionStanding;
use App\Models\LtsUser;
use App\Models\Notification;
use App\Services\CompetitionCategoryFinishService;
use App\Services\CompetitionLeagueScheduleService;
use App\Services\CompetitionLifecycleService;
use App\Services\CompetitionMatchService;
use App\Services\CompetitionStandingOverrideService;
use App\Services\MatchResultService;
use Illuminate\Validation\ValidationException;

beforeEach(fn () => restoreActiveEntryUniqueIndex());

/**
 * Hasil tetap tiap pasangan: Garuda juara, Elang kedua, Rajawali ketiga, Kasuari terakhir.
 *
 * @return array<string, array<string, int>>
 */
function e2eSeasonScores(): array
{
    return [
        'Elang-Garuda' => ['Garuda' => 2, 'Elang' => 0],
        'Garuda-Rajawali' => ['Garuda' => 1, 'Rajawali' => 0],
        'Garuda-Kasuari' => ['Garuda' => 3, 'Kasuari' => 1],
        'Elang-Rajawali' => ['Elang' => 2, 'Rajawali' => 1],
        'Elang-Kasuari' => ['Elang' => 1, 'Kasuari' => 1],
        'Kasuari-Rajawali' => ['Rajawali' => 2, 'Kasuari' => 0],
    ];
}

function e2ePlaySeasonMatch(CompetitionMatch $match, LtsUser $operator): CompetitionMatch
{
    $pair = collect([e2eShortName($match->homeEntry), e2eShortName($match->awayEntry)])->sort()->implode('-');

    return e2ePlayLeagueMatch($match, $operator, e2eSeasonScores()[$pair], str_contains($pair, 'Kasuari') && str_contains($pair, 'Garuda') ? ['Kasuari'] : []);
}

test('a four team league runs from registration to a crowned champion', function (): void {
    [$competition, $category, $operator, $entries] = e2eLeague();
    $finish = app(CompetitionCategoryFinishService::class);
    $matches = e2eLeagueMatches($category);

    // 1. Jadwal satu putaran: 6 pertandingan, 3 hari pertandingan, tiap tim sekali per hari.
    expect($matches)->toHaveCount(6)
        ->and($matches->pluck('matchday')->unique()->sort()->values()->all())->toBe([1, 2, 3]);
    foreach ($matches->groupBy('matchday') as $dayMatches) {
        expect($dayMatches->flatMap(fn (CompetitionMatch $match): array => [$match->home_entry_id, $match->away_entry_id])->unique())->toHaveCount(4);
    }
    expect($matches->every(fn (CompetitionMatch $match): bool => $match->status === CompetitionMatchStatus::Draft))->toBeTrue();

    // 2. Klasemen awal berisi semua tim dengan nilai nol; liga belum bisa ditutup.
    $standings = e2eStandingsByTeam($category);
    expect($standings)->toHaveCount(4)
        ->and(collect($standings)->every(fn (CompetitionStanding $row): bool => $row->played === 0 && $row->points === 0))->toBeTrue()
        ->and($finish->leagueFinishBlocker($category))->toBe('Masih ada 6 pertandingan yang belum punya hasil resmi.');

    // 3. Hari pertandingan pertama dimainkan; klasemen mengikuti tiap hasil.
    foreach ($matches->where('matchday', 1) as $match) {
        e2ePlaySeasonMatch($match, $operator);
    }
    $afterFirstDay = e2eStandingsByTeam($category);
    expect(collect($afterFirstDay)->every(fn (CompetitionStanding $row): bool => $row->played === 1 && in_array($row->points, [0, 1, 3], true)))->toBeTrue()
        ->and(collect($afterFirstDay)->sum('wins'))->toBe(collect($afterFirstDay)->sum('losses'));

    // 4. Sisa musim dimainkan.
    foreach ($matches->where('matchday', '>', 1) as $match) {
        e2ePlaySeasonMatch($match, $operator);
    }

    // 5. Klasemen akhir sesuai hasil: Garuda 9, Elang 4, Rajawali 3, Kasuari 1.
    $final = e2eStandingsByTeam($category);
    $expected = [
        'Garuda' => [1, 3, 3, 0, 0, 6, 1, 5, 9],
        'Elang' => [2, 3, 1, 1, 1, 3, 4, -1, 4],
        'Rajawali' => [3, 3, 1, 0, 2, 3, 3, 0, 3],
        'Kasuari' => [4, 3, 0, 1, 2, 2, 6, -4, 1],
    ];
    foreach ($expected as $team => [$rank, $played, $wins, $draws, $losses, $for, $against, $diff, $points]) {
        $row = $final[$team];
        expect([$row->rank, $row->played, $row->wins, $row->draws, $row->losses, $row->goals_for, $row->goals_against, $row->goal_difference, $row->points])
            ->toBe([$rank, $played, $wins, $draws, $losses, $for, $against, $diff, $points])
            ->and($row->is_tied)->toBeFalse();
    }

    // 6. Kompetisi belum bisa diselesaikan sebelum liga ditutup.
    expect($finish->leagueFinishBlocker($category->refresh()))->toBeNull()
        ->and(fn () => app(CompetitionLifecycleService::class)->transition($competition->refresh(), CompetitionStatus::Completed))
        ->toThrow(ValidationException::class, 'Tetapkan juara');

    // 7. Liga ditutup dan podium terisi dari klasemen.
    $closed = $finish->finishLeague($category, $operator);
    expect($closed->champion_entry_id)->toBe($entries['Garuda']->getKey())
        ->and($closed->runner_up_entry_id)->toBe($entries['Elang']->getKey())
        ->and($closed->third_place_entry_id)->toBe($entries['Rajawali']->getKey())
        ->and($closed->finished_at)->not->toBeNull();

    // 8. Statistik pemain: 14 gol, satu kuning dan satu merah dari pertandingan Garuda lawan Kasuari.
    $stats = CompetitionPlayerStatistic::query()->where('competition_category_id', $category->getKey());
    expect((clone $stats)->sum('goals'))->toBe(14)
        ->and((clone $stats)->sum('yellow_cards'))->toBe(1)
        ->and((clone $stats)->sum('straight_red_cards'))->toBe(1);

    // 9. Kompetisi selesai dan halaman publik menampilkan klasemen berurutan serta juara.
    $competition = app(CompetitionLifecycleService::class)->transition($competition->refresh(), CompetitionStatus::Completed);
    expect($competition->status)->toBe(CompetitionStatus::Completed);

    $parameters = ['competition' => $competition->slug, 'category' => $category->slug];
    $this->get(route('public.competitions.standings', $parameters))
        ->assertOk()
        ->assertSeeInOrder(['Garuda U12', 'Elang U12', 'Rajawali U12', 'Kasuari U12']);
    $this->get(route('public.competitions.show', $parameters))
        ->assertOk()
        ->assertSee('Kejuaraan selesai')
        ->assertSee('Garuda U12');
    $this->get(route('public.competitions.results', $parameters))
        ->assertOk()
        ->assertSee('Kasuari U12');
    $this->get(route('public.competitions.top-scorers', $parameters))->assertOk();

    // 10. Admin tiap SSB menerima pemberitahuan jadwal dan hasil untuk ketiga pertandingannya.
    foreach ($entries as $entry) {
        $types = Notification::query()->where('tenant_id', $entry->tenant_id)->pluck('type');

        expect($types->filter(fn (string $type): bool => $type === 'competition_match_scheduled'))->toHaveCount(3)
            ->and($types->filter(fn (string $type): bool => $type === 'competition_match_completed'))->toHaveCount(3);
    }
});

test('a home and away league schedules every pair twice with swapped venues', function (): void {
    [, $category] = e2eLeague(format: CompetitionTemplateFormat::LeagueHomeAway);
    $matches = e2eLeagueMatches($category);

    expect($matches)->toHaveCount(12)
        ->and($matches->pluck('matchday')->unique()->count())->toBe(6);

    $pairs = $matches->groupBy(fn (CompetitionMatch $match): string => collect([$match->home_entry_id, $match->away_entry_id])->sort()->implode('|'));
    expect($pairs)->toHaveCount(6);
    foreach ($pairs as $pairMatches) {
        expect($pairMatches)->toHaveCount(2)
            ->and($pairMatches[0]->home_entry_id)->toBe($pairMatches[1]->away_entry_id)
            ->and($pairMatches[0]->away_entry_id)->toBe($pairMatches[1]->home_entry_id);
    }
});

test('the league schedule cannot be generated twice or with fewer than two approved teams', function (): void {
    [, $category, $operator] = e2eLeague();

    expect(fn () => app(CompetitionLeagueScheduleService::class)->generate($category, $operator))
        ->toThrow(ValidationException::class, 'sudah memiliki pertandingan')
        ->and(CompetitionMatch::query()->where('competition_category_id', $category->getKey())->count())->toBe(6);

    [, $loneCategory, $loneOperator] = e2eLeague(['Sendirian'], generate: false);
    expect(fn () => app(CompetitionLeagueScheduleService::class)->generate($loneCategory, $loneOperator))
        ->toThrow(ValidationException::class, 'Minimal dua tim');
});

test('the league cannot be closed while matches lack an official result', function (): void {
    [, $category, $operator] = e2eLeague();
    $matches = e2eLeagueMatches($category);
    foreach ($matches->take(5) as $match) {
        e2ePlaySeasonMatch($match, $operator);
    }
    $finish = app(CompetitionCategoryFinishService::class);

    expect(fn () => $finish->finishLeague($category->refresh(), $operator))
        ->toThrow(ValidationException::class, 'Masih ada 1 pertandingan');
    expect($category->refresh()->finished_at)->toBeNull();

    e2ePlaySeasonMatch($matches->last(), $operator);
    $finish->finishLeague($category->refresh(), $operator);

    expect($category->refresh()->finished_at)->not->toBeNull()
        ->and(fn () => $finish->finishLeague($category, $operator))->toThrow(ValidationException::class, 'sudah ditutup');
});

test('a cancelled fixture does not block closing the league or the competition', function (): void {
    [$competition, $category, $operator, $entries] = e2eLeague();
    $matches = e2eLeagueMatches($category);
    $cancelled = $matches->first();
    $service = app(CompetitionMatchService::class);
    $service->schedule($cancelled, now()->addDay(), null, null, $operator);
    $service->cancel($cancelled->refresh(), 'Lapangan tidak tersedia.', $operator);

    foreach ($matches->skip(1) as $match) {
        e2ePlaySeasonMatch($match, $operator);
    }

    $finish = app(CompetitionCategoryFinishService::class);
    expect($finish->leagueFinishBlocker($category->refresh()))->toBeNull();
    $finish->finishLeague($category, $operator);
    $competition = app(CompetitionLifecycleService::class)->transition($competition->refresh(), CompetitionStatus::Completed);

    expect($competition->status)->toBe(CompetitionStatus::Completed)
        ->and($cancelled->refresh()->status)->toBe(CompetitionMatchStatus::Cancelled)
        ->and(collect(e2eStandingsByTeam($category))->sum('played'))->toBe(10);
});

test('teams level on every criterion must be ordered by hand before the league can close', function (): void {
    [, $category, $operator, $entries] = e2eLeague(['Garuda', 'Elang', 'Rajawali']);
    foreach (e2eLeagueMatches($category) as $match) {
        e2ePlayMatch($match, $operator, [], ['home_score' => 0, 'away_score' => 0]);
    }
    $finish = app(CompetitionCategoryFinishService::class);
    $standings = e2eStandingsByTeam($category);

    expect(collect($standings)->every(fn (CompetitionStanding $row): bool => $row->is_tied && $row->points === 2))->toBeTrue()
        ->and($finish->leagueFinishBlocker($category->refresh()))->toContain('nilai sama persis')
        ->and(fn () => $finish->finishLeague($category, $operator))->toThrow(ValidationException::class);

    $order = [$entries['Rajawali']->getKey(), $entries['Garuda']->getKey(), $entries['Elang']->getKey()];
    app(CompetitionStandingOverrideService::class)->decide($standings['Garuda'], $order, $operator);

    $closed = $finish->finishLeague($category->refresh(), $operator);
    expect($closed->champion_entry_id)->toBe($entries['Rajawali']->getKey())
        ->and($closed->runner_up_entry_id)->toBe($entries['Garuda']->getKey())
        ->and($closed->third_place_entry_id)->toBe($entries['Elang']->getKey());
});

test('correcting a result after the league closed withdraws the podium and the table follows', function (): void {
    [$competition, $category, $operator, $entries] = e2eLeague();
    foreach (e2eLeagueMatches($category) as $match) {
        e2ePlaySeasonMatch($match, $operator);
    }
    $finish = app(CompetitionCategoryFinishService::class);
    $finish->finishLeague($category->refresh(), $operator);
    expect($category->refresh()->champion_entry_id)->toBe($entries['Garuda']->getKey());

    $garudaKasuari = e2eLeagueMatches($category)->first(fn (CompetitionMatch $match): bool => in_array('Kasuari', [e2eShortName($match->homeEntry), e2eShortName($match->awayEntry)], true)
        && in_array('Garuda', [e2eShortName($match->homeEntry), e2eShortName($match->awayEntry)], true));

    $results = app(MatchResultService::class);
    $results->reopen($garudaKasuari->result, 'Hasil dikoreksi berita acara.', $operator);

    expect($category->refresh()->finished_at)->toBeNull()
        ->and($category->champion_entry_id)->toBeNull();

    $homeIsGaruda = e2eShortName($garudaKasuari->homeEntry) === 'Garuda';
    $draft = $results->saveDraft($garudaKasuari->refresh(), [
        'home_score' => $homeIsGaruda ? 0 : 5,
        'away_score' => $homeIsGaruda ? 5 : 0,
        'decision_method' => 'regular_time',
        'discrepancy_reason' => 'Garuda ternyata kalah telak.',
    ], $operator);
    $results->confirm($draft, $operator);

    $standings = e2eStandingsByTeam($category);
    expect($standings['Garuda']->points)->toBe(6)
        ->and($standings['Garuda']->rank)->toBe(1)
        ->and($standings['Kasuari']->points)->toBe(4)
        ->and($standings['Kasuari']->rank)->toBe(2)
        ->and($standings['Elang']->rank)->toBe(3);

    $closed = $finish->finishLeague($category->refresh(), $operator);
    expect($closed->champion_entry_id)->toBe($entries['Garuda']->getKey())
        ->and($closed->runner_up_entry_id)->toBe($entries['Kasuari']->getKey())
        ->and($closed->third_place_entry_id)->toBe($entries['Elang']->getKey());
});

test('a league cannot be reopened once the competition is completed', function (): void {
    [$competition, $category, $operator] = e2eLeague();
    foreach (e2eLeagueMatches($category) as $match) {
        e2ePlaySeasonMatch($match, $operator);
    }
    $finish = app(CompetitionCategoryFinishService::class);
    $finish->finishLeague($category->refresh(), $operator);
    app(CompetitionLifecycleService::class)->transition($competition->refresh(), CompetitionStatus::Completed);

    expect(fn () => $finish->reopenLeague($category->refresh(), $operator))
        ->toThrow(ValidationException::class, 'Kompetisi sudah selesai');
    expect($category->refresh()->finished_at)->not->toBeNull();
});
