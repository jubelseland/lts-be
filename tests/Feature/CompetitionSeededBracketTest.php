<?php

use App\Enums\CompetitionBracketStatus;
use App\Enums\CompetitionEntryStatus;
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
use App\Models\CompetitionTemplate;
use App\Models\LtsRole;
use App\Models\LtsUser;
use App\Models\Tenant;
use App\Models\TournamentTeam;
use App\Services\CompetitionBracketService;
use App\Services\LtsAuthorizationSynchronizer;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpException;

function seededActor(): LtsUser
{
    app(LtsAuthorizationSynchronizer::class)->sync();
    $actor = LtsUser::factory()->create();
    $actor->roles()->attach(LtsRole::query()->where('key', 'superadmin')->value('id'));

    return $actor;
}

/** @return array{CompetitionCategory, list<CompetitionEntry>} */
function seededCategory(int $teams, int $qualifiers, bool $closed = true, bool $thirdPlace = true, CompetitionTemplateFormat $playoffFormat = CompetitionTemplateFormat::SingleMatch, CompetitionStatus $status = CompetitionStatus::Active): array
{
    $competition = Competition::factory()->create(['type' => CompetitionType::League]);
    $category = CompetitionCategory::factory()->for($competition)->create([
        'competition_age_group_id' => CompetitionAgeGroup::query()->firstOrCreate(['age' => 12], ['name' => 'U12', 'is_active' => true])->getKey(),
        'competition_template_id' => CompetitionTemplate::factory()->create(['format' => CompetitionTemplateFormat::LeagueSingleRound, 'is_active' => true])->getKey(),
        'knockout_qualifier_count' => $qualifiers,
        'phase_template_id' => CompetitionTemplate::factory()->create(['format' => $playoffFormat, 'is_active' => true])->getKey(),
        'has_third_place_match' => $thirdPlace,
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

    Competition::query()->whereKey($competition->getKey())->update(['status' => $status->value]);
    if ($closed) {
        CompetitionCategory::query()->whereKey($category->getKey())->update(['group_phase_closed_at' => now()]);
    }

    return [$category->refresh(), $entries];
}

/** @param list<CompetitionEntry> $entries */
function seededOrder(array $entries, int $count): array
{
    return array_map(fn (CompetitionEntry $entry): string => (string) $entry->getKey(), array_slice($entries, 0, $count));
}

/** @return list<array{?string, ?string}> */
function seededOpening(CompetitionBracket $bracket): array
{
    return CompetitionBracketTie::query()
        ->where('competition_bracket_id', $bracket->getKey())
        ->whereHas('round', fn ($query) => $query->where('sort_order', 1))
        ->with(['homeEntry', 'awayEntry'])
        ->orderBy('tie_number')->get()
        ->map(fn (CompetitionBracketTie $tie): array => [$tie->homeEntry?->display_name, $tie->awayEntry?->display_name])
        ->all();
}

function seededGenerate(CompetitionCategory $category, array $entries, int $count): CompetitionBracket
{
    return app(CompetitionBracketService::class)->generateSeeded($category, seededOrder($entries, $count), seededActor());
}

test('eight qualifiers meet in the standard seeded order', function (): void {
    [$category, $entries] = seededCategory(8, 8);

    $bracket = seededGenerate($category, $entries, 8);

    expect($bracket->status)->toBe(CompetitionBracketStatus::Generated)
        ->and(seededOpening($bracket))->toBe([['A', 'H'], ['D', 'E'], ['B', 'G'], ['C', 'F']]);
});

test('six qualifiers give the top two seeds a bye', function (): void {
    [$category, $entries] = seededCategory(6, 6);

    $bracket = seededGenerate($category, $entries, 6);
    $ties = CompetitionBracketTie::query()->where('competition_bracket_id', $bracket->getKey())
        ->whereHas('round', fn ($query) => $query->where('sort_order', 1))->orderBy('tie_number')->get();

    expect(seededOpening($bracket))->toBe([['A', null], ['D', 'E'], ['B', null], ['C', 'F']])
        ->and($ties[0]->away_bye)->toBeTrue()
        ->and($ties[0]->winner_entry_id)->toBe($entries[0]->getKey())
        ->and($ties[1]->matches()->count())->toBe(1)
        ->and($ties[0]->matches()->count())->toBe(0)
        ->and($ties[2]->winner_entry_id)->toBe($entries[1]->getKey());
});

test('seeds one and two sit in opposite halves of the bracket', function (): void {
    [$category, $entries] = seededCategory(8, 8);

    $bracket = seededGenerate($category, $entries, 8);
    $semifinals = CompetitionBracketTie::query()->where('competition_bracket_id', $bracket->getKey())
        ->whereHas('round', fn ($query) => $query->where('name', 'Semifinal'))->with(['homeSourceTie', 'awaySourceTie'])->orderBy('tie_number')->get();

    $topHalf = $semifinals[0]->homeSourceTie->home_entry_id;
    $bottomHalf = $semifinals[1]->homeSourceTie->home_entry_id;

    expect($topHalf)->toBe($entries[0]->getKey())
        ->and($bottomHalf)->toBe($entries[1]->getKey());
});

test('two qualifiers make a single final', function (): void {
    [$category, $entries] = seededCategory(4, 2);

    $bracket = seededGenerate($category, $entries, 2);

    expect($bracket->ties()->count())->toBe(1)
        ->and($category->rounds()->count())->toBe(1)
        ->and($category->rounds()->first()->name)->toBe('Final');
});

test('four qualifiers get a third place round', function (): void {
    [$category, $entries] = seededCategory(6, 4);

    seededGenerate($category, $entries, 4);

    expect($category->rounds()->where('kind', CompetitionRoundKind::Placement->value)->count())->toBe(1);

    [$withoutThird, $others] = seededCategory(6, 4, thirdPlace: false);
    seededGenerate($withoutThird, $others, 4);

    expect($withoutThird->rounds()->where('kind', CompetitionRoundKind::Placement->value)->count())->toBe(0);
});

test('the playoff bracket uses the phase template', function (): void {
    [$category, $entries] = seededCategory(4, 4, playoffFormat: CompetitionTemplateFormat::HomeAway);

    $bracket = seededGenerate($category, $entries, 4);
    $semifinal = $bracket->ties()->whereHas('round', fn ($query) => $query->where('name', 'Semifinal'))->firstOrFail();
    $final = $bracket->ties()->whereHas('round', fn ($query) => $query->where('name', 'Final'))->firstOrFail();

    expect($bracket->competition_template_id)->toBe($category->phase_template_id)
        ->and($semifinal->matches()->count())->toBe(2)
        ->and($final->matches()->count())->toBe(0);
});

test('a seeded bracket needs a closed first phase and a running competition', function (): void {
    [$open, $openEntries] = seededCategory(4, 4, closed: false);
    [$registration, $registrationEntries] = seededCategory(4, 4, status: CompetitionStatus::Registration);

    expect(fn () => seededGenerate($open, $openEntries, 4))
        ->toThrow(ValidationException::class, 'Tutup fase liga sebelum membuat bagan playoff.')
        ->and(fn () => seededGenerate($registration, $registrationEntries, 4))
        ->toThrow(ValidationException::class, 'Bagan playoff dibuat saat kompetisi berjalan.');
});

test('a seeded bracket rejects an invalid team list', function (): void {
    [$category, $entries] = seededCategory(4, 4);
    [, $foreignEntries] = seededCategory(4, 4);
    $service = app(CompetitionBracketService::class);
    $actor = seededActor();
    $ids = seededOrder($entries, 4);

    expect(fn () => $service->generateSeeded($category, [$ids[0], $ids[0], $ids[1], $ids[2]], $actor))
        ->toThrow(ValidationException::class, 'Daftar tim playoff tidak valid.')
        ->and(fn () => $service->generateSeeded($category, [$ids[0]], $actor))
        ->toThrow(ValidationException::class, 'Daftar tim playoff tidak valid.')
        ->and(fn () => $service->generateSeeded($category, [$ids[0], $ids[1], $ids[2], (string) $foreignEntries[0]->getKey()], $actor))
        ->toThrow(ValidationException::class, 'Daftar tim playoff tidak valid.');
});

test('a pure cup and a league plus playoff each use their own generator', function (): void {
    [$category] = seededCategory(4, 4);
    $service = app(CompetitionBracketService::class);

    expect(fn () => $service->generate($category, seededActor()))
        ->toThrow(ValidationException::class, 'Bagan playoff dibuat otomatis saat fase liga ditutup.');

    $cup = Competition::factory()->create(['type' => CompetitionType::Tournament]);
    $cupCategory = CompetitionCategory::factory()->for($cup)->create();

    expect(fn () => $service->generateSeeded($cupCategory, ['a', 'b'], seededActor()))
        ->toThrow(ValidationException::class, 'Bagan otomatis dari fase pertama hanya untuk format dua fase (Liga lalu playoff atau Fase grup lalu knockout).');
});

test('only organisers can build a seeded bracket', function (): void {
    [$category, $entries] = seededCategory(4, 4);
    $viewer = LtsUser::factory()->create();

    expect(fn () => app(CompetitionBracketService::class)->generateSeeded($category, seededOrder($entries, 4), $viewer))
        ->toThrow(HttpException::class);
});

test('a playoff bracket can be reordered using only its own teams', function (): void {
    [$category, $entries] = seededCategory(8, 4);
    $bracket = seededGenerate($category, $entries, 4);
    $service = app(CompetitionBracketService::class);
    $actor = seededActor();
    $ids = seededOrder($entries, 4);

    $service->reorder($bracket, [$ids[1], $ids[0], $ids[2], $ids[3]], $actor);

    expect(seededOpening($bracket->refresh()))->toBe([['B', 'A'], ['C', 'D']]);

    $outsider = (string) $entries[5]->getKey();

    expect(fn () => $service->reorder($bracket, [$ids[1], $ids[0], $ids[2], $outsider], $actor))
        ->toThrow(ValidationException::class, 'Setiap tim yang disetujui harus muncul tepat satu kali di bagan.');
});

test('a locked playoff bracket plays its matches like a cup', function (): void {
    [$category, $entries] = seededCategory(4, 4);
    $bracket = seededGenerate($category, $entries, 4);

    $locked = app(CompetitionBracketService::class)->lock($bracket, seededActor());

    expect($locked->status)->toBe(CompetitionBracketStatus::Locked)
        ->and(CompetitionMatch::query()->where('competition_category_id', $category->getKey())->count())->toBe(2);
});
