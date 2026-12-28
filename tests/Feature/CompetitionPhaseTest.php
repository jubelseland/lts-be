<?php

use App\Enums\CompetitionBracketStatus;
use App\Enums\CompetitionEntryStatus;
use App\Enums\CompetitionMatchStatus;
use App\Enums\CompetitionStatus;
use App\Enums\CompetitionTemplateFormat;
use App\Enums\CompetitionType;
use App\Filament\Lts\Pages\CompetitionLeague;
use App\Models\Competition;
use App\Models\CompetitionAgeGroup;
use App\Models\CompetitionBracket;
use App\Models\CompetitionBracketTie;
use App\Models\CompetitionCategory;
use App\Models\CompetitionEntry;
use App\Models\CompetitionMatch;
use App\Models\CompetitionStanding;
use App\Models\CompetitionTemplate;
use App\Models\LtsRole;
use App\Models\LtsUser;
use App\Models\MatchResult;
use App\Models\Notification;
use App\Models\Tenant;
use App\Models\TournamentTeam;
use App\Services\CompetitionBracketService;
use App\Services\CompetitionCategoryFinishService;
use App\Services\CompetitionEntryLifecycleService;
use App\Services\CompetitionPhaseService;
use App\Services\CompetitionStandingOverrideService;
use App\Services\LtsAuthorizationSynchronizer;
use App\Services\MatchResultService;
use App\Services\StandingsService;
use Filament\Facades\Filament;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Symfony\Component\HttpKernel\Exception\HttpException;

function phaseActor(): LtsUser
{
    app(LtsAuthorizationSynchronizer::class)->sync();
    $actor = LtsUser::factory()->create();
    $actor->roles()->attach(LtsRole::query()->where('key', 'superadmin')->value('id'));

    return $actor;
}

function phaseViewer(): LtsUser
{
    app(LtsAuthorizationSynchronizer::class)->sync();

    return LtsUser::factory()->create();
}

function phasePlayMatch(CompetitionCategory $category, CompetitionEntry $home, CompetitionEntry $away, int $homeScore, int $awayScore, bool $official = true): CompetitionMatch
{
    $match = CompetitionMatch::factory()->forCategory($category)->withDirectEntries($home, $away)->create();

    if (! $official) {
        return $match;
    }

    DB::table('matches')->where('id', $match->getKey())->update(['status' => CompetitionMatchStatus::Completed->value]);
    DB::table('match_results')->insert([
        'id' => (string) Str::uuid(),
        'competition_match_id' => $match->getKey(),
        'status' => 'confirmed',
        'home_score' => $homeScore,
        'away_score' => $awayScore,
        'decision_method' => 'regular_time',
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    return $match->refresh();
}

/**
 * Builds a running league plus playoff where team i beats every team after it 1-0, unless a pair is overridden.
 *
 * @param  array<string, array{int, int}>  $scores  keyed "i-j" for the home index and away index
 * @return array{CompetitionCategory, list<CompetitionEntry>}
 */
function phaseLeague(int $teams, int $qualifiers, bool $played = true, array $scores = [], CompetitionTemplateFormat $playoffFormat = CompetitionTemplateFormat::SingleMatch): array
{
    $competition = Competition::factory()->create(['type' => CompetitionType::League]);
    $category = CompetitionCategory::factory()->for($competition)->create([
        'competition_age_group_id' => CompetitionAgeGroup::query()->firstOrCreate(['age' => 12], ['name' => 'U12', 'is_active' => true])->getKey(),
        'competition_template_id' => CompetitionTemplate::factory()->create(['format' => CompetitionTemplateFormat::LeagueSingleRound, 'is_active' => true])->getKey(),
        'knockout_qualifier_count' => $qualifiers,
        'phase_template_id' => CompetitionTemplate::factory()->create(['format' => $playoffFormat, 'is_active' => true])->getKey(),
        'standings_tie_breakers' => ['goal_difference', 'goals_for'],
    ]);
    Competition::query()->whereKey($competition->getKey())->update(['status' => CompetitionStatus::Registration->value]);

    $entries = [];
    foreach (array_slice(range('A', 'L'), 0, $teams) as $name) {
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

    for ($home = 0; $home < $teams; $home++) {
        for ($away = $home + 1; $away < $teams; $away++) {
            $isLast = $home === $teams - 2 && $away === $teams - 1;
            [$homeScore, $awayScore] = $scores["{$home}-{$away}"] ?? [1, 0];
            phasePlayMatch($category, $entries[$home], $entries[$away], $homeScore, $awayScore, $played || ! $isLast);
        }
    }

    Competition::query()->whereKey($competition->getKey())->update(['status' => CompetitionStatus::Active->value]);
    app(StandingsService::class)->rebuildCategory($category);

    return [$category->refresh(), $entries];
}

/** @return list<array{?string, ?string}> */
function phaseOpening(CompetitionBracket $bracket): array
{
    return CompetitionBracketTie::query()
        ->where('competition_bracket_id', $bracket->getKey())
        ->whereHas('round', fn ($query) => $query->where('sort_order', 1))
        ->with(['homeEntry', 'awayEntry'])
        ->orderBy('tie_number')->get()
        ->map(fn (CompetitionBracketTie $tie): array => [$tie->homeEntry?->display_name, $tie->awayEntry?->display_name])
        ->all();
}

function phaseService(): CompetitionPhaseService
{
    return app(CompetitionPhaseService::class);
}

test('closing the league phase builds a draft playoff from the top teams', function (): void {
    [$category] = phaseLeague(6, 4);

    $bracket = phaseService()->closePhase($category, phaseActor());

    expect($category->refresh()->isFirstPhaseClosed())->toBeTrue()
        ->and($category->group_phase_closed_by_lts_user_id)->not->toBeNull()
        ->and($bracket->status)->toBe(CompetitionBracketStatus::Generated)
        ->and(phaseOpening($bracket))->toBe([['A', 'D'], ['B', 'C']]);
});

test('the qualifier preview lists the top teams with byes first', function (): void {
    [$category] = phaseLeague(8, 6);

    $qualifiers = phaseService()->qualifiers($category);

    expect($qualifiers)->toHaveCount(6)
        ->and($qualifiers->pluck('rank')->all())->toBe([1, 2, 3, 4, 5, 6])
        ->and($qualifiers->pluck('entry.display_name')->all())->toBe(['A', 'B', 'C', 'D', 'E', 'F'])
        ->and($qualifiers->pluck('advances_directly')->all())->toBe([true, true, false, false, false, false]);
});

test('closing needs every league result to be official', function (): void {
    [$category] = phaseLeague(4, 4, played: false);

    expect(phaseService()->closeBlocker($category))->toBe('Masih ada 1 pertandingan yang belum punya hasil resmi.')
        ->and(fn () => phaseService()->closePhase($category, phaseActor()))
        ->toThrow(ValidationException::class, 'Masih ada 1 pertandingan yang belum punya hasil resmi.');
});

test('closing needs a running competition and a playoff format', function (): void {
    [$category] = phaseLeague(4, 4);
    Competition::query()->whereKey($category->competition_id)->update(['status' => CompetitionStatus::Registration->value]);

    $plain = CompetitionCategory::factory()->for(Competition::factory()->create(['type' => CompetitionType::League]))->create();

    expect(phaseService()->closeBlocker($category->refresh()))->toBe('Kompetisi harus sudah berjalan untuk menutup fase liga.')
        ->and(phaseService()->closeBlocker($plain))->toBe('Tutup fase liga hanya untuk format Liga lalu playoff.');
});

test('closing is refused when too few teams are approved', function (): void {
    [$category] = phaseLeague(3, 4);

    expect(phaseService()->closeBlocker($category))->toBe('Jumlah tim disetujui (3) kurang dari jumlah tim lolos (4).');
});

test('a tie across the qualification line blocks closing', function (): void {
    [$category, $entries] = phaseLeague(6, 4, scores: ['3-4' => [0, 0]]);

    expect(phaseService()->closeBlocker($category))
        ->toBe('Ada tim dengan nilai sama persis di garis lolos (peringkat 4 dan 5). Putuskan urutannya di menu Klasemen.');

    $row = CompetitionStanding::query()->where('competition_entry_id', $entries[3]->getKey())->firstOrFail();
    app(CompetitionStandingOverrideService::class)->decide($row, [(string) $entries[4]->getKey(), (string) $entries[3]->getKey()], phaseActor());

    expect(phaseService()->closeBlocker($category->refresh()))->toBeNull()
        ->and(phaseOpening(phaseService()->closePhase($category, phaseActor())))->toBe([['A', 'E'], ['B', 'C']]);
});

test('a tie fully inside the qualifiers does not block closing', function (): void {
    [$category] = phaseLeague(6, 4, scores: ['0-1' => [0, 0]]);

    expect(phaseService()->closeBlocker($category))->toBeNull();
});

test('reopening the phase removes the draft playoff', function (): void {
    [$category] = phaseLeague(6, 4);
    $actor = phaseActor();
    phaseService()->closePhase($category, $actor);

    phaseService()->reopenPhase($category->refresh(), $actor);

    expect($category->refresh()->isFirstPhaseClosed())->toBeFalse()
        ->and($category->group_phase_closed_by_lts_user_id)->toBeNull()
        ->and($category->bracket()->exists())->toBeFalse()
        ->and($category->rounds()->count())->toBe(0)
        ->and($category->matches()->whereNotNull('competition_bracket_tie_id')->count())->toBe(0)
        ->and($category->matches()->count())->toBe(15)
        ->and(phaseOpening(phaseService()->closePhase($category, $actor)))->toBe([['A', 'D'], ['B', 'C']]);
});

test('a locked playoff blocks reopening the phase', function (): void {
    [$category] = phaseLeague(6, 4);
    $actor = phaseActor();
    $bracket = phaseService()->closePhase($category, $actor);
    app(CompetitionBracketService::class)->lock($bracket, $actor);

    expect(fn () => phaseService()->reopenPhase($category->refresh(), $actor))
        ->toThrow(ValidationException::class, 'Bagan playoff sudah dikunci. Buka kunci bagan dulu.');
});

test('reopening the phase is refused once a playoff match was played', function (): void {
    [$category] = phaseLeague(6, 4);
    $actor = phaseActor();
    phaseService()->closePhase($category, $actor);
    $playoffMatch = $category->matches()->whereNotNull('competition_bracket_tie_id')->firstOrFail();
    DB::table('matches')->where('id', $playoffMatch->getKey())->update(['status' => CompetitionMatchStatus::Completed->value]);

    expect(fn () => phaseService()->reopenPhase($category->refresh(), $actor))
        ->toThrow(ValidationException::class, 'Fase liga tidak bisa dibuka kembali karena pertandingan playoff sudah dimulai.');
});

test('reopening an open phase and a finished competition is refused', function (): void {
    [$category] = phaseLeague(4, 4);

    expect(fn () => phaseService()->reopenPhase($category, phaseActor()))
        ->toThrow(ValidationException::class, 'Fase liga ini belum ditutup.');

    phaseService()->closePhase($category, phaseActor());
    Competition::query()->whereKey($category->competition_id)->update(['status' => CompetitionStatus::Completed->value]);

    expect(fn () => phaseService()->reopenPhase($category->refresh(), phaseActor()))
        ->toThrow(ValidationException::class, 'Kompetisi sudah selesai. Fase liga tidak bisa dibuka kembali.');
});

test('a league result cannot be reopened after the phase is closed', function (): void {
    [$category] = phaseLeague(4, 4);
    $actor = phaseActor();
    $result = MatchResult::query()->firstOrFail();
    phaseService()->closePhase($category, $actor);

    expect(fn () => app(MatchResultService::class)->reopen($result, 'Salah input', $actor))
        ->toThrow(ValidationException::class, 'Fase liga sudah ditutup. Buka kembali fase liga dulu untuk mengoreksi hasil.');
});

test('a team cannot be disqualified while the playoff is a draft', function (): void {
    [$category, $entries] = phaseLeague(6, 4);
    phaseService()->closePhase($category, phaseActor());

    expect(fn () => app(CompetitionEntryLifecycleService::class)->disqualify($entries[0], phaseActor(), 'Pelanggaran'))
        ->toThrow(ValidationException::class, 'Bagan playoff masih draf. Buka kembali fase liga dulu sebelum mendiskualifikasi tim.');
});

test('only organisers can close or reopen the phase', function (): void {
    [$category] = phaseLeague(4, 4);

    expect(fn () => phaseService()->closePhase($category, phaseViewer()))->toThrow(HttpException::class);

    phaseService()->closePhase($category, phaseActor());

    expect(fn () => phaseService()->reopenPhase($category->refresh(), phaseViewer()))->toThrow(HttpException::class);
});

test('a league plus playoff points to the playoff for its champion', function (): void {
    [$category] = phaseLeague(4, 4);
    $finish = app(CompetitionCategoryFinishService::class);

    expect($finish->leagueFinishBlocker($category))->toBe('Juara ditentukan lewat playoff. Tutup fase liga lalu mainkan playoff.')
        ->and($finish->manualFinishBlocker($category))->toBe('Juara ditentukan lewat playoff. Tutup fase liga lalu mainkan playoff.');
});

test('the playoff champion finishes the age group', function (): void {
    [$category, $entries] = phaseLeague(6, 4);
    $actor = phaseActor();
    $bracket = phaseService()->closePhase($category, $actor);
    app(CompetitionBracketService::class)->lock($bracket, $actor);
    $results = app(MatchResultService::class);

    $play = function (CompetitionBracketTie $tie) use ($results, $actor): void {
        $match = $tie->refresh()->matches()->firstOrFail();
        DB::table('matches')->where('id', $match->getKey())->update(['status' => CompetitionMatchStatus::AwaitingResult->value]);
        $draft = $results->saveDraft($match->refresh(), [
            'home_score' => 1,
            'away_score' => 0,
            'decision_method' => 'regular_time',
            'discrepancy_reason' => 'Sesuai berita acara.',
        ], $actor);
        $results->confirm($draft, $actor);
    };

    $ties = fn (string $round) => CompetitionBracketTie::query()->where('competition_bracket_id', $bracket->getKey())
        ->whereHas('round', fn ($query) => $query->where('name', $round))->orderBy('tie_number')->get();

    foreach ($ties('Semifinal') as $tie) {
        $play($tie);
    }
    $play($ties('Final')->first());
    $play($ties('Perebutan Juara 3')->first());

    $category->refresh();

    expect($category->champion_entry_id)->toBe($entries[0]->getKey())
        ->and($category->runner_up_entry_id)->toBe($entries[1]->getKey())
        ->and($category->third_place_entry_id)->toBe($entries[3]->getKey())
        ->and($category->isFinished())->toBeTrue();
});

test('closing the phase tells only the SSBs that qualified', function (): void {
    [$category, $entries] = phaseLeague(6, 4);
    $admins = collect($entries)->map(fn (CompetitionEntry $entry) => subscriptionAdmin((string) $entry->tenant_id));

    phaseService()->closePhase($category, phaseActor());

    $notified = Notification::query()->where('type', 'competition_entry_qualified')->pluck('user_id');

    expect($notified->sort()->values()->all())->toBe($admins->take(4)->map(fn ($admin) => $admin->getKey())->sort()->values()->all());
});

test('closing the league phase lists each playoff qualifier on its own row', function (): void {
    [$category] = phaseLeague(6, 4);
    Filament::setCurrentPanel(Filament::getPanel('lts'));

    $page = Livewire::withQueryParams(['category' => $category->getKey()])
        ->actingAs(phaseActor(), 'lts')
        ->test(CompetitionLeague::class)
        ->mountAction('closePhase');
    $html = implode("\n", $page->effects['partials'] ?? []) . "\n" . $page->html();

    expect($html)->toContain('Tim yang lolos ke playoff')
        ->not->toContain('Dua tim dari grup yang sama')
        ->and(substr_count($html, 'data-qualifier-row'))->toBe(4);
});
