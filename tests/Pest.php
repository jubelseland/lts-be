<?php

use Aliziodev\Wilayah\Database\Seeders\WilayahSeeder;
use Aliziodev\Wilayah\Services\CacheService;
use App\Enums\CompetitionStatus;
use App\Enums\DeploymentMode;
use App\Models\AgeClass;
use App\Models\Competition;
use App\Models\CompetitionAgeGroup;
use App\Models\CompetitionCategory;
use App\Models\CompetitionEntry;
use App\Models\LtsRole;
use App\Models\LtsUser;
use App\Models\PlatformQris;
use App\Models\PlatformSetting;
use App\Models\Role;
use App\Models\Squad;
use App\Models\Student;
use App\Models\StudentSquadMembership;
use App\Models\Tenant;
use App\Models\TenantApplication;
use App\Models\TournamentRoster;
use App\Models\TournamentTeam;
use App\Models\User;
use App\Services\CompetitionEntryLifecycleService;
use App\Services\LtsAuthorizationSynchronizer;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

// An installation migrates into SaaS mode. Tests start with no mode chosen and pick the one they cover.
uses(TestCase::class, RefreshDatabase::class)
    ->beforeEach(fn () => PlatformSetting::query()->whereKey(1)->update(['deployment_mode' => null, 'version' => 0]))
    ->in('Feature');
uses(TestCase::class)->in('Integration');
uses(TestCase::class)->in('Unit');

/**
 * The billing cycles of a plan, written as [months => price].
 *
 * @param  array<int, int>  $prices
 * @return list<array{months: int, price: int}>
 */
function cycles(array $prices): array
{
    return array_map(fn (int $months, int $price): array => ['months' => $months, 'price' => $price], array_keys($prices), $prices);
}

function enableSubscriptionBilling(): void
{
    PlatformSetting::query()->whereKey(1)->update([
        'deployment_mode' => DeploymentMode::SaaSMultiTenant->value,
    ]);
}

function tenantApplicationSuperAdmin(): LtsUser
{
    app(LtsAuthorizationSynchronizer::class)->sync();

    $user = LtsUser::factory()->create();
    $user->roles()->attach(LtsRole::query()->where('key', 'superadmin')->value('id'));

    return $user;
}

function validTenantApplicationPayload(array $overrides = []): array
{
    return array_merge([
        'academy_name' => 'SSB Garuda Muda',
        'subdomain' => 'garuda-muda',
        'contact_name' => 'Budi Santoso',
        'email' => 'budi@garudamuda.example',
        'phone' => '+6281234567890',
        'province_code' => '32',
        'regency_code' => '32.73',
        'district_code' => '32.73.07',
        'village_code' => '32.73.07.1001',
        'address' => 'Jl. Lapangan Bola No. 1',
        'website' => 'https://garudamuda.example',
        'message' => 'Kami ingin bergabung dengan Liga Top Skor.',
        'privacy_consent' => '1',
    ], $overrides);
}

function makeTenantApplication(array $overrides = []): TenantApplication
{
    $data = validTenantApplicationPayload([
        'province' => 'Jawa Barat',
        'city' => 'Kota Bandung',
        'status' => TenantApplication::STATUS_PENDING,
        ...$overrides,
    ]);
    unset($data['privacy_consent']);
    $data['privacy_consent_at'] = now();

    return TenantApplication::query()->create($data);
}

function seedTenantApplicationRegionData(): void
{
    app(WilayahSeeder::class)->run(['province' => '32']);
    app(CacheService::class)->flush();
}

function subscriptionAdmin(string $tenantId, string $roleCode = 'admin'): User
{
    $role = Role::query()->firstOrCreate(
        ['tenant_id' => $tenantId, 'code' => $roleCode],
        ['name' => ucfirst($roleCode), 'is_system' => true],
    );
    $user = User::factory()->create(['tenant_id' => $tenantId]);
    $user->roles()->sync([$role->getKey()]);

    return $user;
}

function subscriptionQris(): PlatformQris
{
    return PlatformQris::query()->create(['name' => 'QRIS Langganan', 'photo_qris' => 'platform-qris/langganan.webp', 'usages' => ['subscription']]);
}

function competitionTeamFor(CompetitionCategory $category, ?string $name = null, ?Tenant $tenant = null): TournamentTeam
{
    $age = (int) CompetitionAgeGroup::query()->whereKey($category->competition_age_group_id)->value('age');
    $tenant ??= Tenant::factory()->create();
    $ageClass = AgeClass::query()->firstOrCreate(
        ['tenant_id' => $tenant->getKey(), 'age' => $age],
        ['code' => 'U' . $age, 'name' => 'U' . $age, 'is_active' => true],
    );
    $squad = Squad::factory()->for($tenant)->create(['age_class_id' => $ageClass->getKey()]);

    return TournamentTeam::factory()->for($tenant)->create([
        'squad_id' => $squad->getKey(),
        'name' => $name ?? 'Tim ' . fake()->unique()->lexify('????'),
    ]);
}

function competitionEntryDraft(Competition $competition, CompetitionCategory $category, ?string $name = null, ?TournamentTeam $team = null): CompetitionEntry
{
    return app(CompetitionEntryLifecycleService::class)->createTeamDraft(
        $competition,
        $category,
        $team ?? competitionTeamFor($category, $name),
    );
}

/**
 * SQLite rebuilds the table when a migration changes a column and silently drops the WHERE clause of
 * the partial unique index, so restore it to match PostgreSQL where terminal entries may be retried.
 */
function restoreActiveEntryUniqueIndex(): void
{
    if (DB::connection()->getDriverName() !== 'sqlite') {
        return;
    }

    DB::statement('DROP INDEX IF EXISTS competition_entries_one_active_team');
    DB::statement("CREATE UNIQUE INDEX competition_entries_one_active_team ON competition_entries (tournament_team_id, competition_category_id) WHERE tournament_team_id IS NOT NULL AND status NOT IN ('rejected', 'withdrawn')");
}

/**
 * Create an active student that satisfies every roster eligibility rule for the entry's team.
 *
 * @param  array<string, mixed>  $attributes
 */
function competitionEligibleStudent(CompetitionEntry $entry, array $attributes = []): Student
{
    $team = $entry->tournamentTeam;
    $student = Student::factory()->active()->create(array_merge(['tenant_id' => $entry->tenant_id], $attributes));

    TournamentRoster::factory()->create([
        'tenant_id' => $entry->tenant_id,
        'tournament_team_id' => $team->getKey(),
        'student_id' => $student->getKey(),
    ]);
    StudentSquadMembership::factory()->create([
        'tenant_id' => $entry->tenant_id,
        'student_id' => $student->getKey(),
        'squad_id' => $team->squad_id,
        'starts_at' => '2020-01-01',
    ]);

    return $student;
}

function setCompetitionStatus(Competition $competition, CompetitionStatus $status): Competition
{
    DB::table('competitions')->where('id', $competition->getKey())->update(['status' => $status->value]);

    return $competition->refresh();
}
