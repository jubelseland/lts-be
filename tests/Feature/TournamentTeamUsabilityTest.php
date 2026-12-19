<?php

use App\Enums\CompetitionEntryStatus;
use App\Enums\TournamentTeamReadinessState;
use App\Filament\App\Resources\TournamentTeams\Pages\ManageTournamentTeams;
use App\Filament\App\Resources\TournamentTeams\Pages\ViewTournamentTeam;
use App\Filament\App\Resources\TournamentTeams\RelationManagers\TournamentRostersRelationManager;
use App\Filament\App\Resources\TournamentTeams\TournamentTeamResource;
use App\Filament\App\Widgets\TournamentTeamSummaryStats;
use App\Models\AgeClass;
use App\Models\CompetitionEntry;
use App\Models\Role;
use App\Models\Student;
use App\Models\Tenant;
use App\Models\TournamentRoster;
use App\Models\TournamentTeam;
use App\Models\User;
use App\Services\TournamentTeamReadiness;
use Filament\Facades\Filament;
use Illuminate\Support\Carbon;
use Livewire\Livewire;

function usabilityTenantAdmin(Tenant $tenant): User
{
    $user = User::factory()->create(['tenant_id' => $tenant->getKey()]);
    $role = Role::query()->firstOrCreate(
        ['tenant_id' => $tenant->getKey(), 'code' => 'admin'],
        ['name' => 'Administrator', 'is_system' => true],
    );
    $user->roles()->attach($role->getKey());
    Filament::setCurrentPanel(Filament::getPanel('ssb'));

    return $user;
}

function usabilityAgeClass(Tenant $tenant, int $age = 12): AgeClass
{
    return AgeClass::query()->create([
        'tenant_id' => $tenant->getKey(),
        'code' => "U{$age}",
        'name' => "Kelompok Usia U{$age}",
        'age' => $age,
        'is_active' => true,
    ]);
}

function usabilityStudent(Tenant $tenant, int $age = 12, array $overrides = []): Student
{
    return Student::factory()->create([
        'tenant_id' => $tenant->getKey(),
        'birth_date' => Carbon::create((int) now()->year - $age, 6, 10)->toDateString(),
        'registration_status' => 'accepted',
        'player_status' => 'active',
        ...$overrides,
    ]);
}

function usabilityRoster(TournamentTeam $team, Student $student, User $admin, ?string $jersey = null): TournamentRoster
{
    return TournamentRoster::query()->create([
        'tenant_id' => $team->tenant_id,
        'tournament_team_id' => $team->getKey(),
        'student_id' => $student->getKey(),
        'jersey_number' => $jersey,
        'assigned_by' => $admin->getKey(),
        'assigned_at' => now(),
    ]);
}

test('creating a team sends the operator straight to its player list', function (): void {
    $tenant = Tenant::factory()->create();
    $admin = usabilityTenantAdmin($tenant);
    $ageClass = usabilityAgeClass($tenant);

    Livewire::actingAs($admin)
        ->test(ManageTournamentTeams::class)
        ->mountAction('create')
        ->fillForm(['name' => 'Tim Alur Baru', 'age_class_id' => $ageClass->getKey()])
        ->callMountedAction()
        ->assertHasNoActionErrors()
        ->assertRedirect(TournamentTeamResource::getUrl('view', [
            'record' => TournamentTeam::query()->where('name', 'Tim Alur Baru')->firstOrFail(),
        ]));
});

test('creating another team stays on the list, notifies, and trims the typed name', function (): void {
    $tenant = Tenant::factory()->create();
    $admin = usabilityTenantAdmin($tenant);
    $ageClass = usabilityAgeClass($tenant);

    Livewire::actingAs($admin)
        ->test(ManageTournamentTeams::class)
        ->mountAction('create')
        ->fillForm(['name' => '  Tim Pertama  ', 'age_class_id' => $ageClass->getKey()])
        ->callMountedAction(['another' => true])
        ->assertHasNoActionErrors()
        ->assertNotified('Tim kompetisi dibuat. Silakan isi tim berikutnya.')
        ->assertNoRedirect();

    expect(TournamentTeam::query()->where('tenant_id', $tenant->getKey())->pluck('name')->all())->toBe(['Tim Pertama']);
});

test('the team name is suggested from the academy and age group when left blank', function (): void {
    $tenant = Tenant::factory()->create(['name' => 'SSB Garuda Muda']);
    $admin = usabilityTenantAdmin($tenant);
    $ageClass = usabilityAgeClass($tenant);

    Livewire::actingAs($admin)
        ->test(ManageTournamentTeams::class)
        ->mountAction('create')
        ->fillForm(['age_class_id' => $ageClass->getKey()])
        ->assertActionDataSet(['name' => 'SSB Garuda Muda U12']);
});

test('a suggested name never overwrites a name the operator already typed', function (): void {
    $tenant = Tenant::factory()->create(['name' => 'SSB Garuda Muda']);
    $admin = usabilityTenantAdmin($tenant);
    $ageClass = usabilityAgeClass($tenant);

    Livewire::actingAs($admin)
        ->test(ManageTournamentTeams::class)
        ->mountAction('create')
        ->fillForm(['name' => 'Nama Pilihan Saya'])
        ->fillForm(['age_class_id' => $ageClass->getKey()])
        ->assertActionDataSet(['name' => 'Nama Pilihan Saya']);
});

test('two teams of one academy cannot share a name but another academy may reuse it', function (): void {
    $tenant = Tenant::factory()->create();
    $admin = usabilityTenantAdmin($tenant);
    $ageClass = usabilityAgeClass($tenant);
    TournamentTeam::factory()->create(['tenant_id' => $tenant->getKey(), 'age_class_id' => $ageClass->getKey(), 'name' => 'Tim Kembar']);
    $otherTenant = Tenant::factory()->create();
    TournamentTeam::factory()->create(['tenant_id' => $otherTenant->getKey(), 'name' => 'Tim Lain SSB']);

    Livewire::actingAs($admin)
        ->test(ManageTournamentTeams::class)
        ->mountAction('create')
        ->fillForm(['name' => 'Tim Kembar', 'age_class_id' => $ageClass->getKey()])
        ->callMountedAction()
        ->assertHasActionErrors(['name' => 'unique']);

    Livewire::actingAs($admin)
        ->test(ManageTournamentTeams::class)
        ->mountAction('create')
        ->fillForm(['name' => 'Tim Lain SSB', 'age_class_id' => $ageClass->getKey()])
        ->callMountedAction()
        ->assertHasNoActionErrors();
});

test('a team already registered to a competition has its name and age group locked', function (): void {
    $tenant = Tenant::factory()->create();
    $admin = usabilityTenantAdmin($tenant);
    $ageClass = usabilityAgeClass($tenant);
    $team = TournamentTeam::factory()->create(['tenant_id' => $tenant->getKey(), 'age_class_id' => $ageClass->getKey(), 'name' => 'Tim Terdaftar']);
    CompetitionEntry::factory()->create(['tenant_id' => $tenant->getKey(), 'tournament_team_id' => $team->getKey(), 'status' => CompetitionEntryStatus::Submitted]);

    expect(TournamentTeamResource::isRegistered($team))->toBeTrue();

    Livewire::actingAs($admin)
        ->test(ManageTournamentTeams::class)
        ->mountTableAction('edit', $team)
        ->assertFormFieldIsDisabled('name')
        ->assertFormFieldIsDisabled('age_class_id');
});

test('a team that was never registered can be deleted together with its player list but students stay', function (): void {
    $tenant = Tenant::factory()->create();
    $admin = usabilityTenantAdmin($tenant);
    $team = TournamentTeam::factory()->create(['tenant_id' => $tenant->getKey(), 'age_class_id' => usabilityAgeClass($tenant)->getKey(), 'name' => 'Tim Sementara']);
    $student = usabilityStudent($tenant);
    usabilityRoster($team, $student, $admin, '5');

    Livewire::actingAs($admin)
        ->test(ManageTournamentTeams::class)
        ->callTableAction('delete', $team)
        ->assertHasNoTableActionErrors();

    expect(TournamentTeam::query()->whereKey($team->getKey())->exists())->toBeFalse()
        ->and(TournamentRoster::query()->where('tournament_team_id', $team->getKey())->exists())->toBeFalse()
        ->and(Student::query()->whereKey($student->getKey())->exists())->toBeTrue();
});

test('a registered team cannot be deleted from the list', function (): void {
    $tenant = Tenant::factory()->create();
    $admin = usabilityTenantAdmin($tenant);
    $team = TournamentTeam::factory()->create(['tenant_id' => $tenant->getKey(), 'age_class_id' => usabilityAgeClass($tenant)->getKey()]);
    CompetitionEntry::factory()->create(['tenant_id' => $tenant->getKey(), 'tournament_team_id' => $team->getKey(), 'status' => CompetitionEntryStatus::Approved]);

    Livewire::actingAs($admin)
        ->test(ManageTournamentTeams::class)
        ->assertTableActionHidden('delete', $team);
});

test('team readiness separates empty, ready and needs-fix teams and names the problem player', function (): void {
    $tenant = Tenant::factory()->create();
    $admin = usabilityTenantAdmin($tenant);
    $ageClass = usabilityAgeClass($tenant);
    $team = TournamentTeam::factory()->create(['tenant_id' => $tenant->getKey(), 'age_class_id' => $ageClass->getKey()]);
    $service = app(TournamentTeamReadiness::class);

    expect($service->summary($team->fresh())['state'])->toBe(TournamentTeamReadinessState::Empty);

    $good = usabilityStudent($tenant, 12, ['name' => 'Pemain Lengkap']);
    usabilityRoster($team, $good, $admin);

    expect($service->summary($team->fresh())['state'])->toBe(TournamentTeamReadinessState::Ready);

    $tooOld = usabilityStudent($tenant, 14, ['name' => 'Pemain Kelebihan Usia']);
    $tooOldRoster = usabilityRoster($team, $tooOld, $admin);
    $summary = $service->summary($team->fresh());

    expect($summary['state'])->toBe(TournamentTeamReadinessState::NeedsFix)
        ->and($summary['issues'])->toHaveCount(1)
        ->and($summary['issues'][(string) $tooOldRoster->getKey()])->toContain('usianya tidak sesuai');

    $inactive = usabilityStudent($tenant, 12, ['player_status' => 'inactive']);
    usabilityRoster($team, $inactive, $admin);

    expect($service->summary($team->fresh())['issues'])->toHaveCount(2);

    $noAgeTeam = TournamentTeam::factory()->create(['tenant_id' => $tenant->getKey(), 'age_class_id' => null, 'squad_id' => null]);

    expect($service->summary($noAgeTeam)['state'])->toBe(TournamentTeamReadinessState::NoAgeClass);
});

test('the team list shows readiness, player count and where the team is registered', function (): void {
    $tenant = Tenant::factory()->create();
    $admin = usabilityTenantAdmin($tenant);
    $ageClass = usabilityAgeClass($tenant);
    $emptyTeam = TournamentTeam::factory()->create(['tenant_id' => $tenant->getKey(), 'age_class_id' => $ageClass->getKey(), 'name' => 'Tim Kosong']);
    $readyTeam = TournamentTeam::factory()->create(['tenant_id' => $tenant->getKey(), 'age_class_id' => $ageClass->getKey(), 'name' => 'Tim Siap']);
    usabilityRoster($readyTeam, usabilityStudent($tenant), $admin, '1');
    $entry = CompetitionEntry::factory()->create(['tenant_id' => $tenant->getKey(), 'tournament_team_id' => $readyTeam->getKey(), 'status' => CompetitionEntryStatus::Submitted]);

    Livewire::actingAs($admin)
        ->test(ManageTournamentTeams::class)
        ->assertCanSeeTableRecords([$emptyTeam, $readyTeam])
        ->assertSee('Belum ada pemain')
        ->assertSee('Siap didaftarkan')
        ->assertSee($entry->category->competition->name)
        ->assertSee('Belum didaftarkan')
        ->filterTable('registered', true)
        ->assertCanSeeTableRecords([$readyTeam])
        ->assertCanNotSeeTableRecords([$emptyTeam])
        ->filterTable('registered', false)
        ->assertCanSeeTableRecords([$emptyTeam])
        ->assertCanNotSeeTableRecords([$readyTeam]);
});

test('the team list can be filtered by age group', function (): void {
    $tenant = Tenant::factory()->create();
    $admin = usabilityTenantAdmin($tenant);
    $u12 = usabilityAgeClass($tenant, 12);
    $u14 = usabilityAgeClass($tenant, 14);
    $teamU12 = TournamentTeam::factory()->create(['tenant_id' => $tenant->getKey(), 'age_class_id' => $u12->getKey()]);
    $teamU14 = TournamentTeam::factory()->create(['tenant_id' => $tenant->getKey(), 'age_class_id' => $u14->getKey()]);

    Livewire::actingAs($admin)
        ->test(ManageTournamentTeams::class)
        ->filterTable('age_class', $u14->getKey())
        ->assertCanSeeTableRecords([$teamU14])
        ->assertCanNotSeeTableRecords([$teamU12]);
});

test('the summary cards count teams, ready teams, teams needing work and registered teams', function (): void {
    $tenant = Tenant::factory()->create();
    $admin = usabilityTenantAdmin($tenant);
    $ageClass = usabilityAgeClass($tenant);
    TournamentTeam::factory()->create(['tenant_id' => $tenant->getKey(), 'age_class_id' => $ageClass->getKey()]);
    $readyTeam = TournamentTeam::factory()->create(['tenant_id' => $tenant->getKey(), 'age_class_id' => $ageClass->getKey()]);
    usabilityRoster($readyTeam, usabilityStudent($tenant), $admin, '1');
    CompetitionEntry::factory()->create(['tenant_id' => $tenant->getKey(), 'tournament_team_id' => $readyTeam->getKey(), 'status' => CompetitionEntryStatus::Submitted]);
    TournamentTeam::factory()->create(['tenant_id' => Tenant::factory()->create()->getKey()]);

    Livewire::actingAs($admin)
        ->test(TournamentTeamSummaryStats::class)
        ->assertSeeInOrder(['Tim kompetisi', '2', '1 pemain di seluruh tim', 'Siap didaftarkan', '1', 'Perlu dilengkapi', '1', 'Sudah didaftarkan', '1']);
});

test('the team page summarises the team and warns that registered data will not change', function (): void {
    $tenant = Tenant::factory()->create();
    $admin = usabilityTenantAdmin($tenant);
    $ageClass = usabilityAgeClass($tenant);
    $team = TournamentTeam::factory()->create(['tenant_id' => $tenant->getKey(), 'age_class_id' => $ageClass->getKey(), 'name' => 'Tim Ringkasan']);
    usabilityRoster($team, usabilityStudent($tenant), $admin, '1');
    $birthYear = (int) now()->year - 12;

    Livewire::actingAs($admin)
        ->test(ViewTournamentTeam::class, ['record' => $team->getKey()])
        ->assertSee('Ringkasan tim')
        ->assertSee('Siap didaftarkan')
        ->assertSee('1 pemain')
        ->assertSee("lahir tahun {$birthYear}")
        ->assertSee('Belum didaftarkan ke kompetisi')
        ->assertDontSee('tidak mengubah data pendaftaran yang sudah dikirim');

    CompetitionEntry::factory()->create(['tenant_id' => $tenant->getKey(), 'tournament_team_id' => $team->getKey(), 'status' => CompetitionEntryStatus::Submitted]);

    Livewire::actingAs($admin)
        ->test(ViewTournamentTeam::class, ['record' => $team->getKey()])
        ->assertSee('tidak mengubah data pendaftaran yang sudah dikirim');
});

test('jersey numbers must be whole numbers from 1 to 99 and are stored without leading zeros', function (): void {
    $tenant = Tenant::factory()->create();
    $admin = usabilityTenantAdmin($tenant);
    $team = TournamentTeam::factory()->create(['tenant_id' => $tenant->getKey(), 'age_class_id' => usabilityAgeClass($tenant)->getKey()]);
    $student = usabilityStudent($tenant);

    foreach (['0', '100', '150', 'A10', '7.5'] as $invalid) {
        Livewire::actingAs($admin)
            ->test(TournamentRostersRelationManager::class, ['ownerRecord' => $team, 'pageClass' => ViewTournamentTeam::class])
            ->callTableAction('addRoster', data: ['student_id' => $student->getKey(), 'jersey_number' => $invalid])
            ->assertHasTableActionErrors(['jersey_number']);
    }

    expect($team->rosters()->count())->toBe(0);

    Livewire::actingAs($admin)
        ->test(TournamentRostersRelationManager::class, ['ownerRecord' => $team, 'pageClass' => ViewTournamentTeam::class])
        ->callTableAction('addRoster', data: ['student_id' => $student->getKey(), 'jersey_number' => '07'])
        ->assertHasNoTableActionErrors();

    expect($team->rosters()->firstOrFail()->jersey_number)->toBe('7');
});

test('07 and 7 are treated as the same jersey number', function (): void {
    $tenant = Tenant::factory()->create();
    $admin = usabilityTenantAdmin($tenant);
    $team = TournamentTeam::factory()->create(['tenant_id' => $tenant->getKey(), 'age_class_id' => usabilityAgeClass($tenant)->getKey()]);
    usabilityRoster($team, usabilityStudent($tenant), $admin, '7');

    Livewire::actingAs($admin)
        ->test(TournamentRostersRelationManager::class, ['ownerRecord' => $team, 'pageClass' => ViewTournamentTeam::class])
        ->callTableAction('addRoster', data: ['student_id' => usabilityStudent($tenant)->getKey(), 'jersey_number' => '07'])
        ->assertHasTableActionErrors(['jersey_number']);
});

test('the player list is ordered by jersey number as a number with unnumbered players last', function (): void {
    $tenant = Tenant::factory()->create();
    $admin = usabilityTenantAdmin($tenant);
    $team = TournamentTeam::factory()->create(['tenant_id' => $tenant->getKey(), 'age_class_id' => usabilityAgeClass($tenant)->getKey()]);
    $ten = usabilityRoster($team, usabilityStudent($tenant), $admin, '10');
    $two = usabilityRoster($team, usabilityStudent($tenant), $admin, '2');
    $none = usabilityRoster($team, usabilityStudent($tenant), $admin, null);
    $one = usabilityRoster($team, usabilityStudent($tenant), $admin, '1');

    Livewire::actingAs($admin)
        ->test(TournamentRostersRelationManager::class, ['ownerRecord' => $team, 'pageClass' => ViewTournamentTeam::class])
        ->assertCanSeeTableRecords([$one, $two, $ten, $none], inOrder: true);
});

test('the player list flags a player who no longer meets the registration rules', function (): void {
    $tenant = Tenant::factory()->create();
    $admin = usabilityTenantAdmin($tenant);
    $team = TournamentTeam::factory()->create(['tenant_id' => $tenant->getKey(), 'age_class_id' => usabilityAgeClass($tenant)->getKey()]);
    usabilityRoster($team, usabilityStudent($tenant, 12, ['name' => 'Pemain Siap']), $admin, '1');
    usabilityRoster($team, usabilityStudent($tenant, 12, ['name' => 'Pemain Nonaktif', 'player_status' => 'inactive']), $admin, '2');

    Livewire::actingAs($admin)
        ->test(TournamentRostersRelationManager::class, ['ownerRecord' => $team, 'pageClass' => ViewTournamentTeam::class])
        ->assertSee('Siap')
        ->assertSee('Perlu diperbaiki');
});

test('several players can be taken off a team at once without touching other teams', function (): void {
    $tenant = Tenant::factory()->create();
    $admin = usabilityTenantAdmin($tenant);
    $ageClass = usabilityAgeClass($tenant);
    $team = TournamentTeam::factory()->create(['tenant_id' => $tenant->getKey(), 'age_class_id' => $ageClass->getKey()]);
    $otherTeam = TournamentTeam::factory()->create(['tenant_id' => $tenant->getKey(), 'age_class_id' => $ageClass->getKey()]);
    $first = usabilityRoster($team, usabilityStudent($tenant), $admin, '1');
    $second = usabilityRoster($team, usabilityStudent($tenant), $admin, '2');
    $kept = usabilityRoster($team, usabilityStudent($tenant), $admin, '3');
    $untouched = usabilityRoster($otherTeam, usabilityStudent($tenant), $admin, '1');

    Livewire::actingAs($admin)
        ->test(TournamentRostersRelationManager::class, ['ownerRecord' => $team, 'pageClass' => ViewTournamentTeam::class])
        ->callTableBulkAction('removeSelectedRosters', [$first, $second])
        ->assertHasNoTableBulkActionErrors();

    expect($team->rosters()->pluck('id')->all())->toBe([$kept->getKey()])
        ->and(TournamentRoster::query()->whereKey($untouched->getKey())->exists())->toBeTrue();
});

test('the player list can be filtered to players who still need a jersey number', function (): void {
    $tenant = Tenant::factory()->create();
    $admin = usabilityTenantAdmin($tenant);
    $team = TournamentTeam::factory()->create(['tenant_id' => $tenant->getKey(), 'age_class_id' => usabilityAgeClass($tenant)->getKey()]);
    $numbered = usabilityRoster($team, usabilityStudent($tenant), $admin, '9');
    $unnumbered = usabilityRoster($team, usabilityStudent($tenant), $admin, null);

    Livewire::actingAs($admin)
        ->test(TournamentRostersRelationManager::class, ['ownerRecord' => $team, 'pageClass' => ViewTournamentTeam::class])
        ->filterTable('jersey_filled', false)
        ->assertCanSeeTableRecords([$unnumbered])
        ->assertCanNotSeeTableRecords([$numbered]);
});

test('the empty player list tells the operator which birth year can be added', function (): void {
    $tenant = Tenant::factory()->create();
    $admin = usabilityTenantAdmin($tenant);
    $team = TournamentTeam::factory()->create(['tenant_id' => $tenant->getKey(), 'age_class_id' => usabilityAgeClass($tenant)->getKey()]);
    $birthYear = (int) now()->year - 12;

    Livewire::actingAs($admin)
        ->test(TournamentRostersRelationManager::class, ['ownerRecord' => $team, 'pageClass' => ViewTournamentTeam::class])
        ->assertSee('Belum ada pemain di tim ini')
        ->assertSee("lahir tahun {$birthYear}");
});

test('a coach-scoped or other-tenant user never sees another academy team', function (): void {
    $tenant = Tenant::factory()->create();
    $admin = usabilityTenantAdmin($tenant);
    $foreignTeam = TournamentTeam::factory()->create(['tenant_id' => Tenant::factory()->create()->getKey(), 'name' => 'Tim Milik SSB Lain']);

    Livewire::actingAs($admin)
        ->test(ManageTournamentTeams::class)
        ->assertCanNotSeeTableRecords([$foreignTeam]);
});
