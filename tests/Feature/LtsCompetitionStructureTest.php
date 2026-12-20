<?php

use App\Enums\CompetitionEntryStatus;
use App\Enums\CompetitionRoundKind;
use App\Enums\CompetitionStatus;
use App\Models\Competition;
use App\Models\CompetitionCategory;
use App\Models\CompetitionEntry;
use App\Models\CompetitionGroup;
use App\Models\CompetitionGroupEntry;
use App\Models\LtsPermission;
use App\Models\LtsRole;
use App\Models\LtsUser;
use App\Services\CompetitionEntryLifecycleService;
use App\Services\CompetitionGroupService;
use App\Services\CompetitionLifecycleService;
use App\Services\CompetitionRoundService;
use App\Services\LtsAuthorizationSynchronizer;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpException;

test('approved entries can be assigned once to a category group which has no capacity limit', function (): void {
    $competition = structureCompetition(CompetitionStatus::Registration);
    $category = CompetitionCategory::factory()->for($competition)->create();
    $actor = structureUser('competitions.manage');
    $groups = app(CompetitionGroupService::class);
    $group = $groups->create($category, 'Group A', 1, 1, $actor);
    $entry = structureApprovedEntry($category, 'North A');

    $assignment = $groups->assign($group, $entry, 1, $actor);
    $second = $groups->assign($group, structureApprovedEntry($category, 'North B'), null, $actor);

    expect($assignment->entry->is($entry))->toBeTrue()
        ->and($assignment->seed_number)->toBe(1)
        ->and($group->fresh()->max_entries)->toBeNull()
        ->and($second->competition_group_id)->toBe($group->getKey())
        ->and(fn () => $groups->assign($group, $entry, null, $actor))
        ->toThrow(ValidationException::class);
});

test('group assignment rejects unapproved entries, cross-category entries, and duplicate seeds', function (): void {
    $competition = structureCompetition(CompetitionStatus::Registration);
    $category = CompetitionCategory::factory()->for($competition)->create();
    $otherCategory = CompetitionCategory::factory()->for($competition)->create();
    $actor = structureUser('competitions.manage');
    $groups = app(CompetitionGroupService::class);
    $group = $groups->create($category, 'Group A', null, 1, $actor);
    $otherGroup = $groups->create($category, 'Group B', null, 2, $actor);
    $draft = CompetitionEntry::factory()->for($category, 'category')->create();

    expect(fn () => $groups->assign($group, $draft, null, $actor))
        ->toThrow(ValidationException::class)
        ->and(fn () => $groups->assign($group, structureApprovedEntry($otherCategory, 'Other'), null, $actor))
        ->toThrow(ValidationException::class);

    $groups->assign($group, structureApprovedEntry($category, 'North A'), 2, $actor);

    expect(fn () => $groups->assign($group, structureApprovedEntry($category, 'North B'), 2, $actor))
        ->toThrow(ValidationException::class)
        ->and(fn () => $groups->assign($otherGroup, CompetitionEntry::query()->where('display_name', 'North A')->firstOrFail(), null, $actor))
        ->toThrow(ValidationException::class);
});

test('withdrawing an approved entry removes its group assignment atomically', function (): void {
    $competition = structureCompetition(CompetitionStatus::Registration);
    $category = CompetitionCategory::factory()->for($competition)->create();
    $actor = structureUser('competitions.manage');
    $entry = structureApprovedEntry($category, 'North A');
    $group = app(CompetitionGroupService::class)->create($category, 'Group A', null, 1, $actor);
    app(CompetitionGroupService::class)->assign($group, $entry, null, $actor);

    $withdrawn = app(CompetitionEntryLifecycleService::class)->withdraw($entry, $actor, 'Dibatalkan.');

    expect($withdrawn->status)->toBe(CompetitionEntryStatus::Withdrawn)
        ->and($withdrawn->groupAssignment()->exists())->toBeFalse();
});

test('activation requires assignments only for approved entries in categories that have groups', function (): void {
    $competition = structureCompetition(CompetitionStatus::Registration);
    $groupedCategory = CompetitionCategory::factory()->for($competition)->create();
    $ungroupedCategory = CompetitionCategory::factory()->for($competition)->create();
    $actor = structureUser('competitions.manage');
    $group = app(CompetitionGroupService::class)->create($groupedCategory, 'Group A', 8, 1, $actor);
    structureApprovedEntry($groupedCategory, 'Unassigned');
    structureApprovedEntry($ungroupedCategory, 'Unstructured');

    expect(fn () => app(CompetitionLifecycleService::class)->transition($competition, CompetitionStatus::Active))
        ->toThrow(ValidationException::class);

    $entry = CompetitionEntry::query()->where('competition_category_id', $groupedCategory->getKey())->firstOrFail();
    app(CompetitionGroupService::class)->assign($group, $entry, null, $actor);

    expect(app(CompetitionLifecycleService::class)->transition($competition, CompetitionStatus::Active)->status)
        ->toBe(CompetitionStatus::Active);
});

test('competition round definitions use defaults and freeze on activation', function (): void {
    $competition = structureCompetition(CompetitionStatus::Draft);
    $category = CompetitionCategory::factory()->for($competition)->create();
    $actor = structureUser('competitions.manage');
    $rounds = app(CompetitionRoundService::class);

    $round = $rounds->create($category, 'Quarter Final', 'QF', CompetitionRoundKind::Knockout, 1, 1, $actor);

    expect($round->code)->toBeNull()
        ->and($round->expected_participants)->toBeNull();

    $rounds->update($round, $category, 'Quarter Final', 'QF', CompetitionRoundKind::Knockout, 1, 8, $actor);
    app(CompetitionLifecycleService::class)->transition($competition, CompetitionStatus::Registration);
    app(CompetitionLifecycleService::class)->transition($competition, CompetitionStatus::Active);

    expect(fn () => $rounds->update($round, $category, 'Semi Final', 'SF', CompetitionRoundKind::Knockout, 2, 4, $actor))
        ->toThrow(ValidationException::class);
});

test('group and round uniqueness is normalized and groups remain unlimited', function (): void {
    $competition = structureCompetition(CompetitionStatus::Registration);
    $category = CompetitionCategory::factory()->for($competition)->create();
    $actor = structureUser('competitions.manage');
    $groups = app(CompetitionGroupService::class);
    $group = $groups->create($category, 'Group A', null, 1, $actor);
    $entry = structureApprovedEntry($category, 'North A');
    $groups->assign($group, $entry, null, $actor);
    $groups->assign($group, structureApprovedEntry($category, 'North B'), null, $actor);

    expect(fn () => $groups->create($category, '  group   a ', null, 2, $actor))
        ->toThrow(ValidationException::class)
        ->and($groups->update($group, 'Group A', 1, 1, $actor)->max_entries)
        ->toBeNull();

    $rounds = app(CompetitionRoundService::class);
    $rounds->create($category, 'Quarter Final', 'QF', CompetitionRoundKind::Knockout, 1, 8, $actor);

    expect(fn () => $rounds->create($category, ' quarter  final ', 'QF2', CompetitionRoundKind::Knockout, 2, null, $actor))
        ->toThrow(ValidationException::class);
});

test('direct competition activation also enforces group assignment readiness', function (): void {
    $competition = structureCompetition(CompetitionStatus::Registration);
    $category = CompetitionCategory::factory()->for($competition)->create();
    $actor = structureUser('competitions.manage');
    app(CompetitionGroupService::class)->create($category, 'Group A', null, 1, $actor);
    structureApprovedEntry($category, 'Unassigned');

    $competition->status = CompetitionStatus::Active;
    $competition->authorizeLifecycleTransition();

    expect(fn () => $competition->save())->toThrow(ValidationException::class);
});

test('competition view permission cannot mutate group structure through services', function (): void {
    $competition = structureCompetition(CompetitionStatus::Draft);
    $category = CompetitionCategory::factory()->for($competition)->create();
    $viewer = structureUser('competitions.view');

    expect(fn () => app(CompetitionGroupService::class)->create($category, 'Group A', null, 1, $viewer))
        ->toThrow(HttpException::class)
        ->and(fn () => app(CompetitionRoundService::class)->create($category, 'Final', null, CompetitionRoundKind::Knockout, 1, null, $viewer))
        ->toThrow(HttpException::class);
});

test('group assignment records cannot bypass the lifecycle service', function (): void {
    $competition = structureCompetition(CompetitionStatus::Registration);
    $category = CompetitionCategory::factory()->for($competition)->create();
    $actor = structureUser('competitions.manage');
    $group = app(CompetitionGroupService::class)->create($category, 'Group A', null, 1, $actor);
    $entry = structureApprovedEntry($category, 'North A');

    expect(fn () => CompetitionGroupEntry::factory()->create([
        'competition_group_id' => $group->getKey(),
        'competition_entry_id' => $entry->getKey(),
    ]))->toThrow(ValidationException::class);
});

test('groups and rounds are registered only in the LTS panel', function (): void {
    $this->get('/platform/groups')->assertNotFound();
    $this->get('/app/groups')->assertNotFound();
});

test('competition admin can manage groups in LTS while rounds have no LTS screen', function (): void {
    app(LtsAuthorizationSynchronizer::class)->sync();
    $manager = LtsUser::factory()->create();
    $manager->roles()->attach(LtsRole::query()->where('key', 'competition-admin')->firstOrFail()->getKey());

    $this->actingAs($manager, 'lts')->get('/lts/groups')->assertOk();
    $this->get('/lts/rounds')->assertNotFound();
    $this->get('/lts/groups/create')->assertNotFound();

    $competition = structureCompetition(CompetitionStatus::Registration);
    $category = CompetitionCategory::factory()->for($competition)->create();
    $group = app(CompetitionGroupService::class)->create($category, 'Group A', null, 1, $manager);
    $entry = structureApprovedEntry($category, 'North A');
    app(CompetitionGroupService::class)->assign($group, $entry, 1, $manager);

    $this->get('/lts/groups/' . $group->getKey())->assertOk();
});

test('competition viewer can view structure but cannot create it', function (): void {
    $viewer = structureUser('competitions.view');
    $this->actingAs($viewer, 'lts')->get('/lts/groups')->assertOk();
    $this->get('/lts/groups/create')->assertNotFound();
});

test('match operator has view-only access to groups and super admin can manage structure', function (): void {
    app(LtsAuthorizationSynchronizer::class)->sync();
    $operator = LtsUser::factory()->create();
    $operator->roles()->attach(LtsRole::query()->where('key', 'match-operator')->firstOrFail()->getKey());
    $this->actingAs($operator, 'lts')->get('/lts/groups')->assertOk();
    $this->get('/lts/groups/create')->assertNotFound();

    app(LtsAuthorizationSynchronizer::class)->sync();
    $superAdmin = LtsUser::factory()->create();
    $superAdmin->roles()->attach(LtsRole::query()->where('key', 'superadmin')->firstOrFail()->getKey());
    $competition = Competition::factory()->create();
    $category = CompetitionCategory::factory()->for($competition)->create();

    expect(app(CompetitionGroupService::class)->create($category, 'Group A', null, 1, $superAdmin))
        ->toBeInstanceOf(CompetitionGroup::class);
});

test('roles without competition visibility cannot view competition structure', function (string $roleKey): void {
    app(LtsAuthorizationSynchronizer::class)->sync();
    $user = LtsUser::factory()->create();
    $user->roles()->attach(LtsRole::query()->where('key', $roleKey)->firstOrFail()->getKey());

    $this->actingAs($user, 'lts')->get('/lts/groups')->assertForbidden();
})->with(['content-admin', 'finance-admin']);

function structureCompetition(CompetitionStatus $status): Competition
{
    $competition = Competition::factory()->create();

    if ($status !== CompetitionStatus::Draft) {
        DB::table('competitions')->where('id', $competition->getKey())->update(['status' => $status->value]);
        $competition->refresh();
    }

    return $competition;
}

function structureApprovedEntry(CompetitionCategory $category, string $name): CompetitionEntry
{
    $entryService = app(CompetitionEntryLifecycleService::class);
    $entry = competitionEntryDraft($category->competition, $category, $name);
    $entryService->submit($entry);
    $entryService->startReview($entry);

    return $entryService->approve($entry, structureUser('competitions.manage'));
}

function structureUser(string $permission): LtsUser
{
    app(LtsAuthorizationSynchronizer::class)->sync();

    $actor = LtsUser::factory()->create();
    $role = LtsRole::factory()->create();
    $role->permissions()->attach(LtsPermission::query()->where('key', $permission)->firstOrFail()->getKey());
    $actor->roles()->attach($role->getKey());

    return $actor;
}
