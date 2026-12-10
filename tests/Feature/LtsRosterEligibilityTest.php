<?php

use App\Enums\CompetitionStatus;
use App\Models\Club;
use App\Models\Competition;
use App\Models\CompetitionCategory;
use App\Models\CompetitionEntry;
use App\Models\LtsPermission;
use App\Models\LtsRole;
use App\Models\LtsUser;
use App\Models\Player;
use App\Models\PlayerClubMembership;
use App\Services\CompetitionEntryLifecycleService;
use App\Services\CompetitionLifecycleService;
use App\Services\CompetitionRosterEligibilityService;
use App\Services\CompetitionRosterService;
use App\Services\LtsAuthorizationSynchronizer;
use Illuminate\Validation\ValidationException;

test('eligibility uses competition start date and returns the matching club membership', function (): void {
    $competition = Competition::factory()->create([
        'status' => CompetitionStatus::Registration,
        'starts_on' => '2027-03-01',
    ]);
    $category = CompetitionCategory::factory()->for($competition)->create([
        'eligible_birth_date_from' => '2014-01-01',
        'eligible_birth_date_to' => '2015-12-31',
    ]);
    $club = Club::factory()->create();
    $entry = approvedRosterEntry($competition, $category, $club);
    $player = Player::factory()->create(['date_of_birth' => '2015-12-31']);
    $membership = PlayerClubMembership::factory()->create([
        'player_id' => $player->getKey(),
        'club_id' => $club->getKey(),
        'started_at' => '2027-03-01',
        'ended_at' => '2027-03-01',
    ]);

    $result = app(CompetitionRosterEligibilityService::class)->check($entry, $player);

    expect($result->eligible)->toBeTrue()
        ->and($result->referenceDate->toDateString())->toBe('2027-03-01')
        ->and($result->clubMembership?->is($membership))->toBeTrue()
        ->and($result->failures)->toBe([]);
});

test('eligibility rejects wrong club, expired membership, inactive masters, and birth dates outside inclusive bounds', function (): void {
    $competition = Competition::factory()->create(['status' => CompetitionStatus::Registration, 'starts_on' => '2027-03-01']);
    $category = CompetitionCategory::factory()->for($competition)->create([
        'eligible_birth_date_from' => '2014-01-01',
        'eligible_birth_date_to' => '2015-12-31',
    ]);
    $club = Club::factory()->create();
    $entry = approvedRosterEntry($competition, $category, $club);
    $player = Player::factory()->create(['date_of_birth' => '2013-12-31']);
    PlayerClubMembership::factory()->create([
        'player_id' => $player->getKey(),
        'club_id' => $club->getKey(),
        'started_at' => '2026-12-01',
        'ended_at' => '2027-02-28',
    ]);
    PlayerClubMembership::factory()->create([
        'player_id' => $player->getKey(),
        'club_id' => Club::factory()->create()->getKey(),
        'started_at' => '2027-03-02',
        'ended_at' => null,
    ]);

    $result = app(CompetitionRosterEligibilityService::class)->check($entry, $player);

    expect($result->eligible)->toBeFalse()
        ->and($result->clubMembership)->toBeNull()
        ->and($result->failures)->toContain('club_membership_missing', 'birth_date_before_range');

    $club->update(['is_active' => false]);
    $player->update(['is_active' => false]);
    $result = app(CompetitionRosterEligibilityService::class)->check($entry, $player);

    expect($result->failures)->toContain('player_inactive', 'club_inactive');
});

test('category names do not imply an age restriction when no birth-date bounds are configured', function (): void {
    $competition = Competition::factory()->create();
    app(CompetitionLifecycleService::class)->transition($competition, CompetitionStatus::Registration);
    $category = CompetitionCategory::factory()->for($competition)->create(['name' => 'U12']);
    $club = Club::factory()->create();
    $entry = approvedRosterEntry($competition, $category, $club);
    $player = Player::factory()->create(['date_of_birth' => '1990-01-01']);
    PlayerClubMembership::factory()->create([
        'player_id' => $player->getKey(),
        'club_id' => $club->getKey(),
        'started_at' => '2020-01-01',
        'ended_at' => null,
    ]);

    expect(app(CompetitionRosterEligibilityService::class)->check($entry, $player)->eligible)->toBeTrue();
});

test('category rejects reversed birth-date bounds and nonpositive roster caps', function (): void {
    $competition = Competition::factory()->create();
    $category = CompetitionCategory::factory()->for($competition)->create();

    expect(fn () => $category->update([
        'eligible_birth_date_from' => '2016-01-01',
        'eligible_birth_date_to' => '2015-12-31',
    ]))->toThrow(ValidationException::class);

    $otherCategory = CompetitionCategory::factory()->for($competition)->create();

    expect(fn () => $otherCategory->update(['max_roster_size' => 0]))->toThrow(ValidationException::class);
});

test('roster creation requires an approved entry and enforces the configured active roster cap', function (): void {
    $competition = Competition::factory()->create(['status' => CompetitionStatus::Registration]);
    $category = CompetitionCategory::factory()->for($competition)->create(['max_roster_size' => 1]);
    $club = Club::factory()->create();
    $entry = CompetitionEntry::factory()->create([
        'competition_category_id' => $category->getKey(),
        'club_id' => $club->getKey(),
    ]);
    $player = Player::factory()->create();

    expect(fn () => app(CompetitionRosterService::class)->add($entry, $player, rosterManager()))
        ->toThrow(ValidationException::class);

    $approvedEntry = approvedRosterEntry($competition, $category, $club);
    $firstPlayer = eligibleRosterPlayer($club);
    $service = app(CompetitionRosterService::class);
    $service->add($approvedEntry, $firstPlayer, rosterManager());

    expect(fn () => $service->add($approvedEntry, eligibleRosterPlayer($club), rosterManager()))
        ->toThrow(ValidationException::class);
});

function approvedRosterEntry(Competition $competition, CompetitionCategory $category, Club $club): CompetitionEntry
{
    if ($competition->fresh()->status !== CompetitionStatus::Registration) {
        app(CompetitionLifecycleService::class)->transition($competition, CompetitionStatus::Registration);
    }

    $entry = app(CompetitionEntryLifecycleService::class)->createDraft($competition, $category, $club, 'Roster Test');
    $lifecycle = app(CompetitionEntryLifecycleService::class);
    $reviewer = LtsUser::factory()->create();
    $lifecycle->submit($entry);
    $lifecycle->startReview($entry);

    return $lifecycle->approve($entry, $reviewer);
}

function eligibleRosterPlayer(Club $club): Player
{
    $player = Player::factory()->create();
    PlayerClubMembership::factory()->create([
        'player_id' => $player->getKey(),
        'club_id' => $club->getKey(),
        'started_at' => '2020-01-01',
        'ended_at' => null,
    ]);

    return $player;
}

function rosterManager(): LtsUser
{
    app(LtsAuthorizationSynchronizer::class)->sync();
    $user = LtsUser::factory()->create();
    $role = LtsRole::factory()->create();
    $permission = LtsPermission::query()->where('key', 'rosters.manage')->firstOrFail();
    $role->permissions()->attach($permission->getKey());
    $user->roles()->attach($role->getKey());

    return $user;
}
