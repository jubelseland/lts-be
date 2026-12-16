<?php

use App\Enums\CompetitionStatus;
use App\Models\Competition;
use App\Models\CompetitionCategory;
use App\Models\CompetitionEntry;
use App\Models\LtsPermission;
use App\Models\LtsRole;
use App\Models\LtsUser;
use App\Models\Student;
use App\Models\StudentSquadMembership;
use App\Services\CompetitionEntryLifecycleService;
use App\Services\CompetitionRosterEligibilityService;
use App\Services\CompetitionRosterService;
use App\Services\LtsAuthorizationSynchronizer;
use Illuminate\Validation\ValidationException;

test('eligibility uses competition start date and accepts a student whose squad membership covers it', function (): void {
    $competition = Competition::factory()->create(['starts_on' => '2027-03-01']);
    $category = CompetitionCategory::factory()->for($competition)->create();
    $entry = approvedRosterEntry($competition, $category);
    $student = competitionEligibleStudent($entry);
    StudentSquadMembership::query()->where('student_id', $student->getKey())->update(['starts_at' => '2027-03-01']);

    $result = app(CompetitionRosterEligibilityService::class)->check($entry, $student);

    expect($result->eligible)->toBeTrue()
        ->and($result->referenceDate->toDateString())->toBe('2027-03-01')
        ->and($result->failures)->toBe([]);
});

test('eligibility rejects students outside the team squad window, inactive students, and inactive masters', function (): void {
    $competition = Competition::factory()->create(['starts_on' => '2027-03-01']);
    $category = CompetitionCategory::factory()->for($competition)->create();
    $entry = approvedRosterEntry($competition, $category);
    $student = competitionEligibleStudent($entry);
    StudentSquadMembership::query()->where('student_id', $student->getKey())->update(['starts_at' => '2027-03-02']);

    $result = app(CompetitionRosterEligibilityService::class)->check($entry, $student);

    expect($result->eligible)->toBeFalse()
        ->and($result->failures)->toContain('team_roster_missing');

    $outsider = Student::factory()->active()->create(['tenant_id' => $entry->tenant_id]);

    expect(app(CompetitionRosterEligibilityService::class)->check($entry, $outsider)->failures)->toContain('team_roster_missing');

    $student->update(['player_status' => 'inactive']);
    $category->update(['is_active' => false]);
    $category->ageGroup->update(['is_active' => false]);
    $result = app(CompetitionRosterEligibilityService::class)->check($entry, $student);

    expect($result->failures)->toContain('student_inactive', 'category_inactive', 'age_group_inactive');
});

test('category names do not imply a birth-date restriction on students already in the team squad', function (): void {
    $competition = Competition::factory()->create();
    $category = CompetitionCategory::factory()->for($competition)->create();
    $entry = approvedRosterEntry($competition, $category);
    $student = competitionEligibleStudent($entry, ['birth_date' => '1990-01-01']);

    expect(app(CompetitionRosterEligibilityService::class)->check($entry, $student)->eligible)->toBeTrue();
});

test('category rejects nonpositive roster caps', function (): void {
    $competition = Competition::factory()->create();
    $category = CompetitionCategory::factory()->for($competition)->create();

    expect(fn () => $category->update(['max_roster_size' => 0]))->toThrow(ValidationException::class);
});

test('roster creation requires an approved entry and enforces the configured active roster cap', function (): void {
    $competition = setCompetitionStatus(Competition::factory()->create(), CompetitionStatus::Registration);
    $category = CompetitionCategory::factory()->for($competition)->create(['max_roster_size' => 1]);
    $draftEntry = competitionEntryDraft($competition, $category, 'Roster Draft');
    $student = competitionEligibleStudent($draftEntry);

    expect(fn () => app(CompetitionRosterService::class)->add($draftEntry, $student, rosterManager()))
        ->toThrow(ValidationException::class);

    $approvedEntry = approvedRosterEntry($competition, $category);
    $service = app(CompetitionRosterService::class);
    $service->add($approvedEntry, competitionEligibleStudent($approvedEntry), rosterManager());

    expect(fn () => $service->add($approvedEntry, competitionEligibleStudent($approvedEntry), rosterManager()))
        ->toThrow(ValidationException::class);
});

function approvedRosterEntry(Competition $competition, CompetitionCategory $category): CompetitionEntry
{
    setCompetitionStatus($competition, CompetitionStatus::Registration);

    $entry = competitionEntryDraft($competition, $category, 'Roster Test');
    $lifecycle = app(CompetitionEntryLifecycleService::class);
    $reviewer = LtsUser::factory()->create();
    $lifecycle->submit($entry);
    $lifecycle->startReview($entry);

    return $lifecycle->approve($entry, $reviewer);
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
