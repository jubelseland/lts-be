<?php

use App\Enums\CompetitionEntryStatus;
use App\Enums\CompetitionMatchStatus;
use App\Enums\CompetitionStatus;
use App\Filament\Lts\Resources\Matches\CompetitionMatches\Pages\CreateCompetitionMatch;
use App\Models\Competition;
use App\Models\CompetitionCategory;
use App\Models\CompetitionEntry;
use App\Models\CompetitionGroup;
use App\Models\CompetitionMatch;
use App\Models\CompetitionRound;
use App\Models\LtsPermission;
use App\Models\LtsRole;
use App\Models\LtsUser;
use App\Models\TournamentTeam;
use App\Models\Venue;
use App\Services\CompetitionEntryLifecycleService;
use App\Services\CompetitionGroupService;
use App\Services\CompetitionMatchService;
use App\Services\CompetitionRoundService;
use App\Services\LtsAuthorizationSynchronizer;
use Filament\Facades\Filament;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;

test('match creation stores direct entries and initializes draft status', function (): void {
    $category = matchCategory();
    $home = matchApprovedEntry($category, 'Home');
    $away = matchApprovedEntry($category, 'Away');

    $match = app(CompetitionMatchService::class)->createDraft(
        $category,
        1,
        null,
        null,
        ['source_type' => 'direct', 'entry_id' => $home->getKey()],
        ['source_type' => 'direct', 'entry_id' => $away->getKey()],
        matchUser(),
    );

    expect($match)->toBeInstanceOf(CompetitionMatch::class)
        ->and($match->status)->toBe(CompetitionMatchStatus::Draft)
        ->and($match->homeEntry->is($home))->toBeTrue()
        ->and($match->competition_category_id)->toBe($category->getKey());
});

test('group matches require two approved entries assigned to that same group', function (): void {
    $category = matchCategory();
    $group = CompetitionGroup::factory()->for($category, 'category')->create();
    $otherGroup = CompetitionGroup::factory()->for($category, 'category')->create();
    $home = matchApprovedEntry($category, 'Home');
    $away = matchApprovedEntry($category, 'Away');
    $other = matchApprovedEntry($category, 'Other');
    $actor = matchUser();
    app(CompetitionGroupService::class)->assign($group, $home, null, $actor);
    app(CompetitionGroupService::class)->assign($group, $away, null, $actor);
    app(CompetitionGroupService::class)->assign($otherGroup, $other, null, $actor);
    $service = app(CompetitionMatchService::class);

    expect($service->createDraft(
        $category,
        1,
        $group,
        null,
        ['source_type' => 'direct', 'entry_id' => $home->getKey()],
        ['source_type' => 'direct', 'entry_id' => $away->getKey()],
        $actor,
    )->competition_group_id)->toBe($group->getKey());

    expect(fn () => $service->createDraft(
        $category,
        2,
        $group,
        null,
        ['source_type' => 'direct', 'entry_id' => $home->getKey()],
        ['source_type' => 'direct', 'entry_id' => $other->getKey()],
        $actor,
    ))->toThrow(ValidationException::class);
});

test('round source slots only accept an earlier same-category round match', function (): void {
    $category = matchCategory();
    $entryA = matchApprovedEntry($category, 'A');
    $entryB = matchApprovedEntry($category, 'B');
    $entryC = matchApprovedEntry($category, 'C');
    $entryD = matchApprovedEntry($category, 'D');
    $quarter = CompetitionRound::factory()->for($category, 'category')->create(['sort_order' => 1]);
    $semi = CompetitionRound::factory()->for($category, 'category')->create(['sort_order' => 2]);
    $service = app(CompetitionMatchService::class);
    $source = $service->createDraft(
        $category,
        1,
        null,
        $quarter,
        ['source_type' => 'direct', 'entry_id' => $entryA->getKey()],
        ['source_type' => 'direct', 'entry_id' => $entryB->getKey()],
        matchUser()
    );

    $dependent = $service->createDraft(
        $category,
        2,
        null,
        $semi,
        ['source_type' => 'winner', 'source_match_id' => $source->getKey()],
        ['source_type' => 'loser', 'source_match_id' => $source->getKey()],
        matchUser()
    );

    expect($dependent->homeSourceMatch->is($source))->toBeTrue()
        ->and($dependent->home_source_type->value)->toBe('winner')
        ->and(fn () => $service->createDraft(
            $category,
            3,
            null,
            $quarter,
            ['source_type' => 'winner', 'source_match_id' => $source->getKey()],
            ['source_type' => 'direct', 'entry_id' => $entryC->getKey()],
            matchUser()
        ))
        ->toThrow(ValidationException::class)
        ->and(fn () => $service->createDraft(
            $category,
            4,
            null,
            $semi,
            ['source_type' => 'winner', 'source_match_id' => $source->getKey()],
            ['source_type' => 'winner', 'source_match_id' => $source->getKey()],
            matchUser()
        ))
        ->toThrow(ValidationException::class);
});

test('match number is unique within its category and direct entries cannot be duplicated', function (): void {
    $competition = matchCompetition();
    $category = CompetitionCategory::factory()->for($competition)->create();
    $anotherCategory = CompetitionCategory::factory()->for($competition)->create();
    $home = matchApprovedEntry($category, 'Home');
    $away = matchApprovedEntry($category, 'Away');
    $other = matchApprovedEntry($anotherCategory, 'Other');
    $otherAway = matchApprovedEntry($anotherCategory, 'Other Away');
    $service = app(CompetitionMatchService::class);
    $service->createDraft(
        $category,
        1,
        null,
        null,
        ['source_type' => 'direct', 'entry_id' => $home->getKey()],
        ['source_type' => 'direct', 'entry_id' => $away->getKey()],
        matchUser()
    );

    expect(fn () => $service->createDraft(
        $category,
        1,
        null,
        null,
        ['source_type' => 'direct', 'entry_id' => $home->getKey()],
        ['source_type' => 'direct', 'entry_id' => $other->getKey()],
        matchUser()
    ))
        ->toThrow(ValidationException::class)
        ->and($service->createDraft(
            $anotherCategory,
            1,
            null,
            null,
            ['source_type' => 'direct', 'entry_id' => $other->getKey()],
            ['source_type' => 'direct', 'entry_id' => $otherAway->getKey()],
            matchUser()
        ))
        ->toBeInstanceOf(CompetitionMatch::class);
});

test('direct slots reject unapproved and cross-category entries', function (): void {
    $category = matchCategory();
    $anotherCategory = CompetitionCategory::factory()->for($category->competition)->create();
    $home = matchApprovedEntry($category, 'Home');
    $draft = CompetitionEntry::factory()->for($category, 'category')->create();
    $outside = matchApprovedEntry($anotherCategory, 'Outside');
    $service = app(CompetitionMatchService::class);

    expect(fn () => $service->createDraft(
        $category,
        1,
        null,
        null,
        ['source_type' => 'direct', 'entry_id' => $home->getKey()],
        ['source_type' => 'direct', 'entry_id' => $draft->getKey()],
        matchUser()
    ))
        ->toThrow(ValidationException::class)
        ->and(fn () => $service->createDraft(
            $category,
            2,
            null,
            null,
            ['source_type' => 'direct', 'entry_id' => $home->getKey()],
            ['source_type' => 'direct', 'entry_id' => $outside->getKey()],
            matchUser()
        ))
        ->toThrow(ValidationException::class);
});

test('scheduling requires kickoff and active venue while postponement requires a reason', function (): void {
    $category = matchCategory();
    $home = matchApprovedEntry($category, 'Home');
    $away = matchApprovedEntry($category, 'Away');
    $service = app(CompetitionMatchService::class);
    $match = $service->createDraft(
        $category,
        1,
        null,
        null,
        ['source_type' => 'direct', 'entry_id' => $home->getKey()],
        ['source_type' => 'direct', 'entry_id' => $away->getKey()],
        matchUser()
    );
    $inactiveVenue = Venue::factory()->create(['is_active' => false]);

    expect(fn () => $service->schedule($match, null, null, null, matchUser()))
        ->toThrow(ValidationException::class)
        ->and(fn () => $service->schedule($match, now()->addDay(), $inactiveVenue, null, matchUser()))
        ->toThrow(ValidationException::class);

    $activeVenue = Venue::factory()->create();
    $scheduled = $service->schedule($match, now()->addDay(), $activeVenue, null, matchUser());
    expect($scheduled->status)->toBe(CompetitionMatchStatus::Scheduled)
        ->and(fn () => $service->postpone($scheduled, '', matchUser()))
        ->toThrow(ValidationException::class);

    $activeVenue->update(['is_active' => false]);
    expect($scheduled->fresh()->venue_id)->toBe($activeVenue->getKey());

    $rescheduled = $service->reschedule($scheduled, now()->addDays(2), null, 2, matchUser());
    expect($rescheduled->status)->toBe(CompetitionMatchStatus::Scheduled)
        ->and($rescheduled->matchday)->toBe(2);
});

test('a referenced approved entry cannot be withdrawn until active matches are cancelled', function (): void {
    $category = matchCategory();
    $home = matchApprovedEntry($category, 'Home');
    $away = matchApprovedEntry($category, 'Away');
    $actor = matchUser();
    $match = app(CompetitionMatchService::class)->createDraft(
        $category,
        1,
        null,
        null,
        ['source_type' => 'direct', 'entry_id' => $home->getKey()],
        ['source_type' => 'direct', 'entry_id' => $away->getKey()],
        $actor
    );
    $entries = app(CompetitionEntryLifecycleService::class);

    expect(fn () => $entries->withdraw($home, $actor, 'Withdraw'))
        ->toThrow(ValidationException::class);

    $matches = app(CompetitionMatchService::class);
    $cancelled = $matches->cancel($match, 'Match cancelled', $actor);

    expect($entries->withdraw($home, $actor, 'Withdraw')->status)->toBe(CompetitionEntryStatus::Withdrawn);
    expect(fn () => $matches->postpone($cancelled, 'Too late', $actor))->toThrow(ValidationException::class);
});

test('status transitions and scheduled participant structure cannot be changed directly', function (): void {
    $category = matchCategory();
    $home = matchApprovedEntry($category, 'Home');
    $away = matchApprovedEntry($category, 'Away');
    $actor = matchUser();
    $match = app(CompetitionMatchService::class)->createDraft(
        $category,
        1,
        null,
        null,
        ['source_type' => 'direct', 'entry_id' => $home->getKey()],
        ['source_type' => 'direct', 'entry_id' => $away->getKey()],
        $actor
    );

    expect(fn () => $match->forceFill(['status' => CompetitionMatchStatus::Scheduled])->save())
        ->toThrow(ValidationException::class);

    $scheduled = app(CompetitionMatchService::class)->schedule($match, now()->addDay(), null, null, $actor);
    expect(fn () => $scheduled->forceFill(['home_entry_id' => $away->getKey()])->save())
        ->toThrow(ValidationException::class);
});

test('source match cannot be cancelled or deleted while a non-cancelled dependent exists', function (): void {
    $category = matchCategory();
    $entries = [
        matchApprovedEntry($category, 'A'), matchApprovedEntry($category, 'B'),
        matchApprovedEntry($category, 'C'),
    ];
    $quarter = CompetitionRound::factory()->for($category, 'category')->create(['sort_order' => 1]);
    $semi = CompetitionRound::factory()->for($category, 'category')->create(['sort_order' => 2]);
    $actor = matchUser();
    $service = app(CompetitionMatchService::class);
    $source = $service->createDraft(
        $category,
        1,
        null,
        $quarter,
        ['source_type' => 'direct', 'entry_id' => $entries[0]->getKey()],
        ['source_type' => 'direct', 'entry_id' => $entries[1]->getKey()],
        $actor
    );
    $service->createDraft(
        $category,
        2,
        null,
        $semi,
        ['source_type' => 'winner', 'source_match_id' => $source->getKey()],
        ['source_type' => 'direct', 'entry_id' => $entries[2]->getKey()],
        $actor
    );

    expect(fn () => $service->cancel($source, 'Cancelled', $actor))
        ->toThrow(ValidationException::class)
        ->and(fn () => $service->deleteDraft($source, $actor))
        ->toThrow(ValidationException::class);
});

test('round order cannot be changed in a way that invalidates match source slots', function (): void {
    $category = matchCategory();
    $entries = [matchApprovedEntry($category, 'A'), matchApprovedEntry($category, 'B'), matchApprovedEntry($category, 'C')];
    $quarter = CompetitionRound::factory()->for($category, 'category')->create(['sort_order' => 1]);
    $semi = CompetitionRound::factory()->for($category, 'category')->create(['sort_order' => 2]);
    $actor = matchUser();
    $matchService = app(CompetitionMatchService::class);
    $source = $matchService->createDraft(
        $category,
        1,
        null,
        $quarter,
        ['source_type' => 'direct', 'entry_id' => $entries[0]->getKey()],
        ['source_type' => 'direct', 'entry_id' => $entries[1]->getKey()],
        $actor
    );
    $matchService->createDraft(
        $category,
        2,
        null,
        $semi,
        ['source_type' => 'winner', 'source_match_id' => $source->getKey()],
        ['source_type' => 'direct', 'entry_id' => $entries[2]->getKey()],
        $actor
    );

    expect(fn () => app(CompetitionRoundService::class)->update(
        $quarter,
        $category,
        'Quarter Final',
        null,
        $quarter->kind,
        3,
        null,
        $actor,
    ))->toThrow(ValidationException::class);
});

test('matches are visible and manageable only in the LTS panel according to permissions', function (): void {
    $matchOperator = roleUser('match-operator');
    $this->actingAs($matchOperator, 'lts')->get('/lts/matches')->assertOk();
    $this->actingAs($matchOperator, 'lts')->get('/lts/matches/create')->assertOk();
    $this->actingAs($matchOperator, 'lts')->get('/platform/matches')->assertNotFound();
    $this->actingAs($matchOperator, 'lts')->get('/app/matches')->assertNotFound();

});

test('content and finance roles cannot view LTS matches', function (string $roleKey): void {
    $user = roleUser($roleKey);

    $this->actingAs($user, 'lts')->get('/lts/matches')->assertForbidden();
})->with(['content-admin', 'finance-admin']);

test('matches.view grants read-only access and denies creation', function (): void {
    $viewer = matchUserWithPermission('matches.view');

    $this->actingAs($viewer, 'lts')->get('/lts/matches')->assertOk();
    $this->actingAs($viewer, 'lts')->get('/lts/matches/create')->assertForbidden();
});

test('matches.manage permits LTS match creation', function (): void {
    $manager = matchUser();

    $this->actingAs($manager, 'lts')->get('/lts/matches/create')->assertOk();
});

test('Competition Admin and Super Admin role bundles can create matches', function (string $roleKey): void {
    $user = roleUser($roleKey);

    $this->actingAs($user, 'lts')->get('/lts/matches/create')->assertOk();
})->with(['competition-admin', 'superadmin']);

test('LTS match form creates a match through the application service', function (): void {
    $manager = matchUser();
    $category = matchCategory();
    $home = matchApprovedEntry($category, 'North Home');
    $away = matchApprovedEntry($category, 'South Away');
    $this->actingAs($manager, 'lts');
    Filament::setCurrentPanel(Filament::getPanel('lts'));

    Livewire::test(CreateCompetitionMatch::class)
        ->fillForm([
            'competition_id' => $category->competition_id,
            'competition_category_id' => $category->getKey(),
            'context_type' => 'standalone',
            'match_number' => 17,
            'home_source_type' => 'direct',
            'home_entry_id' => $home->getKey(),
            'away_source_type' => 'direct',
            'away_entry_id' => $away->getKey(),
        ])
        ->call('create')
        ->assertHasNoFormErrors();

    expect(CompetitionMatch::query()->where('competition_category_id', $category->getKey())->where('match_number', 17)->exists())->toBeTrue();

    $this->get('/lts/matches')->assertOk()->assertSee('North Home')->assertSee('South Away');
});

test('unresolved bracket sources have a readable match label in the table', function (): void {
    $manager = matchUser();
    $category = matchCategory();
    $entries = [matchApprovedEntry($category, 'Quarter Home'), matchApprovedEntry($category, 'Quarter Away'), matchApprovedEntry($category, 'Semi Away')];
    $quarter = CompetitionRound::factory()->for($category, 'category')->create(['name' => 'Quarter Final', 'sort_order' => 1]);
    $semi = CompetitionRound::factory()->for($category, 'category')->create(['name' => 'Semi Final', 'sort_order' => 2]);
    $service = app(CompetitionMatchService::class);
    $source = $service->createDraft(
        $category,
        12,
        null,
        $quarter,
        ['source_type' => 'direct', 'entry_id' => $entries[0]->getKey()],
        ['source_type' => 'direct', 'entry_id' => $entries[1]->getKey()],
        $manager
    );
    $service->createDraft(
        $category,
        13,
        null,
        $semi,
        ['source_type' => 'winner', 'source_match_id' => $source->getKey()],
        ['source_type' => 'direct', 'entry_id' => $entries[2]->getKey()],
        $manager
    );
    $this->actingAs($manager, 'lts');

    $this->get('/lts/matches')->assertOk()->assertSee('Pemenang')->assertSee('Pertandingan #12');
});

function matchCompetition(): Competition
{
    $competition = Competition::factory()->create();
    DB::table('competitions')->where('id', $competition->getKey())->update(['status' => CompetitionStatus::Registration->value]);

    return $competition->refresh();
}

function matchCategory(): CompetitionCategory
{
    return CompetitionCategory::factory()->for(matchCompetition())->create();
}

function matchApprovedEntry(CompetitionCategory $category, string $name): CompetitionEntry
{
    $entry = CompetitionEntry::factory()->create(['competition_category_id' => $category->getKey(), 'display_name' => $name]);
    DB::table('competition_entries')->where('id', $entry->getKey())->update(['status' => CompetitionEntryStatus::Approved->value]);
    TournamentTeam::query()->whereKey($entry->tournament_team_id)->update(['name' => $name]);

    return $entry->refresh();
}

function matchUser(): LtsUser
{
    return matchUserWithPermission('matches.manage', 'competitions.manage');
}

function matchUserWithPermission(string ...$permissions): LtsUser
{
    app(LtsAuthorizationSynchronizer::class)->sync();
    $user = LtsUser::factory()->create();
    $role = LtsRole::factory()->create();
    $role->permissions()->attach(LtsPermission::query()->whereIn('key', $permissions)->pluck('lts_permissions.id')->all());
    $user->roles()->attach($role->getKey());

    return $user;
}

function roleUser(string $roleKey): LtsUser
{
    app(LtsAuthorizationSynchronizer::class)->sync();
    $user = LtsUser::factory()->create();
    $user->roles()->attach(LtsRole::query()->where('key', $roleKey)->firstOrFail()->getKey());

    return $user;
}
