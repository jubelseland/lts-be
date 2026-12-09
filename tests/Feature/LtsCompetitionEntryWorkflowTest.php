<?php

use App\Enums\CompetitionEntryStatus;
use App\Enums\CompetitionStatus;
use App\Models\Club;
use App\Models\Competition;
use App\Models\CompetitionCategory;
use App\Models\CompetitionEntry;
use App\Models\LtsPermission;
use App\Models\LtsRole;
use App\Models\LtsUser;
use App\Services\CompetitionEntryLifecycleService;
use App\Services\CompetitionLifecycleService;
use App\Services\LtsAuthorizationSynchronizer;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;

test('named entries are distinct per club and category while normalized duplicates are rejected', function (): void {
    $competition = Competition::factory()->create(['status' => CompetitionStatus::Registration]);
    $category = CompetitionCategory::factory()->for($competition)->create();
    $club = Club::factory()->create();
    $entries = app(CompetitionEntryLifecycleService::class);

    $first = $entries->createDraft($competition, $category, $club, 'Binna Banua A');
    $second = $entries->createDraft($competition, $category, $club, 'Binna Banua B');

    expect($first->status)->toBe(CompetitionEntryStatus::Draft)
        ->and($first->competition->is($competition))->toBeTrue()
        ->and($second->id)->not->toBe($first->id)
        ->and($club->competitionEntries()->count())->toBe(2)
        ->and(fn () => $entries->createDraft($competition, $category, $club, '  binna   banua a  '))
        ->toThrow(ValidationException::class);
});

test('partial database uniqueness permits terminal retries and stores no duplicate competition key', function (): void {
    $competition = entryCompetitionInRegistration();
    $category = CompetitionCategory::factory()->for($competition)->create();
    $club = Club::factory()->create();
    $first = app(CompetitionEntryLifecycleService::class)->createDraft($competition, $category, $club, 'North U14');

    expect(fn () => DB::transaction(fn () => CompetitionEntry::factory()->create([
        'competition_category_id' => $category->getKey(),
        'club_id' => $club->getKey(),
        'display_name' => ' NORTH  U14 ',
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
        'club_id' => $club->getKey(),
        'display_name' => ' north u14 ',
    ]))->toBeInstanceOf(CompetitionEntry::class);
});

test('draft edits remain in their selected competition and reject a mismatched category', function (): void {
    $competition = Competition::factory()->create();
    $otherCompetition = Competition::factory()->create();
    $category = CompetitionCategory::factory()->for($competition)->create();
    $otherCategory = CompetitionCategory::factory()->for($otherCompetition)->create();
    $club = Club::factory()->create();
    $entries = app(CompetitionEntryLifecycleService::class);
    $entry = $entries->createDraft($competition, $category, $club, 'Eagles A');

    expect(fn () => $entries->updateDraft($entry, $competition, $otherCategory, $club, 'Eagles B'))
        ->toThrow(ValidationException::class);

    $updated = $entries->updateDraft($entry, $competition, $category, $club, 'Eagles B');

    expect($updated->fresh()->display_name)->toBe('Eagles B')
        ->and($updated->fresh()->competition->is($competition))->toBeTrue();
});

test('rejected entry history does not prevent a new draft with the same normalized name', function (): void {
    $competition = entryCompetitionInRegistration();
    $category = CompetitionCategory::factory()->for($competition)->create();
    $club = Club::factory()->create();
    $actor = LtsUser::factory()->create();
    $entries = app(CompetitionEntryLifecycleService::class);
    $old = $entries->createDraft($competition, $category, $club, 'North U14');
    $entries->submit($old);
    $entries->startReview($old);
    $entries->reject($old, $actor, 'Dokumen klub belum lengkap.');

    $retry = $entries->createDraft($competition, $category, $club, ' north   u14 ');

    expect($old->fresh()->status)->toBe(CompetitionEntryStatus::Rejected)
        ->and($old->fresh()->rejection_reason)->toBe('Dokumen klub belum lengkap.')
        ->and($retry->status)->toBe(CompetitionEntryStatus::Draft);
});

test('withdrawn entry history also permits a new draft with the same name', function (): void {
    $competition = entryCompetitionInRegistration();
    $category = CompetitionCategory::factory()->for($competition)->create();
    $club = Club::factory()->create();
    $entries = app(CompetitionEntryLifecycleService::class);
    $old = $entries->createDraft($competition, $category, $club, 'Harapan U12');
    $entries->withdraw($old, null, 'Draf tidak dilanjutkan.');

    $retry = $entries->createDraft($competition, $category, $club, 'HARAPAN U12');

    expect($old->fresh()->status)->toBe(CompetitionEntryStatus::Withdrawn)
        ->and($retry->status)->toBe(CompetitionEntryStatus::Draft);
});

test('only approved entries appear in the canonical participant query', function (): void {
    $competition = entryCompetitionInRegistration();
    $category = CompetitionCategory::factory()->for($competition)->create();
    $club = Club::factory()->create();
    $actor = LtsUser::factory()->create();
    $entries = app(CompetitionEntryLifecycleService::class);
    $entry = $entries->createDraft($competition, $category, $club, 'Garuda A');

    expect(fn () => $entry->forceFill(['status' => CompetitionEntryStatus::Approved])->save())
        ->toThrow(ValidationException::class);

    $entries->submit($entry);
    $entries->startReview($entry);
    $entries->approve($entry, $actor);

    expect($entry->fresh()->status)->toBe(CompetitionEntryStatus::Approved)
        ->and($entry->fresh()->reviewer->is($actor))->toBeTrue()
        ->and(CompetitionEntry::approved()->pluck('id')->all())->toBe([$entry->id]);
});

test('entry lifecycle enforces competition phase, active masters, reason requirements, and terminal states', function (): void {
    $competition = Competition::factory()->create(['status' => CompetitionStatus::Draft]);
    $category = CompetitionCategory::factory()->for($competition)->create();
    $club = Club::factory()->create();
    $actor = LtsUser::factory()->create();
    $entries = app(CompetitionEntryLifecycleService::class);
    $entry = $entries->createDraft($competition, $category, $club, 'Falcons');

    expect(fn () => $entries->submit($entry))->toThrow(ValidationException::class);

    app(CompetitionLifecycleService::class)->transition($competition, CompetitionStatus::Registration);
    $club->update(['is_active' => false]);

    expect(fn () => $entries->submit($entry))->toThrow(ValidationException::class);

    $club->update(['is_active' => true]);
    $category->update(['is_active' => false]);

    expect(fn () => $entries->submit($entry))->toThrow(ValidationException::class);

    $category->update(['is_active' => true]);
    $entries->submit($entry);
    expect(fn () => $entries->reject($entry, $actor, '  '))->toThrow(ValidationException::class);

    $entries->startReview($entry);
    $entries->reject($entry, $actor, 'Tidak memenuhi persyaratan administrasi.');

    expect($entry->fresh()->status)->toBe(CompetitionEntryStatus::Rejected)
        ->and(fn () => $entries->submit($entry))->toThrow(ValidationException::class);
});

test('competition cannot activate while entries await review but may activate after they resolve', function (): void {
    $competition = entryCompetitionInRegistration();
    $category = CompetitionCategory::factory()->for($competition)->create();
    $entry = app(CompetitionEntryLifecycleService::class)->createDraft(
        $competition,
        $category,
        Club::factory()->create(),
        'City Academy A',
    );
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
    $club = Club::factory()->create();
    $actor = LtsUser::factory()->create();
    $entries = app(CompetitionEntryLifecycleService::class);
    $entry = $entries->createDraft($competition, $category, $club, 'Withdraw Test');
    $entries->submit($entry);
    $entries->startReview($entry);
    $entries->approve($entry, $actor);
    $entries->withdraw($entry, $actor, 'Klub mengundurkan diri.');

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
    $entry = $entries->createDraft($competition, $category, Club::factory()->create(), 'North U16');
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

    $admin = entryUserForRole('competition-admin');
    $this->actingAs($admin, 'lts');
    $this->get('/lts/entries')->assertOk();
    $this->get('/lts/entries/create')->assertOk();
    $this->get('/platform/entries')->assertNotFound();
    $this->get('/app/entries')->assertNotFound();
});

test('match operators can view entries but cannot manage them', function (): void {
    app(LtsAuthorizationSynchronizer::class)->sync();
    $operator = entryUserForRole('match-operator');
    $this->actingAs($operator, 'lts');
    $this->get('/lts/entries')->assertOk();
    $this->get('/lts/entries/create')->assertForbidden();
});

test('content and finance roles cannot view entries', function (string $role): void {
    app(LtsAuthorizationSynchronizer::class)->sync();
    $this->actingAs(entryUserForRole($role), 'lts')->get('/lts/entries')->assertForbidden();
})->with(['content-admin', 'finance-admin']);

test('entries view permission is read only', function (): void {
    app(LtsAuthorizationSynchronizer::class)->sync();
    $viewer = LtsUser::factory()->create();
    $permissionRole = LtsRole::factory()->create();
    $permissionRole->permissions()->attach(LtsPermission::query()->where('key', 'entries.view')->value('id'));
    $viewer->roles()->attach($permissionRole->getKey());
    $this->actingAs($viewer, 'lts')->get('/lts/entries')->assertOk();
    $this->get('/lts/entries/create')->assertForbidden();
});

function entryUserForRole(string $roleKey): LtsUser
{
    $actor = LtsUser::factory()->create();
    $actor->roles()->attach(LtsRole::query()->where('key', $roleKey)->value('id'));

    return $actor;
}

function entryCompetitionInRegistration(): Competition
{
    $competition = Competition::factory()->create();

    return app(CompetitionLifecycleService::class)->transition($competition, CompetitionStatus::Registration);
}
