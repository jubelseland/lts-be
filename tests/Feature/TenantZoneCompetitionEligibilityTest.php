<?php

use Aliziodev\Wilayah\Database\Seeders\WilayahSeeder;
use Aliziodev\Wilayah\Services\CacheService;
use App\Enums\CompetitionStatus;
use App\Enums\CompetitionType;
use App\Filament\App\Pages\AvailableCompetitions;
use App\Filament\App\Pages\TenantProfile;
use App\Models\AgeClass;
use App\Models\Competition;
use App\Models\CompetitionAgeGroup;
use App\Models\CompetitionCategory;
use App\Models\LtsRegion;
use App\Models\Role;
use App\Models\Squad;
use App\Models\Student;
use App\Models\StudentSquadMembership;
use App\Models\Tenant;
use App\Models\TournamentRoster;
use App\Models\TournamentTeam;
use App\Models\User;
use App\Services\LtsZoneService;
use App\Services\TenantCompetitionRegistrationService;
use Filament\Actions\Testing\TestAction;
use Filament\Facades\Filament;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;

function makeTenantAdminUserForZoneEligibility(Tenant $tenant): User
{
    $user = User::factory()->create(['tenant_id' => $tenant->getKey()]);
    $role = Role::query()->firstOrCreate([
        'tenant_id' => $tenant->getKey(),
        'code' => 'admin',
    ], [
        'name' => 'Administrator',
        'is_system' => true,
    ]);
    $user->roles()->attach($role->getKey());

    return $user;
}

function makeEligibleTournamentTeam(Tenant $tenant, User $assignedBy, int $age = 12): TournamentTeam
{
    $ageClass = AgeClass::query()->firstOrCreate(
        ['tenant_id' => $tenant->getKey(), 'code' => "U{$age}"],
        ['name' => "Kelompok Usia U{$age}", 'age' => $age, 'is_active' => true],
    );
    $squad = Squad::factory()->create([
        'tenant_id' => $tenant->getKey(),
        'age_class_id' => $ageClass->getKey(),
    ]);
    $student = Student::factory()->create([
        'tenant_id' => $tenant->getKey(),
        'registration_status' => 'accepted',
        'player_status' => 'active',
    ]);
    StudentSquadMembership::query()->create([
        'tenant_id' => $tenant->getKey(),
        'student_id' => $student->getKey(),
        'squad_id' => $squad->getKey(),
        'starts_at' => now()->subMonth()->toDateString(),
        'ends_at' => null,
        'status' => StudentSquadMembership::STATUS_ACTIVE,
        'source' => 'manual',
    ]);
    $team = TournamentTeam::factory()->create([
        'tenant_id' => $tenant->getKey(),
        'squad_id' => $squad->getKey(),
        'name' => 'Tim U12 ' . $tenant->name,
    ]);
    TournamentRoster::query()->create([
        'tenant_id' => $tenant->getKey(),
        'tournament_team_id' => $team->getKey(),
        'student_id' => $student->getKey(),
        'jersey_number' => 10,
        'assigned_by' => $assignedBy->getKey(),
        'assigned_at' => now(),
    ]);

    return $team;
}

test('available competitions and registration enforce synced wilayah zone eligibility', function (): void {
    app(WilayahSeeder::class)->run();
    app(CacheService::class)->flush();

    $jabar = LtsRegion::query()->create(['name' => 'Jawa Barat', 'is_active' => true]);
    $jatim = LtsRegion::query()->create(['name' => 'Jawa Timur', 'is_active' => true]);

    $zoneBandung = app(LtsZoneService::class)->create([
        'lts_region_id' => $jabar->getKey(),
        'name' => 'Zona Bandung',
        'is_active' => true,
        'coverage' => [['province_code' => '32', 'regency_code' => '32.73']],
    ]);
    $zoneSurabaya = app(LtsZoneService::class)->create([
        'lts_region_id' => $jatim->getKey(),
        'name' => 'Zona Surabaya',
        'is_active' => true,
        'coverage' => [['province_code' => '35', 'regency_code' => '35.78']],
    ]);

    $ageGroup = CompetitionAgeGroup::factory()->create(['age' => 12, 'name' => 'U12', 'is_active' => true]);

    $bandungCompetition = Competition::factory()->create([
        'name' => 'Liga TopSkor Bandung',
        'type' => CompetitionType::League,
        'lts_region_id' => $jabar->getKey(),
        'lts_zone_id' => $zoneBandung->getKey(),
        'starts_on' => now()->addWeeks(2)->toDateString(),
    ]);
    $bandungCompetition->authorizeLifecycleTransition();
    $bandungCompetition->update(['status' => CompetitionStatus::Registration]);
    $bandungCategory = CompetitionCategory::factory()->for($bandungCompetition)->create([
        'competition_age_group_id' => $ageGroup->getKey(),
        'name' => 'U12 Bandung',
        'is_active' => true,
        'registration_fee' => 0,
    ]);

    $surabayaCompetition = Competition::factory()->create([
        'name' => 'Liga TopSkor Surabaya',
        'type' => CompetitionType::League,
        'lts_region_id' => $jatim->getKey(),
        'lts_zone_id' => $zoneSurabaya->getKey(),
        'starts_on' => now()->addWeeks(2)->toDateString(),
    ]);
    $surabayaCompetition->authorizeLifecycleTransition();
    $surabayaCompetition->update(['status' => CompetitionStatus::Registration]);
    $surabayaCategory = CompetitionCategory::factory()->for($surabayaCompetition)->create([
        'competition_age_group_id' => $ageGroup->getKey(),
        'name' => 'U12 Surabaya',
        'is_active' => true,
        'registration_fee' => 0,
    ]);

    $openCompetition = Competition::factory()->create([
        'name' => 'Liga TopSkor Nasional Terbuka',
        'type' => CompetitionType::League,
        'lts_region_id' => null,
        'lts_zone_id' => null,
        'starts_on' => now()->addWeeks(3)->toDateString(),
    ]);
    $openCompetition->authorizeLifecycleTransition();
    $openCompetition->update(['status' => CompetitionStatus::Registration]);
    CompetitionCategory::factory()->for($openCompetition)->create([
        'competition_age_group_id' => $ageGroup->getKey(),
        'name' => 'U12 Nasional',
        'is_active' => true,
        'registration_fee' => 0,
    ]);

    $tenant = Tenant::factory()->create(['name' => 'SSB Bintang', 'phone' => null]);
    $admin = makeTenantAdminUserForZoneEligibility($tenant);
    $team = makeEligibleTournamentTeam($tenant, $admin, 12);

    $this->actingAs($admin);
    Filament::setCurrentPanel(Filament::getPanel('ssb'));
    Filament::setTenant($tenant);

    Livewire::test(AvailableCompetitions::class)
        ->assertCanSeeTableRecords([$openCompetition])
        ->assertCanNotSeeTableRecords([$bandungCompetition, $surabayaCompetition]);

    expect(fn () => app(TenantCompetitionRegistrationService::class)->register($tenant, [
        'competition_id' => $surabayaCompetition->getKey(),
        'competition_category_id' => $surabayaCategory->getKey(),
        'tournament_team_id' => $team->getKey(),
    ]))->toThrow(ValidationException::class);

    Livewire::test(TenantProfile::class)
        ->fillForm([
            'name' => 'SSB Bintang Surabaya',
            'main_province_code' => '35',
            'main_regency_code' => '35.78',
            'main_district_code' => '35.78.08',
            'main_village_code' => '35.78.08.1001',
        ])
        ->callAction(TestAction::make('saveAcademyProfile')->schemaComponent(true, 'form'))
        ->assertHasNoFormErrors();

    $tenant->refresh();

    expect($tenant->main_regency_code)->toBe('35.78')
        ->and($tenant->lts_zone_id)->toBe($zoneSurabaya->getKey());

    Livewire::test(AvailableCompetitions::class)
        ->assertCanSeeTableRecords([$surabayaCompetition, $openCompetition])
        ->assertCanNotSeeTableRecords([$bandungCompetition])
        ->assertActionVisible(TestAction::make('register')->table($surabayaCompetition))
        ->assertActionVisible(TestAction::make('register')->table($openCompetition))
        ->callAction(TestAction::make('register')->table($surabayaCompetition), [
            'competition_category_id' => $surabayaCategory->getKey(),
            'tournament_team_id' => $team->getKey(),
        ])
        ->assertHasNoActionErrors()
        ->assertNotified('Pendaftaran tim berhasil dikirim.');

    expect(fn () => app(TenantCompetitionRegistrationService::class)->register($tenant, [
        'competition_id' => $bandungCompetition->getKey(),
        'competition_category_id' => $bandungCategory->getKey(),
        'tournament_team_id' => $team->getKey(),
    ]))->toThrow(ValidationException::class);

    $entry = $tenant->fresh()
        ->tournamentTeams()
        ->firstOrFail()
        ->competitionEntries()
        ->where('competition_category_id', $surabayaCategory->getKey())
        ->firstOrFail();

    expect($entry->competition_category_id)->toBe($surabayaCategory->getKey())
        ->and($entry->tenant_id)->toBe($tenant->getKey());
});

test('updating LTS zone coverage automatically syncs matching tenants', function (): void {
    app(WilayahSeeder::class)->run(['province' => '32']);
    app(CacheService::class)->flush();

    $tenant = Tenant::factory()->create([
        'main_province_code' => '32',
        'main_province' => 'Jawa Barat',
        'main_regency_code' => '32.73',
        'main_city' => 'Kota Bandung',
        'main_district_code' => '32.73.07',
        'main_district' => 'Sukajadi',
        'main_village_code' => '32.73.07.1001',
        'main_village' => 'Pasteur',
    ]);

    expect($tenant->lts_zone_id)->toBeNull();

    $region = LtsRegion::query()->create(['name' => 'Jawa Barat', 'is_active' => true]);
    $zone = app(LtsZoneService::class)->create([
        'lts_region_id' => $region->getKey(),
        'name' => 'Zona Bandung',
        'is_active' => true,
        'coverage' => [['province_code' => '32', 'regency_code' => '32.73']],
    ]);

    expect($tenant->fresh()->lts_zone_id)->toBe($zone->getKey());

    app(LtsZoneService::class)->syncCoverage($zone, []);

    expect($tenant->fresh()->lts_zone_id)->toBeNull();
});

test('registering a team whose roster contains a student who left the squad explains why instead of staying silent', function (): void {
    $ageGroup = CompetitionAgeGroup::factory()->create(['age' => 12, 'name' => 'U12', 'is_active' => true]);
    $competition = Competition::factory()->create([
        'type' => CompetitionType::League,
        'lts_region_id' => null,
        'lts_zone_id' => null,
    ]);
    $competition->authorizeLifecycleTransition();
    $competition->update(['status' => CompetitionStatus::Registration]);
    $category = CompetitionCategory::factory()->for($competition)->create([
        'competition_age_group_id' => $ageGroup->getKey(),
        'is_active' => true,
        'registration_fee' => 0,
    ]);

    $tenant = Tenant::factory()->create(['name' => 'SSB Garuda', 'phone' => null]);
    $admin = makeTenantAdminUserForZoneEligibility($tenant);
    $team = makeEligibleTournamentTeam($tenant, $admin, 12);
    StudentSquadMembership::query()->where('tenant_id', $tenant->getKey())->update([
        'ends_at' => now()->subDay()->toDateString(),
        'status' => StudentSquadMembership::STATUS_ENDED,
    ]);

    $this->actingAs($admin);
    Filament::setCurrentPanel(Filament::getPanel('ssb'));
    Filament::setTenant($tenant);

    Livewire::test(AvailableCompetitions::class)
        ->callAction(TestAction::make('register')->table($competition), [
            'competition_category_id' => $category->getKey(),
            'tournament_team_id' => $team->getKey(),
        ])
        ->assertNotified('Pendaftaran belum dapat dikirim');

    $student = $team->rosters()->with('student')->firstOrFail()->student;

    expect(fn () => app(TenantCompetitionRegistrationService::class)->register($tenant, [
        'competition_id' => $competition->getKey(),
        'competition_category_id' => $category->getKey(),
        'tournament_team_id' => $team->getKey(),
    ]))->toThrow(ValidationException::class, $student->name . ': tidak lagi tergabung di skuad')
        ->and($team->competitionEntries()->count())->toBe(0);
});
