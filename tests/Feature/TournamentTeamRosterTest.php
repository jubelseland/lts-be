<?php

use App\Enums\CompetitionEntryStatus;
use App\Enums\CompetitionStatus;
use App\Enums\FootballPosition;
use App\Filament\App\Pages\AvailableCompetitions;
use App\Filament\App\Resources\TournamentTeams\Pages\ManageTournamentTeams;
use App\Filament\App\Resources\TournamentTeams\Pages\ViewTournamentTeam;
use App\Filament\App\Resources\TournamentTeams\RelationManagers\TournamentRostersRelationManager;
use App\Filament\App\Resources\TournamentTeams\TournamentTeamResource;
use App\Models\AgeClass;
use App\Models\Competition;
use App\Models\CompetitionAgeGroup;
use App\Models\CompetitionCategory;
use App\Models\CompetitionTemplate;
use App\Models\LtsUser;
use App\Models\Role;
use App\Models\Squad;
use App\Models\Student;
use App\Models\StudentSquadMembership;
use App\Models\Tenant;
use App\Models\TournamentRoster;
use App\Models\TournamentTeam;
use App\Models\User;
use App\Services\CompetitionEntryLifecycleService;
use App\Services\CompetitionLifecycleService;
use App\Services\CompetitionRosterEligibilityService;
use Database\Seeders\CompetitionTemplateSeeder;
use Filament\Actions\Testing\TestAction;
use Filament\Facades\Filament;
use Illuminate\Support\Carbon;
use Livewire\Livewire;

function makeTenantAdminForRosterTests(Tenant $tenant): User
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

test('view tournament team page renders roster relation manager and header actions', function (): void {
    $tenant = Tenant::factory()->create();
    $admin = makeTenantAdminForRosterTests($tenant);
    $ageClass = AgeClass::query()->create([
        'tenant_id' => $tenant->getKey(),
        'code' => 'U12',
        'name' => 'Kelompok Usia U12',
        'age' => 12,
        'is_active' => true,
    ]);
    $squad = Squad::factory()->create([
        'tenant_id' => $tenant->getKey(),
        'age_class_id' => $ageClass->getKey(),
        'name' => 'Skuad U12',
    ]);
    $team = TournamentTeam::factory()->create([
        'tenant_id' => $tenant->getKey(),
        'age_class_id' => $ageClass->getKey(),
        'name' => 'Tim Baru U12',
    ]);

    expect(TournamentTeamResource::getRelations())->toContain(TournamentRostersRelationManager::class);

    Filament::setCurrentPanel(Filament::getPanel('ssb'));

    Livewire::actingAs($admin)
        ->test(ViewTournamentTeam::class, ['record' => $team->getKey()])
        ->assertOk()
        ->assertSee('Kelola Roster · Tim Baru U12')
        ->assertActionExists('back')
        ->assertActionExists('edit')
        ->assertSeeLivewire(TournamentRostersRelationManager::class);
});

test('ssb admin creates tournament team by age class without squad and registers age-matched students into competition', function (): void {
    $tenant = Tenant::factory()->create();
    $admin = makeTenantAdminForRosterTests($tenant);
    $u12 = AgeClass::query()->create([
        'tenant_id' => $tenant->getKey(),
        'code' => 'U12',
        'name' => 'Kelompok Usia U12',
        'age' => 12,
        'is_active' => true,
    ]);
    Squad::factory()->create([
        'tenant_id' => $tenant->getKey(),
        'age_class_id' => $u12->getKey(),
        'name' => 'Skuad Khusus A',
    ]);

    Filament::setCurrentPanel(Filament::getPanel('ssb'));

    Livewire::actingAs($admin)
        ->test(ManageTournamentTeams::class)
        ->mountAction('create')
        ->assertFormFieldExists('age_class_id')
        ->assertFormFieldDoesNotExist('squad_id')
        ->fillForm([
            'name' => 'Garuda Kompetisi U12',
            'age_class_id' => $u12->getKey(),
        ])
        ->callMountedAction()
        ->assertHasNoActionErrors()
        ->assertSee('Garuda Kompetisi U12')
        ->assertSee('Kelompok Usia U12')
        ->assertDontSee('Skuad Khusus A');

    $team = TournamentTeam::query()
        ->where('tenant_id', $tenant->getKey())
        ->where('name', 'Garuda Kompetisi U12')
        ->firstOrFail();

    expect($team->age_class_id)->toBe($u12->getKey())
        ->and($team->squad_id)->toBeNull();

    $u12BirthDate = Carbon::create((int) now()->year - 12, 4, 15)->toDateString();
    $u14BirthDate = Carbon::create((int) now()->year - 14, 4, 15)->toDateString();

    $u12StudentWithoutSquad = Student::factory()->create([
        'tenant_id' => $tenant->getKey(),
        'name' => 'Rafi Tanpa Skuad',
        'birth_date' => $u12BirthDate,
        'registration_status' => 'accepted',
        'player_status' => 'active',
    ]);
    $u14Student = Student::factory()->create([
        'tenant_id' => $tenant->getKey(),
        'name' => 'Bima Usia Berbeda',
        'birth_date' => $u14BirthDate,
        'registration_status' => 'accepted',
        'player_status' => 'active',
    ]);

    Livewire::actingAs($admin)
        ->test(TournamentRostersRelationManager::class, [
            'ownerRecord' => $team,
            'pageClass' => ViewTournamentTeam::class,
        ])
        ->callTableAction('addRoster', data: [
            'student_id' => $u12StudentWithoutSquad->getKey(),
            'jersey_number' => '9',
        ])
        ->assertHasNoTableActionErrors()
        ->assertSee('Rafi Tanpa Skuad')
        ->callTableAction('addRoster', data: [
            'student_id' => $u14Student->getKey(),
            'jersey_number' => '11',
        ])
        ->assertHasTableActionErrors(['student_id']);

    $this->seed(CompetitionTemplateSeeder::class);
    $templateId = CompetitionTemplate::query()
        ->where('key', CompetitionTemplate::CUP_SINGLE_MATCH)
        ->valueOrFail('id');
    $competition = Competition::factory()->create(['starts_on' => now()->addWeeks(2)->toDateString()]);
    $ageGroup = CompetitionAgeGroup::query()->firstOrCreate(
        ['age' => 12],
        ['name' => 'U12', 'is_active' => true],
    );
    $category = CompetitionCategory::factory()->for($competition)->create([
        'competition_age_group_id' => $ageGroup->getKey(),
        'competition_template_id' => $templateId,
        'team_limit' => 8,
        'name' => 'U12',
        'is_active' => true,
        'registration_fee' => 0,
    ]);
    app(CompetitionLifecycleService::class)->transition($competition, CompetitionStatus::Registration);

    Livewire::actingAs($admin)
        ->test(AvailableCompetitions::class)
        ->callTableAction('register', $competition, data: [
            'competition_category_id' => $category->getKey(),
            'tournament_team_id' => $team->getKey(),
        ])
        ->assertHasNoTableActionErrors();

    $entry = $team->competitionEntries()->firstOrFail();
    $lifecycle = app(CompetitionEntryLifecycleService::class);
    $lifecycle->startReview($entry);
    $entry = $lifecycle->approve($entry, LtsUser::factory()->create());

    expect($entry->status)->toBe(CompetitionEntryStatus::Approved)
        ->and(app(CompetitionRosterEligibilityService::class)->check($entry, $u12StudentWithoutSquad)->eligible)->toBeTrue()
        ->and(app(CompetitionRosterEligibilityService::class)->check($entry, $u14Student)->eligible)->toBeFalse();
});

test('roster relation manager supports single add, bulk add, edit, jersey uniqueness, and remove', function (): void {
    $tenant = Tenant::factory()->create();
    $admin = makeTenantAdminForRosterTests($tenant);
    $ageClass = AgeClass::query()->create([
        'tenant_id' => $tenant->getKey(),
        'code' => 'U12',
        'name' => 'Kelompok Usia U12',
        'age' => 12,
        'is_active' => true,
    ]);
    $squad = Squad::factory()->create([
        'tenant_id' => $tenant->getKey(),
        'age_class_id' => $ageClass->getKey(),
        'name' => 'Skuad U12',
    ]);
    $otherSquad = Squad::factory()->create([
        'tenant_id' => $tenant->getKey(),
        'age_class_id' => $ageClass->getKey(),
        'name' => 'Skuad Lain',
    ]);

    $u12BirthDate = Carbon::create((int) now()->year - 12, 6, 10)->toDateString();
    $u14BirthDate = Carbon::create((int) now()->year - 14, 6, 10)->toDateString();

    $firstStudent = Student::factory()->create([
        'tenant_id' => $tenant->getKey(),
        'name' => 'Andi Pratama',
        'birth_date' => $u12BirthDate,
        'registration_status' => 'accepted',
        'player_status' => 'active',
    ]);
    $secondStudent = Student::factory()->create([
        'tenant_id' => $tenant->getKey(),
        'name' => 'Budi Santoso',
        'birth_date' => $u12BirthDate,
        'registration_status' => 'accepted',
        'player_status' => 'active',
    ]);
    $thirdStudent = Student::factory()->create([
        'tenant_id' => $tenant->getKey(),
        'name' => 'Cahyo Nugroho',
        'birth_date' => $u12BirthDate,
        'registration_status' => 'accepted',
        'player_status' => 'active',
    ]);
    $otherSquadSameAgeStudent = Student::factory()->create([
        'tenant_id' => $tenant->getKey(),
        'name' => 'Dodi Skuad Lain',
        'birth_date' => $u12BirthDate,
        'registration_status' => 'accepted',
        'player_status' => 'active',
    ]);
    $wrongAgeStudent = Student::factory()->create([
        'tenant_id' => $tenant->getKey(),
        'name' => 'Eko Usia U14',
        'birth_date' => $u14BirthDate,
        'registration_status' => 'accepted',
        'player_status' => 'active',
    ]);

    foreach ([$firstStudent, $secondStudent, $thirdStudent] as $student) {
        StudentSquadMembership::query()->create([
            'tenant_id' => $tenant->getKey(),
            'student_id' => $student->getKey(),
            'squad_id' => $squad->getKey(),
            'starts_at' => now()->subWeek()->toDateString(),
            'ends_at' => null,
            'status' => StudentSquadMembership::STATUS_ACTIVE,
            'source' => 'manual',
        ]);
    }

    StudentSquadMembership::query()->create([
        'tenant_id' => $tenant->getKey(),
        'student_id' => $otherSquadSameAgeStudent->getKey(),
        'squad_id' => $otherSquad->getKey(),
        'starts_at' => now()->subWeek()->toDateString(),
        'ends_at' => null,
        'status' => StudentSquadMembership::STATUS_ACTIVE,
        'source' => 'manual',
    ]);

    $team = TournamentTeam::factory()->create([
        'tenant_id' => $tenant->getKey(),
        'age_class_id' => $ageClass->getKey(),
        'name' => 'Tim Kompetisi U12',
    ]);

    Filament::setCurrentPanel(Filament::getPanel('ssb'));

    $component = Livewire::actingAs($admin)
        ->test(TournamentRostersRelationManager::class, [
            'ownerRecord' => $team,
            'pageClass' => ViewTournamentTeam::class,
        ])
        ->callTableAction('addRoster', data: [
            'student_id' => $firstStudent->getKey(),
            'jersey_number' => '10',
            'position' => FootballPosition::CenterForward->value,
            'notes' => 'Kapten tim',
        ])
        ->assertHasNoTableActionErrors()
        ->assertSee('Andi Pratama')
        ->assertSee(FootballPosition::CenterForward->getLabel());

    $firstRoster = TournamentRoster::query()
        ->where('tournament_team_id', $team->getKey())
        ->where('student_id', $firstStudent->getKey())
        ->firstOrFail();

    expect($firstRoster->jersey_number)->toBe('10')
        ->and($firstRoster->position)->toBe(FootballPosition::CenterForward->value);

    $component
        ->callTableAction('addMultipleRoster', data: [
            'student_ids' => [$secondStudent->getKey(), $thirdStudent->getKey(), $otherSquadSameAgeStudent->getKey()],
            'auto_generate_jersey' => true,
        ])
        ->assertHasNoTableActionErrors()
        ->assertSee('Budi Santoso')
        ->assertSee('Cahyo Nugroho')
        ->assertSee('Dodi Skuad Lain')
        ->assertDontSee('Eko Usia U14');

    expect($team->rosters()->count())->toBe(4);

    $secondRoster = TournamentRoster::query()
        ->where('tournament_team_id', $team->getKey())
        ->where('student_id', $secondStudent->getKey())
        ->firstOrFail();

    expect($secondRoster->jersey_number)->toBe('1');

    $component
        ->callTableAction('editRoster', record: $secondRoster, data: [
            'jersey_number' => '7',
            'position' => FootballPosition::CentralMidfielder->value,
            'notes' => 'Wakil kapten',
        ])
        ->assertHasNoTableActionErrors()
        ->assertSee(FootballPosition::CentralMidfielder->getLabel());

    expect($secondRoster->fresh()->jersey_number)->toBe('7')
        ->and($secondRoster->fresh()->position)->toBe(FootballPosition::CentralMidfielder->value);

    $component
        ->searchTable('Gelandang Tengah')
        ->assertCanSeeTableRecords([$secondRoster])
        ->assertCanNotSeeTableRecords([$firstRoster])
        ->searchTable('');

    $component
        ->callTableAction('removeRoster', record: $secondRoster)
        ->assertHasNoTableActionErrors();

    expect($team->rosters()->count())->toBe(3);

    Livewire::actingAs($admin)
        ->test(TournamentRostersRelationManager::class, [
            'ownerRecord' => $team,
            'pageClass' => ViewTournamentTeam::class,
        ])
        ->callTableAction('addRoster', data: [
            'student_id' => $secondStudent->getKey(),
            'jersey_number' => '10',
        ])
        ->assertHasTableActionErrors(['jersey_number']);

    Livewire::actingAs($admin)
        ->test(TournamentRostersRelationManager::class, [
            'ownerRecord' => $team,
            'pageClass' => ViewTournamentTeam::class,
        ])
        ->callTableAction('addRoster', data: [
            'student_id' => $secondStudent->getKey(),
            'position' => 'Posisi Bebas',
        ])
        ->assertHasTableActionErrors(['position']);

    Livewire::actingAs($admin)
        ->test(TournamentRostersRelationManager::class, [
            'ownerRecord' => $team,
            'pageClass' => ViewTournamentTeam::class,
        ])
        ->callTableAction('addMultipleRoster', data: [
            'student_ids' => [$wrongAgeStudent->getKey()],
        ])
        ->assertHasTableActionErrors(['student_ids.0']);

    expect(FootballPosition::values())->toHaveCount(19)
        ->and(FootballPosition::groupedOptions())->toHaveKeys([
            'Penjaga Gawang',
            'Pemain Bertahan (Bek)',
            'Gelandang',
            'Penyerang & Sayap',
        ]);
});

test('ssb admin adds a new age group straight from the tournament team form', function (): void {
    $tenant = Tenant::factory()->create();
    $admin = makeTenantAdminForRosterTests($tenant);
    AgeClass::query()->create([
        'tenant_id' => $tenant->getKey(),
        'code' => 'U12',
        'name' => 'Kelompok Usia U12',
        'age' => 12,
        'is_active' => true,
    ]);

    Filament::setCurrentPanel(Filament::getPanel('ssb'));

    Livewire::actingAs($admin)
        ->test(ManageTournamentTeams::class)
        ->mountAction('create')
        ->callAction(TestAction::make('createOption')->schemaComponent('age_class_id'), [
            'name' => 'Usia 14',
            'age' => 14,
        ])
        ->assertHasNoFormErrors();

    $created = AgeClass::query()->where('tenant_id', $tenant->getKey())->where('age', 14)->first();

    expect($created)->not->toBeNull()
        ->and($created->name)->toBe('Usia 14')
        ->and($created->is_active)->toBeTrue()
        ->and($created->code)->not->toBeEmpty();
});

test('adding an age group from the tournament team form rejects an age that already exists', function (): void {
    $tenant = Tenant::factory()->create();
    $admin = makeTenantAdminForRosterTests($tenant);
    AgeClass::query()->create([
        'tenant_id' => $tenant->getKey(),
        'code' => 'U12',
        'name' => 'Kelompok Usia U12',
        'age' => 12,
        'is_active' => true,
    ]);

    Filament::setCurrentPanel(Filament::getPanel('ssb'));

    Livewire::actingAs($admin)
        ->test(ManageTournamentTeams::class)
        ->mountAction('create')
        ->callAction(TestAction::make('createOption')->schemaComponent('age_class_id'), [
            'name' => 'Duplikat',
            'age' => 12,
        ]);

    expect(AgeClass::query()->where('tenant_id', $tenant->getKey())->where('age', 12)->count())->toBe(1);
});
