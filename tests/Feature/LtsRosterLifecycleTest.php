<?php

use App\Enums\CompetitionRosterStatus;
use App\Enums\CompetitionStatus;
use App\Models\Club;
use App\Models\Competition;
use App\Models\CompetitionCategory;
use App\Models\CompetitionRoster;
use App\Models\LtsPermission;
use App\Models\LtsRole;
use App\Models\LtsUser;
use App\Models\Player;
use App\Models\PlayerClubMembership;
use App\Services\CompetitionEntryLifecycleService;
use App\Services\CompetitionLifecycleService;
use App\Services\CompetitionRosterService;
use App\Services\LtsAuthorizationSynchronizer;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpException;

test('roster verification snapshots the matching membership and terminal rejection allows a new attempt', function (): void {
    [$competition, $category, $club, $entry] = rosterLifecycleFixture();
    $player = rosterLifecycleEligiblePlayer($club);
    $manager = rosterLifecycleUser('rosters.manage');
    $verifier = rosterLifecycleUser('rosters.verify');
    $service = app(CompetitionRosterService::class);
    $pending = $service->add($entry, $player, $manager, 17);

    expect($pending->status)->toBe(CompetitionRosterStatus::Pending)
        ->and($pending->jersey_number)->toBe(17);

    expect(fn () => $service->add($entry, $player, $manager))->toThrow(ValidationException::class);

    $verified = $service->verify($pending, $verifier, 'Identitas cocok.');
    $membership = PlayerClubMembership::query()->where('player_id', $player->getKey())->firstOrFail();

    expect($verified->status)->toBe(CompetitionRosterStatus::Verified)
        ->and($verified->verified_club_membership_id)->toBe($membership->getKey())
        ->and($verified->reviewed_by_lts_user_id)->toBe($verifier->getKey())
        ->and($verified->reviewed_at)->not->toBeNull()
        ->and($verified->verification_notes)->toBe('Identitas cocok.');

    $rejectedPlayer = rosterLifecycleEligiblePlayer($club);
    $rejectedRoster = $service->add($entry, $rejectedPlayer, $manager);
    $rejected = $service->reject($rejectedRoster, $verifier, 'Tanggal lahir tidak cocok.');
    $retry = $service->add($entry, $rejectedPlayer, $manager);

    expect($rejected->status)->toBe(CompetitionRosterStatus::Rejected)
        ->and($rejected->rejection_reason)->toBe('Tanggal lahir tidak cocok.')
        ->and($rejected->verified_club_membership_id)->toBeNull()
        ->and($retry->status)->toBe(CompetitionRosterStatus::Pending)
        ->and(CompetitionRoster::query()->where('competition_entry_id', $entry->getKey())->where('player_id', $rejectedPlayer->getKey())->count())->toBe(2);
});

test('rosters can be withdrawn only during registration and terminal history cannot be edited', function (): void {
    [$competition, $category, $club, $entry] = rosterLifecycleFixture();
    $manager = rosterLifecycleUser('rosters.manage');
    $verifier = rosterLifecycleUser('rosters.verify');
    $service = app(CompetitionRosterService::class);
    $pending = $service->add($entry, rosterLifecycleEligiblePlayer($club), $manager);
    $service->verify($pending, $verifier);
    $withdrawn = $service->withdraw($pending, $manager, 'Kesalahan pendaftaran.');

    expect($withdrawn->status)->toBe(CompetitionRosterStatus::Withdrawn)
        ->and($withdrawn->withdrawal_reason)->toBe('Kesalahan pendaftaran.')
        ->and($withdrawn->withdrawn_by_lts_user_id)->toBe($manager->getKey());

    $newPending = $service->add($entry, rosterLifecycleEligiblePlayer($club), $manager);
    $verifiedAfterStart = $service->add($entry, rosterLifecycleEligiblePlayer($club), $manager);
    $verifiedAfterStart = $service->verify($verifiedAfterStart, $verifier);
    $service->withdraw($newPending, $manager, 'Salah input sebelum kompetisi dimulai.');
    app(CompetitionLifecycleService::class)->transition($competition, CompetitionStatus::Active);

    expect(fn () => $service->withdraw($newPending, $manager, 'Tidak dapat ditarik.'))
        ->toThrow(ValidationException::class)
        ->and(fn () => $service->withdraw($verifiedAfterStart, $manager, 'Terlambat ditarik.'))
        ->toThrow(ValidationException::class)
        ->and(fn () => $newPending->delete())->toThrow(ValidationException::class);
});

test('competition activation is blocked by pending roster rows for approved entries only', function (): void {
    [$competition, $category, $club, $entry] = rosterLifecycleFixture();
    $manager = rosterLifecycleUser('rosters.manage');
    $service = app(CompetitionRosterService::class);
    $pending = $service->add($entry, rosterLifecycleEligiblePlayer($club), $manager);

    expect(fn () => app(CompetitionLifecycleService::class)->transition($competition, CompetitionStatus::Active))
        ->toThrow(ValidationException::class);

    $service->withdraw($pending, $manager, 'Dibatalkan oleh admin.');

    expect(app(CompetitionLifecycleService::class)->transition($competition, CompetitionStatus::Active)->status)
        ->toBe(CompetitionStatus::Active);
});

test('verification and management permissions are checked in the service', function (): void {
    [$competition, $category, $club, $entry] = rosterLifecycleFixture();
    $manager = rosterLifecycleUser('rosters.manage');
    $viewer = rosterLifecycleUser('rosters.view');
    $service = app(CompetitionRosterService::class);
    $roster = $service->add($entry, rosterLifecycleEligiblePlayer($club), $manager);

    expect(fn () => $service->verify($roster, $viewer))->toThrow(HttpException::class)
        ->and(fn () => $roster->forceFill(['status' => CompetitionRosterStatus::Verified])->save())->toThrow(ValidationException::class);
});

test('terminal roster records do not consume the cap and duplicate active rows remain database-protected', function (): void {
    [$competition, $category, $club, $entry] = rosterLifecycleFixture();
    $category->update(['max_roster_size' => 1]);
    $manager = rosterLifecycleUser('rosters.manage');
    $verifier = rosterLifecycleUser('rosters.verify');
    $service = app(CompetitionRosterService::class);
    $firstPlayer = rosterLifecycleEligiblePlayer($club);
    $first = $service->add($entry, $firstPlayer, $manager);

    expect(fn () => DB::transaction(fn () => CompetitionRoster::factory()->create([
        'competition_entry_id' => $entry->getKey(),
        'player_id' => $firstPlayer->getKey(),
    ])))->toThrow(QueryException::class);

    $service->reject($first, $verifier, 'Data tidak sesuai.');
    $second = $service->add($entry, rosterLifecycleEligiblePlayer($club), $manager);

    expect($second->status)->toBe(CompetitionRosterStatus::Pending)
        ->and(fn () => $service->add($entry, rosterLifecycleEligiblePlayer($club), $manager))
        ->toThrow(ValidationException::class);
});

test('the same player may belong to separate approved entries without a global restriction', function (): void {
    [$competition, $category, $club, $firstEntry] = rosterLifecycleFixture();
    $entries = app(CompetitionEntryLifecycleService::class);
    $secondEntry = $entries->createDraft($competition, $category, $club, 'Roster Lifecycle Entry B');
    $reviewer = LtsUser::factory()->create();
    $entries->submit($secondEntry);
    $entries->startReview($secondEntry);
    $entries->approve($secondEntry, $reviewer);
    $player = rosterLifecycleEligiblePlayer($club);
    $manager = rosterLifecycleUser('rosters.manage');

    $first = app(CompetitionRosterService::class)->add($firstEntry, $player, $manager);
    $second = app(CompetitionRosterService::class)->add($secondEntry, $player, $manager);

    expect($first->player_id)->toBe($second->player_id)
        ->and($first->competition_entry_id)->not->toBe($second->competition_entry_id);
});

function rosterLifecycleFixture(): array
{
    $competition = Competition::factory()->create();
    app(CompetitionLifecycleService::class)->transition($competition, CompetitionStatus::Registration);
    $category = CompetitionCategory::factory()->for($competition)->create();
    $club = Club::factory()->create();
    $entries = app(CompetitionEntryLifecycleService::class);
    $entry = $entries->createDraft($competition, $category, $club, 'Roster Lifecycle Entry');
    $reviewer = LtsUser::factory()->create();
    $entries->submit($entry);
    $entries->startReview($entry);
    $entries->approve($entry, $reviewer);

    return [$competition, $category, $club, $entry];
}

function rosterLifecycleEligiblePlayer(Club $club): Player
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

function rosterLifecycleUser(string $permissionKey): LtsUser
{
    app(LtsAuthorizationSynchronizer::class)->sync();
    $user = LtsUser::factory()->create();
    $role = LtsRole::factory()->create();
    $role->permissions()->attach(LtsPermission::query()->where('key', $permissionKey)->value('id'));
    $user->roles()->attach($role->getKey());

    return $user;
}
