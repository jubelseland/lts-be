<?php

use App\Enums\CompetitionBracketStatus;
use App\Enums\CompetitionCategoryFormat;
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
use App\Models\CompetitionGroup;
use App\Models\CompetitionMatch;
use App\Models\CompetitionPlayerStatistic;
use App\Models\CompetitionRound;
use App\Models\CompetitionStanding;
use App\Models\CompetitionTemplate;
use App\Models\LtsUser;
use App\Models\MatchEvent;
use App\Models\Notification;
use App\Services\CompetitionBracketService;
use App\Services\CompetitionEntryLifecycleService;
use App\Services\CompetitionGroupQualificationService;
use App\Services\CompetitionGroupService;
use App\Services\CompetitionLeagueScheduleService;
use App\Services\CompetitionLifecycleService;
use App\Services\CompetitionPhaseService;
use App\Services\CompetitionStandingOverrideService;
use App\Services\MatchResultService;
use App\Services\TenantCompetitionRegistrationService;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;

beforeEach(fn () => restoreActiveEntryUniqueIndex());

/**
 * CUP dengan fase grup: pendaftaran, persetujuan, pembagian grup, jadwal grup, lalu kompetisi berjalan.
 * Nama tim diurutkan abjad supaya pembagian grup otomatis dapat diprediksi (Alfa, Citra, ... ke grup A; Bravo, Delta, ... ke grup B).
 *
 * @param  list<string>  $names
 * @return array{Competition, CompetitionCategory, LtsUser, array<string, CompetitionEntry>, Collection<int, CompetitionGroup>}
 */
function e2eGroupCup(array $names, int $qualifiers = 4, int $groupCount = 2, CompetitionTemplateFormat $groupFormat = CompetitionTemplateFormat::LeagueSingleRound): array
{
    $operator = e2eOperator();
    $competition = Competition::factory()->create(['type' => CompetitionType::Tournament, 'status' => CompetitionStatus::Draft]);
    $category = CompetitionCategory::factory()->for($competition)->create([
        'competition_age_group_id' => CompetitionAgeGroup::query()->firstOrCreate(['age' => 12], ['name' => 'U12', 'is_active' => true])->getKey(),
        'competition_template_id' => CompetitionTemplate::factory()->create(['format' => CompetitionTemplateFormat::SingleMatch, 'is_active' => true])->getKey(),
        'team_limit' => 16,
        'has_third_place_match' => true,
        'registration_fee' => null,
        'uses_group_stage' => true,
        'knockout_qualifier_count' => $qualifiers,
        'phase_template_id' => CompetitionTemplate::factory()->create(['format' => $groupFormat, 'is_active' => true])->getKey(),
    ]);
    $lifecycle = app(CompetitionLifecycleService::class);
    $lifecycle->transition($competition->refresh(), CompetitionStatus::Registration);

    $entries = [];
    foreach ($names as $name) {
        [$tenant, $team] = e2eSsbWithTeam($name, 12);
        $entry = app(TenantCompetitionRegistrationService::class)->register($tenant, [
            'competition_id' => $competition->getKey(),
            'competition_category_id' => $category->getKey(),
            'tournament_team_id' => $team->getKey(),
        ]);
        app(CompetitionEntryLifecycleService::class)->startReview($entry);
        $entries[$name] = app(CompetitionEntryLifecycleService::class)->approve($entry->refresh(), $operator);
    }

    $groups = app(CompetitionGroupService::class)->autoGenerateGroups($category->refresh(), $groupCount, false, $operator);
    app(CompetitionLeagueScheduleService::class)->generate($category->refresh(), $operator);
    $competition = $lifecycle->transition($competition->refresh(), CompetitionStatus::Active);

    return [$competition, $category->refresh(), $operator, $entries, $groups->values()];
}

/** @return array<string, CompetitionStanding> */
function e2eGroupStandings(CompetitionGroup $group): array
{
    return CompetitionStanding::query()->where('competition_group_id', $group->getKey())
        ->with('entry')->orderBy('rank')->get()
        ->keyBy(fn (CompetitionStanding $row): string => e2eShortName($row->entry))->all();
}

/**
 * @param  list<list<string>>  $strengthByGroup  urutan kekuatan tim tiap grup menurut urutan grup
 * @param  list<int>  $winnerGoals  gol pemenang tiap grup
 */
function e2ePlayGroupStage(CompetitionCategory $category, LtsUser $operator, array $strengthByGroup, array $winnerGoals = []): void
{
    $groupIndex = CompetitionGroup::query()->where('competition_category_id', $category->getKey())
        ->orderBy('sort_order')->pluck('id')->flip();

    foreach (CompetitionMatch::query()->where('competition_category_id', $category->getKey())->whereNotNull('competition_group_id')->with(['homeEntry', 'awayEntry'])->orderBy('match_number')->get() as $match) {
        $index = $groupIndex[$match->competition_group_id];
        e2ePlayByStrength($match, $operator, $strengthByGroup[$index], $winnerGoals[$index] ?? 1);
    }
}

/** @param list<string> $teams */
function e2eFirstRoundTieOf(CompetitionCategory $category, array $teams): CompetitionBracketTie
{
    sort($teams);

    foreach ([1, 2] as $tieNumber) {
        $tie = e2ePlayoffTie($category, CompetitionRoundKind::Knockout, 1, $tieNumber);

        if (e2eTieTeams($tie) === $teams) {
            return $tie;
        }
    }

    throw new RuntimeException('Tidak ada pertandingan babak pertama untuk ' . implode(' vs ', $teams));
}

test('a group stage cup runs from registration through the groups and the knockout to a crowned champion', function (): void {
    $teams = ['Alfa', 'Bravo', 'Citra', 'Delta', 'Echo', 'Foxtrot', 'Gamma', 'Hotel'];
    [$competition, $category, $operator, $entries, $groups] = e2eGroupCup($teams, 4);
    $phase = app(CompetitionPhaseService::class);
    $lifecycle = app(CompetitionLifecycleService::class);
    $groupA = ['Alfa', 'Citra', 'Echo', 'Gamma'];
    $groupB = ['Bravo', 'Delta', 'Foxtrot', 'Hotel'];

    // 1. Format dikenali sebagai CUP grup lalu knockout; delapan tim terbagi rata ke dua grup menurut abjad.
    expect($category->format())->toBe(CompetitionCategoryFormat::GroupKnockout)
        ->and($groups)->toHaveCount(2);
    foreach ([$groupA, $groupB] as $index => $members) {
        $assigned = $groups[$index]->groupEntries()->with('entry')->get()->map(fn ($assignment): string => e2eShortName($assignment->entry))->sort()->values()->all();
        expect($assigned)->toBe($members);
    }

    // 2. Jadwal fase grup: 6 pertandingan per grup, semuanya milik sebuah grup; grup tidak bisa dibagi ulang lagi.
    $matches = CompetitionMatch::query()->where('competition_category_id', $category->getKey())->get();
    expect($matches)->toHaveCount(12)
        ->and($matches->whereNull('competition_group_id'))->toHaveCount(0)
        ->and($matches->groupBy('competition_group_id')->map->count()->values()->all())->toBe([6, 6])
        ->and(fn () => app(CompetitionGroupService::class)->autoGenerateGroups($category, 2, false, $operator))
        ->toThrow(ValidationException::class, 'hanya dapat diubah selama masa pendaftaran');

    // 3. Klasemen tiap grup dimulai dari nol; fase grup belum bisa ditutup.
    foreach ($groups as $group) {
        expect(collect(e2eGroupStandings($group))->every(fn (CompetitionStanding $row): bool => $row->played === 0 && $row->points === 0))->toBeTrue();
    }
    expect($phase->closeBlocker($category))->toBe('Masih ada 12 pertandingan yang belum punya hasil resmi.');

    // 4. Fase grup dimainkan. Grup B menang lebih besar sehingga juaranya lebih unggul dari juara grup A.
    e2ePlayGroupStage($category, $operator, [$groupA, $groupB], [1, 2]);
    foreach ([$groupA, $groupB] as $index => $members) {
        $table = e2eGroupStandings($groups[$index]);
        foreach ($members as $position => $team) {
            expect($table[$team]->rank)->toBe($position + 1)
                ->and($table[$team]->played)->toBe(3)
                ->and($table[$team]->points)->toBe(9 - (3 * $position))
                ->and($table[$team]->is_tied)->toBeFalse();
        }
    }

    // 5. Dua teratas tiap grup lolos, diurutkan lintas grup; kompetisi belum bisa selesai.
    $qualifiers = $phase->qualifiers($category->refresh());
    expect($qualifiers->map(fn (array $qualifier): string => e2eShortName($qualifier['entry']))->all())->toBe(['Bravo', 'Alfa', 'Delta', 'Citra'])
        ->and($qualifiers->contains(fn (array $qualifier): bool => $qualifier['advances_directly']))->toBeFalse()
        ->and($phase->closeBlocker($category))->toBeNull()
        ->and(fn () => $lifecycle->transition($competition->refresh(), CompetitionStatus::Completed))->toThrow(ValidationException::class);

    // 6. Fase grup ditutup dan bagan knockout dibuat; tim satu grup tidak bertemu di babak pertama.
    $bracket = $phase->closePhase($category, $operator);
    $category->refresh();
    expect($category->isFirstPhaseClosed())->toBeTrue()
        ->and($bracket->status)->toBe(CompetitionBracketStatus::Generated)
        ->and($category->finished_at)->toBeNull();
    $semiOne = e2eFirstRoundTieOf($category, ['Bravo', 'Citra']);
    $semiTwo = e2eFirstRoundTieOf($category, ['Alfa', 'Delta']);
    $final = e2ePlayoffTie($category, CompetitionRoundKind::Knockout, 2);
    $third = e2ePlayoffTie($category, CompetitionRoundKind::Placement, 3);

    // 7. Hasil grup tidak bisa dikoreksi selama fase grup tertutup; bagan harus dikunci sebelum dimainkan.
    $groupMatch = CompetitionMatch::query()->where('competition_category_id', $category->getKey())->whereNotNull('competition_group_id')->firstOrFail();
    expect(fn () => app(MatchResultService::class)->reopen($groupMatch->result, 'Salah input.', $operator))
        ->toThrow(ValidationException::class, 'Fase grup sudah ditutup');
    app(CompetitionBracketService::class)->lock($bracket, $operator);

    // 8. Semifinal 1: Bravo menang 2-0 atas Citra.
    e2ePlayLeagueMatch(e2eTieOnlyMatch($semiOne), $operator, ['Bravo' => 2, 'Citra' => 0]);
    expect($semiOne->refresh()->winner_entry_id)->toBe($entries['Bravo']->getKey());

    // 9. Semifinal 2: Alfa melawan Delta seri 1-1; Delta menang adu penalti.
    $semiTwoMatch = e2eTieOnlyMatch($semiTwo);
    $homeIsDelta = e2eShortName($semiTwoMatch->homeEntry) === 'Delta';
    [$homeRoster] = e2eRosterIds($semiTwoMatch->homeEntry);
    [$awayRoster] = e2eRosterIds($semiTwoMatch->awayEntry);
    e2ePlayMatch($semiTwoMatch, $operator, [
        e2eEvent('goal', $semiTwoMatch->homeEntry, $homeRoster, 25),
        e2eEvent('goal', $semiTwoMatch->awayEntry, $awayRoster, 75),
    ], [
        'home_score' => 1, 'away_score' => 1,
        'decision_method' => 'penalties', 'penalties_played' => true,
        'home_penalty_score' => $homeIsDelta ? 5 : 4,
        'away_penalty_score' => $homeIsDelta ? 4 : 5,
    ]);
    expect($semiTwo->refresh()->winner_entry_id)->toBe($entries['Delta']->getKey())
        ->and(e2eTieTeams($final))->toBe(['Bravo', 'Delta'])
        ->and(e2eTieTeams($third))->toBe(['Alfa', 'Citra']);

    // 10. Juara 3: Alfa menang 2-1. Final: Delta, juara grup B peringkat kedua, mengalahkan Bravo 1-0.
    e2ePlayLeagueMatch(e2eTieOnlyMatch($third), $operator, ['Alfa' => 2, 'Citra' => 1]);
    expect($category->refresh()->finished_at)->toBeNull();
    e2ePlayLeagueMatch(e2eTieOnlyMatch($final), $operator, ['Delta' => 1, 'Bravo' => 0]);
    $category->refresh();
    expect($category->champion_entry_id)->toBe($entries['Delta']->getKey())
        ->and($category->runner_up_entry_id)->toBe($entries['Bravo']->getKey())
        ->and($category->third_place_entry_id)->toBe($entries['Alfa']->getKey())
        ->and($category->finished_at)->not->toBeNull();

    // 11. Klasemen grup tidak berubah oleh pertandingan knockout.
    foreach ([$groupA, $groupB] as $index => $members) {
        foreach (e2eGroupStandings($groups[$index]) as $row) {
            expect($row->played)->toBe(3);
        }
    }

    // 12. Statistik pemain mencakup fase grup dan knockout: 22 gol grup + 8 gol knockout.
    $matchIds = CompetitionMatch::query()->where('competition_category_id', $category->getKey())->pluck('id');
    expect(MatchEvent::query()->whereIn('competition_match_id', $matchIds)->where('type', 'goal')->count())->toBe(30)
        ->and((int) CompetitionPlayerStatistic::query()->where('competition_category_id', $category->getKey())->sum('goals'))->toBe(30);

    // 13. Kompetisi selesai; halaman publik menampilkan kedua grup, bagan, dan juara.
    $competition = $lifecycle->transition($competition->refresh(), CompetitionStatus::Completed);
    expect($competition->status)->toBe(CompetitionStatus::Completed);
    $parameters = ['competition' => $competition->slug, 'category' => $category->slug];
    $this->get(route('public.competitions.standings', $parameters))
        ->assertOk()
        ->assertSee($groups[0]->name)
        ->assertSee($groups[1]->name)
        ->assertSee('Alfa U12')
        ->assertSee('Hotel U12');
    $this->get(route('public.competitions.bracket', $parameters))
        ->assertOk()
        ->assertSee('Delta U12')
        ->assertSee('Perebutan Juara 3');
    $this->get(route('public.competitions.show', $parameters))
        ->assertOk()
        ->assertSee('Kejuaraan selesai')
        ->assertSee('Delta U12');

    // 14. Tiap SSB menerima pemberitahuan jadwal dan hasil untuk setiap pertandingannya.
    foreach ($entries as $entry) {
        $matchCount = CompetitionMatch::query()
            ->where(fn ($query) => $query->where('home_entry_id', $entry->getKey())->orWhere('away_entry_id', $entry->getKey()))
            ->count();
        $types = Notification::query()->where('tenant_id', $entry->tenant_id)->pluck('type');

        expect($types->filter(fn (string $type): bool => $type === 'competition_match_scheduled'))->toHaveCount($matchCount)
            ->and($types->filter(fn (string $type): bool => $type === 'competition_match_completed'))->toHaveCount($matchCount);
    }
});

test('teams level on the qualification line inside a group must be ordered by hand before the group phase closes', function (): void {
    $teams = ['Alfa', 'Bravo', 'Citra', 'Delta', 'Echo', 'Foxtrot'];
    [, $category, $operator, $entries, $groups] = e2eGroupCup($teams, 4);
    foreach (CompetitionMatch::query()->where('competition_category_id', $category->getKey())->with(['homeEntry', 'awayEntry'])->get() as $match) {
        e2ePlayMatch($match, $operator, [], ['home_score' => 0, 'away_score' => 0]);
    }
    $phase = app(CompetitionPhaseService::class);

    expect($phase->closeBlocker($category->refresh()))->toContain('nilainya sama persis')
        ->and(fn () => $phase->closePhase($category, $operator))->toThrow(ValidationException::class, 'nilainya sama persis');

    $overrides = app(CompetitionStandingOverrideService::class);
    $rowA = e2eGroupStandings($groups[0])['Alfa'];
    $overrides->decide($rowA, [$entries['Citra']->getKey(), $entries['Alfa']->getKey(), $entries['Echo']->getKey()], $operator);
    expect($phase->closeBlocker($category->refresh()))->toContain('nilainya sama persis');

    $rowB = e2eGroupStandings($groups[1])['Bravo'];
    $overrides->decide($rowB, [$entries['Delta']->getKey(), $entries['Foxtrot']->getKey(), $entries['Bravo']->getKey()], $operator);
    $phase->closePhase($category->refresh(), $operator);

    $qualifiers = $phase->qualifiers($category->refresh())->map(fn (array $qualifier): string => e2eShortName($qualifier['entry']))->sort()->values()->all();
    expect($qualifiers)->toBe(['Alfa', 'Citra', 'Delta', 'Foxtrot']);
});

test('with a best ranked quota the level teams of different groups must be ordered by hand', function (): void {
    $teams = ['Alfa', 'Bravo', 'Citra', 'Delta', 'Echo', 'Foxtrot'];
    [, $category, $operator, $entries] = e2eGroupCup($teams, 3);
    e2ePlayGroupStage($category, $operator, [['Alfa', 'Citra', 'Echo'], ['Bravo', 'Delta', 'Foxtrot']]);
    $phase = app(CompetitionPhaseService::class);
    $qualification = app(CompetitionGroupQualificationService::class);

    expect($qualification->quotaSplit($category->refresh())->describe())->toBe('juara tiap grup + 1 peringkat 2 terbaik')
        ->and($phase->closeBlocker($category))->toContain('jatah peringkat 2 terbaik')
        ->and($qualification->tiedAtBestRankedLine($category)->map(fn ($entry): string => e2eShortName($entry))->sort()->values()->all())->toBe(['Citra', 'Delta'])
        ->and(fn () => $qualification->decideBestRanked($category, [$entries['Citra']->getKey()], $operator))
        ->toThrow(ValidationException::class, 'masing-masing satu kali');

    $qualification->decideBestRanked($category, [$entries['Delta']->getKey(), $entries['Citra']->getKey()], $operator);
    expect($phase->closeBlocker($category->refresh()))->toBeNull();

    $qualifiers = $phase->qualifiers($category);
    $names = $qualifiers->map(fn (array $qualifier): string => e2eShortName($qualifier['entry']))->all();
    expect($names)->toHaveCount(3)
        ->and($names)->toContain('Alfa', 'Bravo', 'Delta')
        ->and($names)->not->toContain('Citra')
        ->and($qualifiers->pluck('advances_directly')->all())->toBe([true, false, false]);

    $bracket = $phase->closePhase($category, $operator);
    expect(CompetitionRound::query()->where('competition_category_id', $category->getKey())->where('kind', CompetitionRoundKind::Placement->value)->exists())->toBeFalse()
        ->and(CompetitionBracketTie::query()->where('competition_bracket_id', $bracket->getKey())->count())->toBe(3);
});

test('reopening the group phase lets a result be corrected and the knockout follow the new tables', function (): void {
    $teams = ['Alfa', 'Bravo', 'Citra', 'Delta', 'Echo', 'Foxtrot'];
    $strength = [['Alfa', 'Citra', 'Echo'], ['Bravo', 'Delta', 'Foxtrot']];
    [, $category, $operator, , $groups] = e2eGroupCup($teams, 4);
    e2ePlayGroupStage($category, $operator, $strength, [1, 2]);
    $phase = app(CompetitionPhaseService::class);

    $bracket = $phase->closePhase($category, $operator);
    $teamsInBracket = fn (): array => collect([1, 2])
        ->flatMap(fn (int $number): array => e2eTieTeams(e2ePlayoffTie($category->refresh(), CompetitionRoundKind::Knockout, 1, $number)))
        ->sort()->values()->all();
    expect($teamsInBracket())->toBe(['Alfa', 'Bravo', 'Citra', 'Delta']);

    $phase->reopenPhase($category, $operator);
    expect($category->refresh()->isFirstPhaseClosed())->toBeFalse()
        ->and(CompetitionBracket::query()->where('competition_category_id', $category->getKey())->exists())->toBeFalse();

    $decider = CompetitionMatch::query()->where('competition_group_id', $groups[0]->getKey())->with(['homeEntry', 'awayEntry'])->get()
        ->first(fn (CompetitionMatch $match): bool => collect([e2eShortName($match->homeEntry), e2eShortName($match->awayEntry)])->sort()->values()->all() === ['Citra', 'Echo']);
    $results = app(MatchResultService::class);
    $results->reopen($decider->result, 'Berita acara menyatakan Echo menang.', $operator);
    $echoIsHome = e2eShortName($decider->homeEntry) === 'Echo';
    $draft = $results->saveDraft($decider->refresh(), [
        'home_score' => $echoIsHome ? 1 : 0,
        'away_score' => $echoIsHome ? 0 : 1,
        'decision_method' => 'regular_time',
        'discrepancy_reason' => 'Koreksi berita acara.',
    ], $operator);
    $results->confirm($draft, $operator);

    $table = e2eGroupStandings($groups[0]);
    expect($table['Echo']->rank)->toBe(2)
        ->and($table['Citra']->rank)->toBe(3);

    $bracket = $phase->closePhase($category->refresh(), $operator);
    expect($teamsInBracket())->toBe(['Alfa', 'Bravo', 'Delta', 'Echo']);

    app(CompetitionBracketService::class)->lock($bracket, $operator);
    expect(fn () => $phase->reopenPhase($category, $operator))->toThrow(ValidationException::class, 'sudah dikunci');
});

test('group assignments are frozen once the competition is running', function (): void {
    [, $category, $operator, $entries, $groups] = e2eGroupCup(['Alfa', 'Bravo', 'Citra', 'Delta', 'Echo', 'Foxtrot'], 4);
    $groupService = app(CompetitionGroupService::class);
    $assignment = $groups[0]->groupEntries()->where('competition_entry_id', $entries['Echo']->getKey())->firstOrFail();
    $assignedBefore = $category->groups()->withCount('groupEntries')->get()->sum('group_entries_count');

    expect(fn () => $groupService->removeAssignment($assignment, $operator))->toThrow(ValidationException::class)
        ->and(fn () => $groupService->moveEntryToGroup($entries['Echo'], $groups[1], null, $operator))->toThrow(ValidationException::class)
        ->and(fn () => $groupService->clearGroups($category, $operator))->toThrow(ValidationException::class)
        ->and(fn () => $assignment->delete())->toThrow(ValidationException::class, 'selama masa pendaftaran');

    e2ePlayGroupStage($category, $operator, [['Alfa', 'Citra', 'Echo'], ['Bravo', 'Delta', 'Foxtrot']]);

    expect($category->groups()->withCount('groupEntries')->get()->sum('group_entries_count'))->toBe($assignedBefore)
        ->and(app(CompetitionPhaseService::class)->closeBlocker($category->refresh()))->toBeNull();
});
