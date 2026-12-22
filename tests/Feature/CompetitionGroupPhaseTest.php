<?php

use App\Enums\CompetitionBracketStatus;
use App\Enums\CompetitionMatchStatus;
use App\Enums\CompetitionStatus;
use App\Models\Competition;
use App\Models\CompetitionBracket;
use App\Models\CompetitionBracketTie;
use App\Models\CompetitionCategory;
use App\Models\CompetitionEntry;
use App\Models\CompetitionGroupEntry;
use App\Models\CompetitionMatch;
use App\Models\LtsRole;
use App\Models\LtsUser;
use App\Models\MatchResult;
use App\Services\CompetitionBracketService;
use App\Services\CompetitionCategoryFinishService;
use App\Services\CompetitionEntryLifecycleService;
use App\Services\CompetitionGroupQualificationService;
use App\Services\CompetitionPhaseService;
use App\Services\LtsAuthorizationSynchronizer;
use App\Services\MatchResultService;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpException;

function gkPhaseActor(): LtsUser
{
    app(LtsAuthorizationSynchronizer::class)->sync();
    $actor = LtsUser::factory()->create();
    $actor->roles()->attach(LtsRole::query()->where('key', 'superadmin')->value('id'));

    return $actor;
}

function gkPhaseService(): CompetitionPhaseService
{
    return app(CompetitionPhaseService::class);
}

/** @return list<array{?string, ?string}> */
function gkPhaseOpening(CompetitionBracket $bracket): array
{
    return CompetitionBracketTie::query()
        ->where('competition_bracket_id', $bracket->getKey())
        ->whereHas('round', fn ($query) => $query->where('sort_order', 1))
        ->with(['homeEntry', 'awayEntry'])
        ->orderBy('tie_number')->get()
        ->map(fn (CompetitionBracketTie $tie): array => [$tie->homeEntry?->display_name, $tie->awayEntry?->display_name])
        ->all();
}

/** @return array<string, string> */
function gkPhaseGroupMap(CompetitionCategory $category): array
{
    return CompetitionGroupEntry::query()
        ->whereHas('group', fn ($query) => $query->where('competition_category_id', $category->getKey()))
        ->pluck('competition_group_id', 'competition_entry_id')
        ->all();
}

/** @param list<CompetitionEntry> $ordered */
function gkPhaseSeeded(CompetitionCategory $category, array $ordered): CompetitionBracket
{
    CompetitionCategory::query()->whereKey($category->getKey())->update(['group_phase_closed_at' => now()]);

    return app(CompetitionBracketService::class)->generateSeeded(
        $category->refresh(),
        array_map(fn (CompetitionEntry $entry): string => (string) $entry->getKey(), $ordered),
        gkPhaseActor(),
        gkPhaseGroupMap($category),
    );
}

/** @return array{CompetitionCategory, array<string, CompetitionEntry>} */
function gkPhaseThreeGroups(): array
{
    return groupCupBuild([4, 4, 4], 8, ['A:3-4' => [3, 0], 'B:3-4' => [2, 0], 'C:3-4' => [1, 0]]);
}

test('closing the group phase builds a draft knockout from the groups', function (): void {
    [$category] = gkPhaseThreeGroups();

    $bracket = gkPhaseService()->closePhase($category, gkPhaseActor());

    expect($category->refresh()->isFirstPhaseClosed())->toBeTrue()
        ->and($bracket->status)->toBe(CompetitionBracketStatus::Generated)
        ->and(gkPhaseOpening($bracket))->toBe([['A1', 'B3'], ['A2', 'B2'], ['B1', 'C2'], ['C1', 'A3']])
        ->and($category->rounds()->where('name', 'Perebutan Juara 3')->exists())->toBeTrue();
});

test('the closing blockers follow the group rules', function (): void {
    [$unplayed] = groupCupBuild([3, 3], 4, played: false);
    [$short] = groupCupBuild([3, 3], 4);
    CompetitionCategory::query()->whereKey($short->getKey())->update(['knockout_qualifier_count' => 7]);
    [$uneven] = groupCupBuild([5, 3], 3);
    [$tied] = groupCupBuild([3, 3], 3);
    [$notRunning] = groupCupBuild([3, 3], 4);
    Competition::query()->whereKey($notRunning->competition_id)->update(['status' => CompetitionStatus::Registration->value]);

    expect(gkPhaseService()->closeBlocker($unplayed))->toBe('Masih ada 1 pertandingan yang belum punya hasil resmi.')
        ->and(gkPhaseService()->closeBlocker($short->refresh()))->toBe('Jumlah tim disetujui (6) kurang dari jumlah tim lolos (7).')
        ->and(gkPhaseService()->closeBlocker($uneven))->toStartWith('Ukuran grup berbeda lebih dari 1 tim')
        ->and(gkPhaseService()->closeBlocker($tied))->toBe('A2 (Grup A) dan B2 (Grup B) nilainya sama persis, padahal jatah peringkat 2 terbaik tinggal 1. Undi dulu, lalu klik "Putuskan urutan peringkat 2 terbaik".')
        ->and(gkPhaseService()->closeBlocker($notRunning->refresh()))->toBe('Kompetisi harus sudah berjalan untuk menutup fase grup.');
});

test('a tie at the best ranked line blocks closing until decided', function (): void {
    [$category, $entries] = groupCupBuild([3, 3], 3);
    $actor = gkPhaseActor();

    expect(fn () => gkPhaseService()->closePhase($category, $actor))->toThrow(ValidationException::class);

    app(CompetitionGroupQualificationService::class)->decideBestRanked($category, [(string) $entries['B2']->getKey(), (string) $entries['A2']->getKey()], $actor);
    $bracket = gkPhaseService()->closePhase($category->refresh(), $actor);

    expect(gkPhaseOpening($bracket))->toBe([['A1', null], ['B1', 'B2']]);
});

test('same group teams are separated in the first round', function (): void {
    [$category, $entries] = gkPhaseThreeGroups();
    $order = array_map(fn (string $name): CompetitionEntry => $entries[$name], ['A1', 'B1', 'C1', 'A2', 'B2', 'C2', 'A3', 'B3']);

    expect(gkPhaseOpening(gkPhaseSeeded($category, $order)))->toBe([['A1', 'B3'], ['A2', 'B2'], ['B1', 'C2'], ['C1', 'A3']]);
});

test('a clash that cannot be resolved is left for the organiser', function (): void {
    [$category, $entries] = groupCupBuild([3, 3], 4);
    $order = [$entries['A1'], $entries['A2'], $entries['A3'], $entries['B1']];

    expect(gkPhaseOpening(gkPhaseSeeded($category, $order)))->toBe([['A1', 'B1'], ['A2', 'A3']]);
});

test('byes are never moved while avoiding clashes', function (): void {
    [$category, $entries] = groupCupBuild([4, 4], 6);
    $order = [$entries['A1'], $entries['A2'], $entries['B1'], $entries['B2'], $entries['A3'], $entries['B3']];

    expect(gkPhaseOpening(gkPhaseSeeded($category, $order)))->toBe([['A1', null], ['B2', 'A3'], ['A2', null], ['B1', 'B3']]);
});

test('a bracket without group information keeps the plain seeding', function (): void {
    [$category, $entries] = gkPhaseThreeGroups();
    $order = array_map(fn (string $name): CompetitionEntry => $entries[$name], ['A1', 'B1', 'C1', 'A2', 'B2', 'C2', 'A3', 'B3']);
    CompetitionCategory::query()->whereKey($category->getKey())->update(['group_phase_closed_at' => now()]);

    $bracket = app(CompetitionBracketService::class)->generateSeeded(
        $category->refresh(),
        array_map(fn (CompetitionEntry $entry): string => (string) $entry->getKey(), $order),
        gkPhaseActor(),
    );

    expect(gkPhaseOpening($bracket))->toBe([['A1', 'B3'], ['A2', 'B2'], ['B1', 'A3'], ['C1', 'C2']]);
});

test('reopening the group phase removes the draft knockout', function (): void {
    [$category] = groupCupBuild([3, 3], 4);
    $actor = gkPhaseActor();
    gkPhaseService()->closePhase($category, $actor);

    gkPhaseService()->reopenPhase($category->refresh(), $actor);

    expect($category->refresh()->isFirstPhaseClosed())->toBeFalse()
        ->and($category->bracket()->exists())->toBeFalse()
        ->and($category->rounds()->count())->toBe(0)
        ->and($category->matches()->count())->toBe(6)
        ->and(gkPhaseOpening(gkPhaseService()->closePhase($category, $actor)))->toBe([['A1', 'B2'], ['B1', 'A2']]);
});

test('a locked bracket blocks reopening the group phase', function (): void {
    [$category] = groupCupBuild([3, 3], 4);
    $actor = gkPhaseActor();
    app(CompetitionBracketService::class)->lock(gkPhaseService()->closePhase($category, $actor), $actor);

    expect(fn () => gkPhaseService()->reopenPhase($category->refresh(), $actor))
        ->toThrow(ValidationException::class, 'Bagan knockout sudah dikunci. Buka kunci bagan dulu.');
});

test('reopening the group phase is refused once a knockout match was played', function (): void {
    [$category] = groupCupBuild([3, 3], 4);
    $actor = gkPhaseActor();
    gkPhaseService()->closePhase($category, $actor);
    $match = $category->matches()->whereNotNull('competition_bracket_tie_id')->firstOrFail();
    DB::table('matches')->where('id', $match->getKey())->update(['status' => CompetitionMatchStatus::Completed->value]);

    expect(fn () => gkPhaseService()->reopenPhase($category->refresh(), $actor))
        ->toThrow(ValidationException::class, 'Fase grup tidak bisa dibuka kembali karena pertandingan knockout sudah dimulai.');
});

test('the reopen guards name the group phase', function (): void {
    [$category] = groupCupBuild([3, 3], 4);
    $actor = gkPhaseActor();

    expect(fn () => gkPhaseService()->reopenPhase($category, $actor))
        ->toThrow(ValidationException::class, 'Fase grup ini belum ditutup.');

    gkPhaseService()->closePhase($category, $actor);
    Competition::query()->whereKey($category->competition_id)->update(['status' => CompetitionStatus::Completed->value]);

    expect(fn () => gkPhaseService()->reopenPhase($category->refresh(), $actor))
        ->toThrow(ValidationException::class, 'Kompetisi sudah selesai. Fase grup tidak bisa dibuka kembali.');
});

test('a group result cannot be reopened after the phase is closed', function (): void {
    [$category] = groupCupBuild([3, 3], 4);
    $actor = gkPhaseActor();
    $result = MatchResult::query()->firstOrFail();
    gkPhaseService()->closePhase($category, $actor);

    expect(fn () => app(MatchResultService::class)->reopen($result, 'Salah input', $actor))
        ->toThrow(ValidationException::class, 'Fase grup sudah ditutup. Buka kembali fase grup dulu untuk mengoreksi hasil.');
});

test('a team cannot be disqualified while the knockout is a draft', function (): void {
    [$category, $entries] = groupCupBuild([3, 3], 4);
    gkPhaseService()->closePhase($category, gkPhaseActor());

    expect(fn () => app(CompetitionEntryLifecycleService::class)->disqualify($entries['A1'], gkPhaseActor(), 'Pelanggaran'))
        ->toThrow(ValidationException::class, 'Bagan knockout masih draf. Buka kembali fase grup dulu sebelum mendiskualifikasi tim.');
});

test('only organisers can close or reopen the group phase', function (): void {
    [$category] = groupCupBuild([3, 3], 4);
    app(LtsAuthorizationSynchronizer::class)->sync();
    $viewer = LtsUser::factory()->create();

    expect(fn () => gkPhaseService()->closePhase($category, $viewer))->toThrow(HttpException::class);
});

test('a group knockout points to the knockout for its champion', function (): void {
    [$category] = groupCupBuild([3, 3], 4);
    $finish = app(CompetitionCategoryFinishService::class);

    expect($finish->leagueFinishBlocker($category))->toBe('Juara ditentukan lewat babak knockout. Tutup fase grup lalu mainkan knockout.')
        ->and($finish->manualFinishBlocker($category))->toBe('Juara ditentukan lewat babak knockout. Tutup fase grup lalu mainkan knockout.');
});

test('the group knockout champion finishes the age group', function (): void {
    [$category] = groupCupBuild([3, 3], 4);
    $actor = gkPhaseActor();
    app(CompetitionBracketService::class)->lock(gkPhaseService()->closePhase($category, $actor), $actor);
    $results = app(MatchResultService::class);

    for ($pass = 0; $pass < 6; $pass++) {
        $pending = CompetitionMatch::query()
            ->where('competition_category_id', $category->getKey())
            ->whereNotNull('competition_bracket_tie_id')
            ->where('status', CompetitionMatchStatus::Draft->value)
            ->whereNotNull('home_entry_id')->whereNotNull('away_entry_id')
            ->get();

        foreach ($pending as $match) {
            DB::table('matches')->where('id', $match->getKey())->update(['status' => CompetitionMatchStatus::AwaitingResult->value]);
            $draft = $results->saveDraft($match->refresh(), [
                'home_score' => 1,
                'away_score' => 0,
                'decision_method' => 'regular_time',
                'discrepancy_reason' => 'Sesuai berita acara.',
            ], $actor);
            $results->confirm($draft, $actor);
        }
    }

    $category->refresh();

    expect($category->isFinished())->toBeTrue()
        ->and($category->champion_entry_id)->not->toBeNull()
        ->and($category->runner_up_entry_id)->not->toBeNull()
        ->and($category->third_place_entry_id)->not->toBeNull();
});
