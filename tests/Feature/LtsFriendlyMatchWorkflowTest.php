<?php

use App\Enums\CompetitionEntryStatus;
use App\Enums\CompetitionMatchSlotSource;
use App\Enums\CompetitionStatus;
use App\Enums\CompetitionType;
use App\Filament\Lts\Pages\FriendlyMatches;
use App\Models\Competition;
use App\Models\CompetitionCategory;
use App\Models\CompetitionEntry;
use App\Models\CompetitionMatch;
use App\Models\LtsPermission;
use App\Models\LtsRole;
use App\Models\LtsUser;
use App\Services\CompetitionEntryLifecycleService;
use App\Services\CompetitionMatchService;
use App\Services\FriendlyMatchService;
use App\Services\LtsAuthorizationSynchronizer;
use App\Services\StandingsService;
use Filament\Actions\Testing\TestAction;
use Filament\Facades\Filament;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;

test('friendly quick workflow creates a canonical standalone direct match', function (): void {
    [$competition, $category, $home, $away, $actor] = task20FriendlyContext();

    $match = app(FriendlyMatchService::class)->create(
        $competition,
        $category,
        $home,
        $away,
        1,
        $actor,
        '2026-11-01 10:00:00',
    );

    expect($match)->toBeInstanceOf(CompetitionMatch::class)
        ->and($match->competition_group_id)->toBeNull()
        ->and($match->competition_round_id)->toBeNull()
        ->and($match->home_source_type)->toBe(CompetitionMatchSlotSource::Direct)
        ->and($match->away_source_type)->toBe(CompetitionMatchSlotSource::Direct)
        ->and($match->home_entry_id)->toBe($home->getKey())
        ->and($match->away_entry_id)->toBe($away->getKey())
        ->and(CompetitionMatch::query()->count())->toBe(1)
        ->and(DB::getSchemaBuilder()->hasTable('friendly_matches'))->toBeFalse();
});

test('friendly quick workflow rejects non-friendly competitions and non-approved entries', function (): void {
    [$competition, $category, $home, $away, $actor] = task20FriendlyContext(CompetitionType::League);

    expect(fn () => app(FriendlyMatchService::class)->create($competition, $category, $home, $away, 1, $actor))
        ->toThrow(ValidationException::class);

    [$competition, $category, $home, $away, $actor] = task20FriendlyContext();
    $pending = competitionEntryDraft($competition, $category, 'Pending');

    expect($pending->status)->not->toBe(CompetitionEntryStatus::Approved)
        ->and(fn () => app(FriendlyMatchService::class)->create($competition, $category, $home, $pending, 1, $actor))
        ->toThrow(ValidationException::class);
});

test('friendly quick workflow rejects category mismatch and identical entries', function (): void {
    [$competition, $category, $home, $away, $actor] = task20FriendlyContext();
    $anotherCategory = CompetitionCategory::factory()->for($competition)->create();
    $foreignEntry = task20ApprovedEntry($anotherCategory, 'Foreign Category', $actor);
    $service = app(FriendlyMatchService::class);

    expect(fn () => $service->create($competition, $category, $home, $foreignEntry, 1, $actor))
        ->toThrow(ValidationException::class)
        ->and(fn () => $service->create($competition, $category, $home, $home, 1, $actor))
        ->toThrow(ValidationException::class);
});

test('friendly match service requires matches.manage for direct calls', function (): void {
    [$competition, $category, $home, $away] = task20FriendlyContext();
    $viewer = task20UserWithPermissions('matches.view');

    expect(fn () => app(FriendlyMatchService::class)->create($competition, $category, $home, $away, 1, $viewer))
        ->toThrow(AuthorizationException::class);
});

test('friendly matches use the canonical match scheduling flow and skip league standings', function (): void {
    [$competition, $category, $home, $away, $actor] = task20FriendlyContext();
    $match = app(FriendlyMatchService::class)->create($competition, $category, $home, $away, 1, $actor);

    $scheduled = app(CompetitionMatchService::class)->schedule($match, '2026-11-01 10:00:00', null, null, $actor);
    app(StandingsService::class)->rebuildForMatch($scheduled);

    expect($scheduled->status->value)->toBe('scheduled')
        ->and(DB::table('competition_standings')->where('competition_category_id', $category->getKey())->exists())->toBeFalse();
});

test('friendly competition is shown in public competitions and matches without a standings tab', function (): void {
    [$competition, $category, $home, $away, $actor] = task20FriendlyContext();
    $match = app(FriendlyMatchService::class)->create($competition, $category, $home, $away, 1, $actor);
    app(CompetitionMatchService::class)->schedule($match, '2026-11-01 10:00:00', null, null, $actor);

    $this->get('/competitions/' . $competition->slug)->assertOk()->assertSee('Persahabatan')->assertDontSee('Klasemen');
    $this->get('/matches')->assertOk()->assertSee($home->display_name)->assertSee($away->display_name);
    $this->get('/competitions/' . $competition->slug . '/standings')->assertNotFound();
});

test('friendly match page is available only to LTS match viewers and supports quick creation', function (): void {
    [$competition, $category, $home, $away, $actor] = task20FriendlyContext();
    $this->actingAs($actor, 'lts')->get('/lts/friendly-matches')->assertOk();

    Filament::setCurrentPanel(Filament::getPanel('lts'));
    Livewire::actingAs($actor, 'lts')
        ->test(FriendlyMatches::class)
        ->assertTableColumnExists('home_participant')
        ->assertTableColumnExists('away_participant');

    $this->actingAs($actor, 'lts')->get('/platform/friendly-matches')->assertNotFound();
    $this->actingAs($actor, 'lts')->get('/app/friendly-matches')->assertNotFound();
});

test('friendly match page grants read-only access to matches.view users', function (): void {
    $viewer = task20UserWithPermissions('matches.view');

    $this->actingAs($viewer, 'lts')->get('/lts/friendly-matches')->assertOk();
});

test('friendly match page denies LTS users without match permissions', function (): void {
    $unauthorized = task20UserWithPermissions('players.view');

    $this->actingAs($unauthorized, 'lts')->get('/lts/friendly-matches')->assertForbidden();
});

test('a friendly match the service refuses is explained instead of doing nothing', function (): void {
    [$competition, $category, $home, $away, $actor] = task20FriendlyContext();
    $this->mock(FriendlyMatchService::class)->shouldReceive('create')->once()
        ->andThrow(ValidationException::withMessages(['participants' => 'Kedua peserta harus merupakan pendaftaran yang disetujui pada kategori terpilih.']));

    Filament::setCurrentPanel(Filament::getPanel('lts'));
    Livewire::actingAs($actor, 'lts')
        ->test(FriendlyMatches::class)
        ->callAction(TestAction::make('createFriendlyMatch')->table(), [
            'competition_id' => $competition->getKey(),
            'competition_category_id' => $category->getKey(),
            'home_entry_id' => $home->getKey(),
            'away_entry_id' => $away->getKey(),
            'match_number' => 1,
        ])
        ->assertNotified('Laga persahabatan belum dapat dibuat');

    expect(CompetitionMatch::query()->count())->toBe(0);
});

/** @return array{Competition, CompetitionCategory, CompetitionEntry, CompetitionEntry, LtsUser} */
function task20FriendlyContext(CompetitionType $type = CompetitionType::Friendly): array
{
    $actor = task20UserWithPermissions('matches.manage', 'entries.manage', 'competitions.manage');
    $competition = Competition::factory()->create(['type' => $type]);
    DB::table('competitions')->where('id', $competition->getKey())->update(['status' => CompetitionStatus::Registration->value]);
    $competition->refresh();
    $category = CompetitionCategory::factory()->for($competition)->create();

    return [
        $competition,
        $category,
        task20ApprovedEntry($category, 'Home Team', $actor),
        task20ApprovedEntry($category, 'Away Team', $actor),
        $actor,
    ];
}

function task20ApprovedEntry(CompetitionCategory $category, string $name, LtsUser $actor): CompetitionEntry
{
    $lifecycle = app(CompetitionEntryLifecycleService::class);
    $entry = competitionEntryDraft($category->competition, $category, $name);
    $lifecycle->submit($entry);
    $lifecycle->startReview($entry);

    return $lifecycle->approve($entry, $actor);
}

function task20UserWithPermissions(string ...$permissions): LtsUser
{
    app(LtsAuthorizationSynchronizer::class)->sync();
    $user = LtsUser::factory()->create();
    $role = LtsRole::factory()->create();
    $role->permissions()->attach(LtsPermission::query()->whereIn('key', $permissions)->pluck('id')->all());
    $user->roles()->attach($role->getKey());

    return $user;
}
