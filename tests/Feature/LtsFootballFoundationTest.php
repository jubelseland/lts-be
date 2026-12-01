<?php

use Aliziodev\Wilayah\Database\Seeders\WilayahSeeder;
use Aliziodev\Wilayah\Services\CacheService;
use App\Enums\CompetitionStatus;
use App\Enums\CompetitionType;
use App\Models\Club;
use App\Models\ClubOfficial;
use App\Models\Competition;
use App\Models\CompetitionCategory;
use App\Models\LtsRegion;
use App\Models\LtsZone;
use App\Models\LtsZoneRegency;
use App\Models\Player;
use App\Models\PlayerClubMembership;
use App\Models\Student;
use App\Models\Tenant;
use App\Models\Tournament;
use App\Models\Venue;
use App\Services\CompetitionLifecycleService;
use App\Services\LtsZoneResolver;
use App\Services\PlayerClubMembershipService;
use App\Support\CmsMediaPolicy;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

test('clubs and players are independent identities with optional unique academy links', function (): void {
    $tenantCount = Tenant::query()->count();
    $studentCount = Student::query()->count();
    $tournamentCount = Tournament::query()->count();

    $club = Club::factory()->create(['tenant_id' => null]);
    $player = Player::factory()->create(['student_id' => null]);
    $competition = Competition::factory()->create();

    expect($club->tenant_id)->toBeNull()
        ->and(Tenant::query()->count())->toBe($tenantCount)
        ->and($player->student_id)->toBeNull()
        ->and(Student::query()->count())->toBe($studentCount)
        ->and($competition->exists)->toBeTrue()
        ->and(Tournament::query()->count())->toBe($tournamentCount);

    $tenant = Tenant::factory()->create();
    $student = Student::factory()->create();
    $club->update(['tenant_id' => $tenant->getKey()]);
    $player->update(['student_id' => $student->getKey()]);

    expect($club->fresh()->tenant->is($tenant))->toBeTrue()
        ->and($player->fresh()->student->is($student))->toBeTrue();

    expect(fn () => DB::transaction(fn () => Club::factory()->create(['tenant_id' => $tenant->getKey()])))
        ->toThrow(QueryException::class)
        ->and(fn () => DB::transaction(fn () => Player::factory()->create(['student_id' => $student->getKey()])))
        ->toThrow(QueryException::class);
});

test('football records retain stable slugs and cannot be hard deleted', function (): void {
    $club = Club::factory()->create(['name' => 'Garuda FC']);
    $competition = Competition::factory()->create(['name' => 'Liga Remaja']);
    $venue = Venue::factory()->create();

    expect($club->slug)->toBe('garuda-fc')
        ->and($competition->slug)->toBe('liga-remaja')
        ->and(fn () => $club->update(['slug' => 'renamed-club']))->toThrow(ValidationException::class)
        ->and(fn () => $competition->update(['slug' => 'renamed-competition']))->toThrow(ValidationException::class)
        ->and(fn () => $club->delete())->toThrow(ValidationException::class)
        ->and(fn () => $venue->delete())->toThrow(ValidationException::class);
});

test('club official terms reject invalid dates and retain records through deactivation', function (): void {
    $club = Club::factory()->create();
    $official = ClubOfficial::factory()->for($club)->make([
        'started_at' => '2026-05-01',
        'ended_at' => '2026-04-30',
    ]);

    expect(fn () => $official->save())->toThrow(ValidationException::class);

    $official->ended_at = '2026-06-01';
    $official->save();
    $club->update(['is_active' => false]);

    expect($club->fresh()->officials)->toHaveCount(1)
        ->and(fn () => $official->delete())->toThrow(ValidationException::class);
});

test('player membership history rejects overlap and derives the current club', function (): void {
    $player = Player::factory()->create();
    $firstClub = Club::factory()->create();
    $secondClub = Club::factory()->create();
    $memberships = app(PlayerClubMembershipService::class);

    $historic = $memberships->start($player, $firstClub, '2025-01-01');
    $memberships->end($historic, '2025-12-31');
    $current = $memberships->start($player, $secondClub, '2026-01-01');

    expect($player->fresh()->currentMembership->is($current->fresh()))->toBeTrue()
        ->and($player->fresh()->currentMembership->club->is($secondClub))->toBeTrue()
        ->and($player->fresh()->memberships)->toHaveCount(2);

    expect(fn () => $memberships->start($player, $firstClub, '2025-06-01'))
        ->toThrow(ValidationException::class);
});

test('database prevents multiple open primary memberships for one player', function (): void {
    $player = Player::factory()->create();

    PlayerClubMembership::factory()->create([
        'player_id' => $player->getKey(),
        'club_id' => Club::factory(),
        'started_at' => '2025-01-01',
        'ended_at' => null,
    ]);

    expect(fn () => DB::transaction(fn () => PlayerClubMembership::factory()->create([
        'player_id' => $player->getKey(),
        'club_id' => Club::factory(),
        'started_at' => '2025-03-01',
        'ended_at' => null,
    ])))->toThrow(QueryException::class);
});

test('competition lifecycle and geography enforce controlled values and consistent scope', function (): void {
    $region = LtsRegion::query()->create(['name' => 'Central']);
    $anotherRegion = LtsRegion::query()->create(['name' => 'East']);
    $zone = LtsZone::query()->create(['lts_region_id' => $region->getKey(), 'name' => 'Central Zone']);
    $competition = Competition::factory()->create([
        'type' => CompetitionType::League,
        'status' => CompetitionStatus::Draft,
        'lts_region_id' => $region->getKey(),
        'lts_zone_id' => $zone->getKey(),
        'starts_on' => '2026-01-01',
        'ends_on' => '2026-12-31',
    ]);

    expect($competition->type)->toBe(CompetitionType::League)
        ->and($competition->status)->toBe(CompetitionStatus::Draft);

    expect(Competition::factory()->create(['status' => CompetitionStatus::Active])->status)
        ->toBe(CompetitionStatus::Draft);

    app(CompetitionLifecycleService::class)->transition($competition, CompetitionStatus::Registration);

    expect($competition->fresh()->status)->toBe(CompetitionStatus::Registration);
    expect(fn () => app(CompetitionLifecycleService::class)->transition($competition, CompetitionStatus::Draft))
        ->toThrow(ValidationException::class);

    expect(fn () => Competition::factory()->create([
        'lts_region_id' => $anotherRegion->getKey(),
        'lts_zone_id' => $zone->getKey(),
    ]))->toThrow(ValidationException::class);

    expect(fn () => Competition::factory()->create([
        'starts_on' => '2026-12-31',
        'ends_on' => '2026-01-01',
    ]))->toThrow(ValidationException::class);
});

test('competition categories are scoped to their competition and venues reject invalid addresses', function (): void {
    $firstCompetition = Competition::factory()->create();
    $secondCompetition = Competition::factory()->create();
    $category = CompetitionCategory::factory()->for($firstCompetition)->create([
        'name' => 'U12',
        'slug' => 'u12',
        'sort_order' => 1,
    ]);

    expect($category->competition->is($firstCompetition))->toBeTrue()
        ->and(CompetitionCategory::factory()->for($secondCompetition)->create(['slug' => 'u12']))->toBeInstanceOf(CompetitionCategory::class)
        ->and(fn () => DB::transaction(fn () => CompetitionCategory::factory()->for($firstCompetition)->create(['slug' => 'u12'])))
        ->toThrow(QueryException::class);

    expect(fn () => Venue::factory()->create([
        'province_code' => '32',
        'regency_code' => '33.01',
        'district_code' => '33.01.01',
        'village_code' => '33.01.01.2001',
    ]))->toThrow(ValidationException::class);

    expect(fn () => Venue::factory()->create(['latitude' => 91]))
        ->toThrow(ValidationException::class);
});

test('club and venue accept canonical addresses and reject mismatched administrative parents', function (): void {
    app(WilayahSeeder::class)->run();
    app(CacheService::class)->flush();

    $address = [
        'province_code' => '32',
        'regency_code' => '32.73',
        'district_code' => '32.73.07',
        'village_code' => '32.73.07.1001',
        'postal_code' => '40161',
    ];

    $club = Club::factory()->create($address);
    $venue = Venue::factory()->create($address);

    expect($club->regency_code)->toBe('32.73')
        ->and($venue->village_code)->toBe('32.73.07.1001')
        ->and(fn () => Venue::factory()->create(array_replace($address, ['province_code' => '31'])))
        ->toThrow(ValidationException::class);
});

test('club zone suggestions resolve from administrative coverage without automatic assignment', function (): void {
    app(WilayahSeeder::class)->run();
    app(CacheService::class)->flush();

    $region = LtsRegion::query()->create(['name' => 'Test Region']);
    $zone = LtsZone::query()->create(['lts_region_id' => $region->getKey(), 'name' => 'Test Zone']);
    LtsZoneRegency::query()->create(['lts_zone_id' => $zone->getKey(), 'regency_code' => '32.73']);

    $club = Club::factory()->create([
        'province_code' => '32',
        'regency_code' => '32.73',
        'district_code' => '32.73.07',
        'village_code' => '32.73.07.1001',
    ]);

    expect(app(LtsZoneResolver::class)->resolveForRegency('32.73')?->is($zone))->toBeTrue()
        ->and($club->lts_zone_id)->toBeNull();
});

test('club and player media collections are single-file and follow the existing media policy', function (): void {
    $clubCollection = Club::factory()->make()->getRegisteredMediaCollections()->firstWhere('name', 'logo');
    $playerCollection = Player::factory()->make()->getRegisteredMediaCollections()->firstWhere('name', 'photo');

    expect($clubCollection?->singleFile)->toBeTrue()
        ->and($playerCollection?->singleFile)->toBeTrue()
        ->and($clubCollection?->diskName)->toBe(CmsMediaPolicy::STORAGE_DISK)
        ->and($playerCollection?->diskName)->toBe(CmsMediaPolicy::STORAGE_DISK)
        ->and(CmsMediaPolicy::MIME_TYPES)->toContain('image/jpeg', 'image/png', 'image/webp')
        ->and(CmsMediaPolicy::MAX_SIZE_KB)->toBe(5120);
});
