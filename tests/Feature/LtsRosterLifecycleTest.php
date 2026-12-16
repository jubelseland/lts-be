<?php

use App\Enums\CompetitionRosterStatus;
use App\Enums\CompetitionStatus;
use App\Models\Competition;
use App\Models\CompetitionCategory;
use App\Models\CompetitionEntry;
use App\Models\CompetitionRoster;
use App\Models\LtsPermission;
use App\Models\LtsRole;
use App\Models\LtsUser;
use App\Services\CompetitionEntryLifecycleService;
use App\Services\CompetitionLifecycleService;
use App\Services\CompetitionRosterService;
use App\Services\LtsAuthorizationSynchronizer;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpException;

test('roster verification records the reviewer and terminal rejection allows a new attempt', function (): void {
    [$competition, $category, $entry] = rosterLifecycleFixture();
    $student = competitionEligibleStudent($entry);
    $manager = rosterLifecycleUser('rosters.manage');
    $verifier = rosterLifecycleUser('rosters.verify');
    $service = app(CompetitionRosterService::class);
    $pending = $service->add($entry, $student, $manager, 17);

    expect($pending->status)->toBe(CompetitionRosterStatus::Pending)
        ->and($pending->jersey_number)->toBe(17);

    expect(fn () => $service->add($entry, $student, $manager))->toThrow(ValidationException::class);

    $verified = $service->verify($pending, $verifier, 'Identitas cocok.');

    expect($verified->status)->toBe(CompetitionRosterStatus::Verified)
        ->and($verified->reviewed_by_lts_user_id)->toBe($verifier->getKey())
        ->and($verified->reviewed_at)->not->toBeNull()
        ->and($verified->verification_notes)->toBe('Identitas cocok.');

    $rejectedStudent = competitionEligibleStudent($entry);
    $rejectedRoster = $service->add($entry, $rejectedStudent, $manager);
    $rejected = $service->reject($rejectedRoster, $verifier, 'Tanggal lahir tidak cocok.');
    $retry = $service->add($entry, $rejectedStudent, $manager);

    expect($rejected->status)->toBe(CompetitionRosterStatus::Rejected)
        ->and($rejected->rejection_reason)->toBe('Tanggal lahir tidak cocok.')
        ->and($retry->status)->toBe(CompetitionRosterStatus::Pending)
        ->and(CompetitionRoster::query()->where('competition_entry_id', $entry->getKey())->where('student_id', $rejectedStudent->getKey())->count())->toBe(2);
});

test('rosters can be withdrawn only during registration and terminal history cannot be edited', function (): void {
    [$competition, $category, $entry] = rosterLifecycleFixture();
    $manager = rosterLifecycleUser('rosters.manage');
    $verifier = rosterLifecycleUser('rosters.verify');
    $service = app(CompetitionRosterService::class);
    $pending = $service->add($entry, competitionEligibleStudent($entry), $manager);
    $service->verify($pending, $verifier);
    $withdrawn = $service->withdraw($pending, $manager, 'Kesalahan pendaftaran.');

    expect($withdrawn->status)->toBe(CompetitionRosterStatus::Withdrawn)
        ->and($withdrawn->withdrawal_reason)->toBe('Kesalahan pendaftaran.')
        ->and($withdrawn->withdrawn_by_lts_user_id)->toBe($manager->getKey());

    $newPending = $service->add($entry, competitionEligibleStudent($entry), $manager);
    $verifiedAfterStart = $service->add($entry, competitionEligibleStudent($entry), $manager);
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
    [$competition, $category, $entry] = rosterLifecycleFixture();
    $manager = rosterLifecycleUser('rosters.manage');
    $service = app(CompetitionRosterService::class);
    $pending = $service->add($entry, competitionEligibleStudent($entry), $manager);

    expect(fn () => app(CompetitionLifecycleService::class)->transition($competition, CompetitionStatus::Active))
        ->toThrow(ValidationException::class);

    $service->withdraw($pending, $manager, 'Dibatalkan oleh admin.');

    expect(app(CompetitionLifecycleService::class)->transition($competition, CompetitionStatus::Active)->status)
        ->toBe(CompetitionStatus::Active);
});

test('verification and management permissions are checked in the service', function (): void {
    [$competition, $category, $entry] = rosterLifecycleFixture();
    $manager = rosterLifecycleUser('rosters.manage');
    $viewer = rosterLifecycleUser('rosters.view');
    $service = app(CompetitionRosterService::class);
    $roster = $service->add($entry, competitionEligibleStudent($entry), $manager);

    expect(fn () => $service->verify($roster, $viewer))->toThrow(HttpException::class)
        ->and(fn () => $roster->forceFill(['status' => CompetitionRosterStatus::Verified])->save())->toThrow(ValidationException::class);
});

test('terminal roster records do not consume the cap and duplicate active rows remain database-protected', function (): void {
    [$competition, $category, $entry] = rosterLifecycleFixture();
    $category->update(['max_roster_size' => 1]);
    $manager = rosterLifecycleUser('rosters.manage');
    $verifier = rosterLifecycleUser('rosters.verify');
    $service = app(CompetitionRosterService::class);
    $firstStudent = competitionEligibleStudent($entry);
    $first = $service->add($entry, $firstStudent, $manager);

    expect(fn () => DB::transaction(fn () => CompetitionRoster::factory()->create([
        'competition_entry_id' => $entry->getKey(),
        'student_id' => $firstStudent->getKey(),
    ])))->toThrow(QueryException::class);

    $service->reject($first, $verifier, 'Data tidak sesuai.');
    $second = $service->add($entry, competitionEligibleStudent($entry), $manager);

    expect($second->status)->toBe(CompetitionRosterStatus::Pending)
        ->and(fn () => $service->add($entry, competitionEligibleStudent($entry), $manager))
        ->toThrow(ValidationException::class);
});

test('the same student may belong to separate approved entries without a global restriction', function (): void {
    [$competition, $category, $firstEntry] = rosterLifecycleFixture();
    $otherCompetition = setCompetitionStatus(Competition::factory()->create(), CompetitionStatus::Registration);
    $otherCategory = CompetitionCategory::factory()->for($otherCompetition)->create([
        'competition_age_group_id' => $category->competition_age_group_id,
    ]);
    $secondEntry = rosterLifecycleApprovedEntry($otherCompetition, $otherCategory, $firstEntry->tournamentTeam);
    $student = competitionEligibleStudent($firstEntry);
    $manager = rosterLifecycleUser('rosters.manage');

    $first = app(CompetitionRosterService::class)->add($firstEntry, $student, $manager);
    $second = app(CompetitionRosterService::class)->add($secondEntry, $student, $manager);

    expect($first->student_id)->toBe($second->student_id)
        ->and($first->competition_entry_id)->not->toBe($second->competition_entry_id);
});

/** @return array{Competition, CompetitionCategory, CompetitionEntry} */
function rosterLifecycleFixture(): array
{
    $competition = setCompetitionStatus(Competition::factory()->create(), CompetitionStatus::Registration);
    $category = CompetitionCategory::factory()->for($competition)->create();
    $entry = rosterLifecycleApprovedEntry($competition, $category);

    return [$competition, $category, $entry];
}

function rosterLifecycleApprovedEntry(Competition $competition, CompetitionCategory $category, $team = null): CompetitionEntry
{
    $entries = app(CompetitionEntryLifecycleService::class);
    $entry = competitionEntryDraft($competition, $category, 'Roster Lifecycle Entry', $team);
    $entries->submit($entry);
    $entries->startReview($entry);

    return $entries->approve($entry, LtsUser::factory()->create());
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
