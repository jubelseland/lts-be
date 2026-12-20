<?php

use App\Models\Notification;
use App\Enums\CompetitionEntryStatus;
use App\Enums\CompetitionStatus;
use App\Models\Competition;
use App\Models\CompetitionCategory;
use App\Models\CompetitionEntry;
use App\Models\LtsPermission;
use App\Models\LtsRole;
use App\Models\LtsUser;
use App\Models\Tenant;
use App\Services\CompetitionEntryLifecycleService;
use App\Services\CompetitionLifecycleService;
use App\Services\LtsAuthorizationSynchronizer;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;

beforeEach(fn () => restoreActiveEntryUniqueIndex());

test('each SSB enters one team per category while the same team cannot enter twice', function (): void {
    $competition = entryCompetitionInRegistration();
    $category = CompetitionCategory::factory()->for($competition)->create();
    $tenant = Tenant::factory()->create();
    $firstTeam = competitionTeamFor($category, 'Binna Banua A', $tenant);
    $secondTeam = competitionTeamFor($category, 'Binna Banua B', $tenant);

    $first = competitionEntryDraft($competition, $category, team: $firstTeam);
    $other = competitionEntryDraft($competition, $category, 'SSB Lain');

    expect($first->status)->toBe(CompetitionEntryStatus::Draft)
        ->and($first->competition->is($competition))->toBeTrue()
        ->and($other->id)->not->toBe($first->id)
        ->and(CompetitionEntry::query()->where('tenant_id', $tenant->getKey())->count())->toBe(1)
        ->and(fn () => competitionEntryDraft($competition, $category, team: $firstTeam))->toThrow(ValidationException::class)
        ->and(fn () => competitionEntryDraft($competition, $category, team: $secondTeam))->toThrow(ValidationException::class);
});

test('partial database uniqueness permits terminal retries for the same team', function (): void {
    $competition = entryCompetitionInRegistration();
    $category = CompetitionCategory::factory()->for($competition)->create();
    $team = competitionTeamFor($category, 'North U14');
    $first = competitionEntryDraft($competition, $category, team: $team);

    expect(fn () => DB::transaction(fn () => CompetitionEntry::factory()->create([
        'competition_category_id' => $category->getKey(),
        'tenant_id' => $team->tenant_id,
        'tournament_team_id' => $team->getKey(),
        'display_name' => 'Nama lain',
    ])))->toThrow(QueryException::class)
        ->and(Schema::hasColumn('competition_entries', 'competition_id'))->toBeFalse()
        ->and(Schema::hasColumn('competition_entries', 'normalized_display_name'))->toBeTrue()
        ->and(CompetitionEntryStatus::cases())->toHaveCount(7);

    $entries = app(CompetitionEntryLifecycleService::class);
    $actor = LtsUser::factory()->create();
    $entries->submit($first);
    $entries->startReview($first);
    $entries->reject($first, $actor, 'Perlu data baru.');

    expect(CompetitionEntry::factory()->create([
        'competition_category_id' => $category->getKey(),
        'tenant_id' => $team->tenant_id,
        'tournament_team_id' => $team->getKey(),
        'display_name' => 'North U14',
    ]))->toBeInstanceOf(CompetitionEntry::class);
});

test('draft edits remain in their selected competition and reject a mismatched category', function (): void {
    $competition = Competition::factory()->create();
    $otherCompetition = Competition::factory()->create();
    $category = CompetitionCategory::factory()->for($competition)->create();
    $otherCategory = CompetitionCategory::factory()->for($otherCompetition)->create();
    $team = competitionTeamFor($category, 'Eagles A');
    $entries = app(CompetitionEntryLifecycleService::class);
    $entry = competitionEntryDraft($competition, $category, team: $team);

    expect(fn () => $entries->updateTeamDraft($entry, $competition, $otherCategory, $team))
        ->toThrow(ValidationException::class);

    $updated = $entries->updateTeamDraft($entry, $competition, $category, $team, 'Catatan baru');

    expect($updated->fresh()->admin_notes)->toBe('Catatan baru')
        ->and($updated->fresh()->display_name)->toBe('Eagles A')
        ->and($updated->fresh()->competition->is($competition))->toBeTrue();
});

test('a team whose age differs from the category cannot be entered', function (): void {
    $competition = Competition::factory()->create(['status' => CompetitionStatus::Registration]);
    $category = CompetitionCategory::factory()->for($competition)->create();
    $otherCategory = CompetitionCategory::factory()->for($competition)->create();
    $team = competitionTeamFor($otherCategory, 'Salah Usia');

    expect(fn () => competitionEntryDraft($competition, $category, team: $team))
        ->toThrow(ValidationException::class);
});

test('rejected entry history does not prevent a new draft for the same team', function (): void {
    $competition = entryCompetitionInRegistration();
    $category = CompetitionCategory::factory()->for($competition)->create();
    $team = competitionTeamFor($category, 'North U14');
    $actor = LtsUser::factory()->create();
    $entries = app(CompetitionEntryLifecycleService::class);
    $old = competitionEntryDraft($competition, $category, team: $team);
    $entries->submit($old);
    $entries->startReview($old);
    $entries->reject($old, $actor, 'Dokumen SSB belum lengkap.');

    $retry = competitionEntryDraft($competition, $category, team: $team);

    expect($old->fresh()->status)->toBe(CompetitionEntryStatus::Rejected)
        ->and($old->fresh()->rejection_reason)->toBe('Dokumen SSB belum lengkap.')
        ->and($retry->status)->toBe(CompetitionEntryStatus::Draft);
});

test('withdrawn entry history also permits a new draft for the same team', function (): void {
    $competition = entryCompetitionInRegistration();
    $category = CompetitionCategory::factory()->for($competition)->create();
    $team = competitionTeamFor($category, 'Harapan U12');
    $entries = app(CompetitionEntryLifecycleService::class);
    $old = competitionEntryDraft($competition, $category, team: $team);
    $entries->withdraw($old, null, 'Draf tidak dilanjutkan.');

    $retry = competitionEntryDraft($competition, $category, team: $team);

    expect($old->fresh()->status)->toBe(CompetitionEntryStatus::Withdrawn)
        ->and($retry->status)->toBe(CompetitionEntryStatus::Draft);
});

test('only approved entries appear in the canonical participant query', function (): void {
    $competition = entryCompetitionInRegistration();
    $category = CompetitionCategory::factory()->for($competition)->create();
    $actor = LtsUser::factory()->create();
    $entries = app(CompetitionEntryLifecycleService::class);
    $entry = competitionEntryDraft($competition, $category, 'Garuda A');

    expect(fn () => $entry->forceFill(['status' => CompetitionEntryStatus::Approved])->save())
        ->toThrow(ValidationException::class);

    $entries->submit($entry);
    $entries->startReview($entry);
    $admin = subscriptionAdmin($entry->tenant_id);
    $entries->approve($entry, $actor);

    expect(Notification::query()->where('user_id', $admin->id)->where('type', 'competition_entry_approved')->exists())->toBeTrue();

    expect($entry->fresh()->status)->toBe(CompetitionEntryStatus::Approved)
        ->and($entry->fresh()->reviewer->is($actor))->toBeTrue()
        ->and(CompetitionEntry::approved()->pluck('id')->all())->toBe([$entry->id]);
});

test('entry lifecycle enforces competition phase, active masters, reason requirements, and terminal states', function (): void {
    $competition = Competition::factory()->create(['status' => CompetitionStatus::Draft]);
    $category = CompetitionCategory::factory()->for($competition)->create();
    $actor = LtsUser::factory()->create();
    $entries = app(CompetitionEntryLifecycleService::class);
    $entry = competitionEntryDraft($competition, $category, 'Falcons');

    expect(fn () => $entries->submit($entry))->toThrow(ValidationException::class);

    DB::table('competitions')->where('id', $competition->getKey())->update(['status' => CompetitionStatus::Registration->value]);
    $category->ageGroup->update(['is_active' => false]);

    expect(fn () => $entries->submit($entry))->toThrow(ValidationException::class);

    $category->ageGroup->update(['is_active' => true]);
    $category->update(['is_active' => false]);

    expect(fn () => $entries->submit($entry))->toThrow(ValidationException::class);

    $category->update(['is_active' => true]);
    $entries->submit($entry);
    expect(fn () => $entries->reject($entry, $actor, '  '))->toThrow(ValidationException::class);

    $entries->startReview($entry);
    $admin = subscriptionAdmin($entry->tenant_id);
    $entries->reject($entry, $actor, 'Tidak memenuhi persyaratan administrasi.');

    expect(Notification::query()->where('user_id', $admin->id)->where('type', 'competition_entry_rejected')->exists())->toBeTrue();
    expect($entry->fresh()->status)->toBe(CompetitionEntryStatus::Rejected)
        ->and(fn () => $entries->submit($entry))->toThrow(ValidationException::class);
});

test('competition cannot activate while entries await review but may activate after they resolve', function (): void {
    $competition = entryCompetitionInRegistration();
    $category = CompetitionCategory::factory()->for($competition)->create();
    $entry = competitionEntryDraft($competition, $category, 'City Academy A');
    $entries = app(CompetitionEntryLifecycleService::class);
    $entries->submit($entry);

    expect(fn () => $competition->forceFill(['status' => CompetitionStatus::Active])->save())
        ->toThrow(ValidationException::class);
    expect(fn () => app(CompetitionLifecycleService::class)->transition($competition, CompetitionStatus::Active))
        ->toThrow(ValidationException::class);

    $actor = LtsUser::factory()->create();
    $entries->startReview($entry);
    $entries->reject($entry, $actor, 'Tidak memenuhi syarat.');

    expect(app(CompetitionLifecycleService::class)->transition($competition, CompetitionStatus::Active)->status)
        ->toBe(CompetitionStatus::Active);
});

test('approved entry may be withdrawn only during registration and withdrawal is terminal', function (): void {
    $competition = entryCompetitionInRegistration();
    $category = CompetitionCategory::factory()->for($competition)->create();
    $actor = LtsUser::factory()->create();
    $entries = app(CompetitionEntryLifecycleService::class);
    $entry = competitionEntryDraft($competition, $category, 'Withdraw Test');
    $entries->submit($entry);
    $entries->startReview($entry);
    $entries->approve($entry, $actor);
    $entries->withdraw($entry, $actor, 'SSB mengundurkan diri.');

    expect($entry->fresh()->status)->toBe(CompetitionEntryStatus::Withdrawn)
        ->and($entry->fresh()->withdrawn_at)->not->toBeNull()
        ->and($entry->fresh()->withdrawer->is($actor))->toBeTrue()
        ->and(fn () => $entries->submit($entry))->toThrow(ValidationException::class);
});

test('approved participants cannot withdraw after competition leaves registration', function (): void {
    $competition = entryCompetitionInRegistration();
    $category = CompetitionCategory::factory()->for($competition)->create();
    $actor = LtsUser::factory()->create();
    $entries = app(CompetitionEntryLifecycleService::class);
    $entry = competitionEntryDraft($competition, $category, 'North U16');
    $entries->submit($entry);
    $entries->startReview($entry);
    $entries->approve($entry, $actor);
    app(CompetitionLifecycleService::class)->transition($competition, CompetitionStatus::Active);

    expect(fn () => $entries->withdraw($entry, $actor, 'Terlambat mengundurkan diri.'))
        ->toThrow(ValidationException::class)
        ->and($entry->fresh()->status)->toBe(CompetitionEntryStatus::Approved);
});

test('competition administrators manage entries in LTS only', function (): void {
    app(LtsAuthorizationSynchronizer::class)->sync();
    $entry = entryForAccessChecks();

    $admin = entryUserForRole('competition-admin');
    $this->actingAs($admin, 'lts');
    $this->get('/lts/entries')->assertOk();
    $this->get("/lts/entries/{$entry->getKey()}/edit")->assertOk();
    $this->get('/lts/entries/create')->assertNotFound();
    $this->get('/platform/entries')->assertNotFound();
    $this->get('/app/entries')->assertNotFound();
});

test('match operators can view entries but cannot manage them', function (): void {
    app(LtsAuthorizationSynchronizer::class)->sync();
    $entry = entryForAccessChecks();
    $operator = entryUserForRole('match-operator');
    $this->actingAs($operator, 'lts');
    $this->get('/lts/entries')->assertOk();
    $this->get("/lts/entries/{$entry->getKey()}/edit")->assertForbidden();
});

test('content and finance roles cannot view entries', function (string $role): void {
    app(LtsAuthorizationSynchronizer::class)->sync();
    $this->actingAs(entryUserForRole($role), 'lts')->get('/lts/entries')->assertForbidden();
})->with(['content-admin', 'finance-admin']);

test('entries view permission is read only', function (): void {
    app(LtsAuthorizationSynchronizer::class)->sync();
    $entry = entryForAccessChecks();
    $viewer = LtsUser::factory()->create();
    $permissionRole = LtsRole::factory()->create();
    $permissionRole->permissions()->attach(LtsPermission::query()->where('key', 'entries.view')->value('id'));
    $viewer->roles()->attach($permissionRole->getKey());
    $this->actingAs($viewer, 'lts')->get('/lts/entries')->assertOk();
    $this->get("/lts/entries/{$entry->getKey()}/edit")->assertForbidden();
});

function entryForAccessChecks(): CompetitionEntry
{
    $competition = entryCompetitionInRegistration();
    $category = CompetitionCategory::factory()->for($competition)->create();

    return competitionEntryDraft($competition, $category, 'Akses Tim');
}

function entryUserForRole(string $roleKey): LtsUser
{
    $actor = LtsUser::factory()->create();
    $actor->roles()->attach(LtsRole::query()->where('key', $roleKey)->value('id'));

    return $actor;
}

function entryCompetitionInRegistration(): Competition
{
    $competition = Competition::factory()->create();
    DB::table('competitions')->where('id', $competition->getKey())->update(['status' => CompetitionStatus::Registration->value]);

    return $competition->refresh();
}
