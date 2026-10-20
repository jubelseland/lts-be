<?php

use App\Exceptions\ApiException;
use App\Filament\App\Resources\AgeClasses\AgeClassResource;
use App\Filament\App\Resources\AgeClasses\Pages\ManageAgeClasses;
use App\Filament\App\Resources\Squads\Pages\ViewSquad;
use App\Filament\App\Resources\Squads\RelationManagers\CoachAssignmentHistoryRelationManager;
use App\Filament\App\Resources\Squads\RelationManagers\CoachAssignmentsRelationManager;
use App\Filament\App\Resources\Squads\RelationManagers\ProgressionRulesRelationManager;
use App\Filament\App\Resources\Squads\RelationManagers\StudentMembershipHistoryRelationManager;
use App\Filament\App\Resources\Squads\RelationManagers\StudentMembershipsRelationManager;
use App\Filament\App\Resources\Squads\SquadResource;
use App\Models\AgeClass;
use App\Models\CoachProfile;
use App\Models\CoachSquadAssignment;
use App\Models\Employee;
use App\Models\Role;
use App\Models\Squad;
use App\Models\SquadProgressionRule;
use App\Models\Student;
use App\Models\StudentSquadMembership;
use App\Models\Tenant;
use App\Models\User;
use App\Services\SquadMembershipService;
use App\Services\SquadProgressionService;
use Filament\Actions\CreateAction;
use Filament\Actions\Testing\TestAction;
use Filament\Facades\Filament;
use Livewire\Livewire;

beforeEach(function (): void {
    $this->seed();
    $this->tenant = Tenant::query()->where('slug', 'development')->firstOrFail();
    $this->admin = User::factory()->create(['tenant_id' => $this->tenant->id]);
    $this->admin->roles()->attach(Role::query()
        ->where('tenant_id', $this->tenant->id)
        ->where('code', 'admin')
        ->value('id'));
    Filament::setCurrentPanel(Filament::getPanel('ssb'));
});

test('age and squad modules use concise consistent names', function (): void {
    expect(AgeClassResource::getNavigationLabel())->toBe('Kelompok Usia')
        ->and(AgeClassResource::getModelLabel())->toBe('Kelompok Usia')
        ->and(SquadResource::getNavigationLabel())->toBe('Data Tim')
        ->and(SquadResource::getModelLabel())->toBe('Data Tim');
});

test('age class creation validates duplicate age within the tenant', function (): void {
    AgeClass::factory()->create([
        'tenant_id' => $this->tenant->id,
        'age' => 14,
    ]);

    Livewire::actingAs($this->admin)
        ->test(ManageAgeClasses::class)
        ->callAction(CreateAction::class, [
            'name' => 'Usia 14 Baru',
            'age' => 14,
            'code' => 'usia_14_baru',
            'is_active' => true,
        ])
        ->assertHasFormErrors(['age' => 'Kelompok usia dengan umur tersebut sudah digunakan.']);

    expect(AgeClass::query()->where('tenant_id', $this->tenant->id)->where('age', 14)->count())->toBe(1);
});

test('age class used by a squad cannot be deleted', function (): void {
    $ageClass = AgeClass::factory()->create(['tenant_id' => $this->tenant->id]);
    $squad = Squad::factory()->create([
        'tenant_id' => $this->tenant->id,
        'age_class_id' => $ageClass->id,
    ]);

    expect($ageClass->hasRelatedRecords())->toBeTrue()
        ->and($ageClass->deletionRestrictionMessage())
        ->toBe('Kelompok usia tidak dapat dihapus karena sudah digunakan pada tim. Nonaktifkan kelompok usia.')
        ->and(AgeClassResource::canDelete($ageClass))->toBeFalse()
        ->and(fn (): ?bool => $ageClass->delete())
        ->toThrow(LogicException::class);

    Livewire::actingAs($this->admin)
        ->test(ManageAgeClasses::class)
        ->assertTableActionVisible('delete', $squad->ageClass)
        ->assertTableActionDisabled('delete', $squad->ageClass);
});

test('age class table filters by status, age, and team usage', function (): void {
    $activeWithTeam = AgeClass::factory()->create([
        'tenant_id' => $this->tenant->id,
        'code' => 'filter_active_team_u12',
        'name' => 'Filter Aktif U12',
        'age' => 12,
        'is_active' => true,
    ]);
    $inactiveWithoutTeam = AgeClass::factory()->create([
        'tenant_id' => $this->tenant->id,
        'code' => 'filter_inactive_no_team_u13',
        'name' => 'Filter Nonaktif U13',
        'age' => 13,
        'is_active' => false,
    ]);
    $activeWithoutTeam = AgeClass::factory()->create([
        'tenant_id' => $this->tenant->id,
        'code' => 'filter_active_no_team_u14',
        'name' => 'Filter Aktif U14',
        'age' => 14,
        'is_active' => true,
    ]);
    Squad::factory()->create([
        'tenant_id' => $this->tenant->id,
        'age_class_id' => $activeWithTeam->id,
    ]);

    Livewire::actingAs($this->admin)
        ->test(ManageAgeClasses::class)
        ->assertTableFilterExists('is_active')
        ->assertTableFilterExists('age')
        ->assertTableFilterExists('squad_usage')
        ->set('tableFilters', ['is_active' => ['value' => '0']])
        ->assertCanSeeTableRecords([$inactiveWithoutTeam])
        ->assertCanNotSeeTableRecords([$activeWithTeam, $activeWithoutTeam])
        ->set('tableFilters', ['age' => ['value' => '12']])
        ->assertCanSeeTableRecords([$activeWithTeam])
        ->assertCanNotSeeTableRecords([$inactiveWithoutTeam, $activeWithoutTeam])
        ->set('tableFilters', ['squad_usage' => ['value' => 'unused']])
        ->assertCanSeeTableRecords([$inactiveWithoutTeam, $activeWithoutTeam])
        ->assertCanNotSeeTableRecords([$activeWithTeam]);
});

test('student squad membership can be assigned from the student profile', function (): void {
    $student = Student::factory()->create([
        'tenant_id' => $this->tenant->id,
        'birth_date' => now()->subYears(11)->toDateString(),
    ]);
    $squad = Squad::factory()->create([
        'tenant_id' => $this->tenant->id,
        'age_class_id' => AgeClass::factory()->create(['tenant_id' => $this->tenant->id, 'age' => 11])->id,
    ]);

    $membership = app(SquadMembershipService::class)->assign($this->admin, $student, $squad, [
        'starts_at' => '2026-09-02',
    ]);

    expect($membership->student_id)->toBe($student->id)
        ->and($membership->squad_id)->toBe($squad->id)
        ->and($membership->status)->toBe('active');
});

test('squad progression rules follow one age level at a time', function (): void {
    $age12 = AgeClass::factory()->create(['tenant_id' => $this->tenant->id, 'age' => 12, 'code' => 'u_12_progression']);
    $age13 = AgeClass::factory()->create(['tenant_id' => $this->tenant->id, 'age' => 13, 'code' => 'u_13_progression']);
    $age14 = AgeClass::factory()->create(['tenant_id' => $this->tenant->id, 'age' => 14, 'code' => 'u_14_progression']);
    $u12 = Squad::factory()->create(['tenant_id' => $this->tenant->id, 'age_class_id' => $age12->id]);
    $u13 = Squad::factory()->create(['tenant_id' => $this->tenant->id, 'age_class_id' => $age13->id]);
    $u14 = Squad::factory()->create(['tenant_id' => $this->tenant->id, 'age_class_id' => $age14->id]);
    $inactiveU13 = Squad::factory()->create([
        'tenant_id' => $this->tenant->id,
        'age_class_id' => $age13->id,
        'is_active' => false,
    ]);
    $service = app(SquadProgressionService::class);

    $rule = $service->save($this->admin, $u12, ['to_squad_id' => $u13->id]);

    expect($rule)->toBeInstanceOf(SquadProgressionRule::class)
        ->and(fn (): SquadProgressionRule => $service->save($this->admin, $u12, ['to_squad_id' => $u14->id]))
        ->toThrow(ApiException::class, 'satu tingkat usia')
        ->and(fn (): SquadProgressionRule => $service->save($this->admin, $u12, ['to_squad_id' => $inactiveU13->id]))
        ->toThrow(ApiException::class, 'aktif');
});

test('progression destination options show the target age class', function (): void {
    $this->actingAs($this->admin);

    $fromAge = AgeClass::factory()->create([
        'tenant_id' => $this->tenant->id,
        'age' => 12,
        'code' => 'u_12_label',
        'name' => 'Kelompok Usia 12',
    ]);
    $toAge = AgeClass::factory()->create([
        'tenant_id' => $this->tenant->id,
        'age' => 13,
        'code' => 'u_13_label',
        'name' => 'Kelompok Usia 13',
    ]);
    $fromSquad = Squad::factory()->create(['tenant_id' => $this->tenant->id, 'age_class_id' => $fromAge->id]);
    $toSquad = Squad::factory()->create([
        'tenant_id' => $this->tenant->id,
        'age_class_id' => $toAge->id,
        'name' => 'Tim Utama U13',
    ]);
    $inactiveToSquad = Squad::factory()->create([
        'tenant_id' => $this->tenant->id,
        'age_class_id' => $toAge->id,
        'is_active' => false,
    ]);
    $age14 = AgeClass::factory()->create([
        'tenant_id' => $this->tenant->id,
        'age' => 14,
        'code' => 'u_14_label',
    ]);
    $age14Squad = Squad::factory()->create([
        'tenant_id' => $this->tenant->id,
        'age_class_id' => $age14->id,
    ]);
    $manager = (new ReflectionMethod(ProgressionRulesRelationManager::class, 'formComponents'))
        ->getDeclaringClass()
        ->newInstanceWithoutConstructor();
    $ownerRecord = new ReflectionProperty(ProgressionRulesRelationManager::class, 'ownerRecord');
    $ownerRecord->setAccessible(true);
    $ownerRecord->setValue($manager, $fromSquad);
    $formComponentsMethod = new ReflectionMethod(ProgressionRulesRelationManager::class, 'formComponents');
    $formComponentsMethod->setAccessible(true);
    $components = $formComponentsMethod->invoke($manager);
    expect($components[0]->getOptions())
        ->toHaveKey($toSquad->id)
        ->not->toHaveKeys([$inactiveToSquad->id, $age14Squad->id]);

    expect($components[0]->getOptions())
        ->toMatchArray([$toSquad->id => 'Tim Utama U13 — Kelompok Usia 13 (U-13)']);
});

test('progression destination options hide active targets already used by the source team', function (): void {
    $this->actingAs($this->admin);

    $fromAge = AgeClass::factory()->create(['tenant_id' => $this->tenant->id, 'age' => 12, 'code' => 'u_12_duplicate_target']);
    $toAge = AgeClass::factory()->create(['tenant_id' => $this->tenant->id, 'age' => 13, 'code' => 'u_13_duplicate_target']);
    $fromSquad = Squad::factory()->create(['tenant_id' => $this->tenant->id, 'age_class_id' => $fromAge->id]);
    $selectedTarget = Squad::factory()->create(['tenant_id' => $this->tenant->id, 'age_class_id' => $toAge->id]);
    $availableTarget = Squad::factory()->create(['tenant_id' => $this->tenant->id, 'age_class_id' => $toAge->id]);

    SquadProgressionRule::factory()->create([
        'tenant_id' => $this->tenant->id,
        'from_squad_id' => $fromSquad->id,
        'to_squad_id' => $selectedTarget->id,
        'is_active' => true,
    ]);

    $manager = (new ReflectionMethod(ProgressionRulesRelationManager::class, 'formComponents'))
        ->getDeclaringClass()
        ->newInstanceWithoutConstructor();
    $ownerRecord = new ReflectionProperty(ProgressionRulesRelationManager::class, 'ownerRecord');
    $ownerRecord->setAccessible(true);
    $ownerRecord->setValue($manager, $fromSquad);
    $formComponentsMethod = new ReflectionMethod(ProgressionRulesRelationManager::class, 'formComponents');
    $formComponentsMethod->setAccessible(true);
    $components = $formComponentsMethod->invoke($manager);

    expect($components[0]->getOptions())->toBeEmpty();
});

test('progression add action is hidden while an active rule exists and returns after deletion', function (): void {
    $fromAge = AgeClass::factory()->create(['tenant_id' => $this->tenant->id, 'age' => 12, 'code' => 'u_12_add_visibility']);
    $toAge = AgeClass::factory()->create(['tenant_id' => $this->tenant->id, 'age' => 13, 'code' => 'u_13_add_visibility']);
    $fromSquad = Squad::factory()->create(['tenant_id' => $this->tenant->id, 'age_class_id' => $fromAge->id]);
    $toSquad = Squad::factory()->create(['tenant_id' => $this->tenant->id, 'age_class_id' => $toAge->id]);
    $rule = SquadProgressionRule::factory()->create([
        'tenant_id' => $this->tenant->id,
        'from_squad_id' => $fromSquad->id,
        'to_squad_id' => $toSquad->id,
        'is_active' => true,
    ]);

    $component = Livewire::actingAs($this->admin)
        ->test(ProgressionRulesRelationManager::class, [
            'ownerRecord' => $fromSquad,
            'pageClass' => ViewSquad::class,
        ])
        ->assertTableActionHidden('addRule');

    $component
        ->callAction(TestAction::make('deleteRule')->table($rule))
        ->assertTableActionVisible('addRule');
});

test('progression tab lists only students ready for the destination age', function (): void {
    $age12 = AgeClass::factory()->create(['tenant_id' => $this->tenant->id, 'age' => 12, 'code' => 'u_12_ready']);
    $age13 = AgeClass::factory()->create(['tenant_id' => $this->tenant->id, 'age' => 13, 'code' => 'u_13_ready']);
    $fromSquad = Squad::factory()->create(['tenant_id' => $this->tenant->id, 'age_class_id' => $age12->id]);
    $toSquad = Squad::factory()->create(['tenant_id' => $this->tenant->id, 'age_class_id' => $age13->id]);
    $readyStudent = Student::factory()->create([
        'tenant_id' => $this->tenant->id,
        'name' => 'Siswa Siap U13',
        'birth_date' => now()->subYears(13)->subDay()->toDateString(),
    ]);
    $notReadyStudent = Student::factory()->create([
        'tenant_id' => $this->tenant->id,
        'name' => 'Siswa Belum Sesuai U13',
        'birth_date' => now()->subYears(12)->subDay()->toDateString(),
    ]);
    foreach ([$readyStudent, $notReadyStudent] as $student) {
        $fromSquad->memberships()->create([
            'tenant_id' => $this->tenant->id,
            'student_id' => $student->id,
            'starts_at' => '2026-01-01',
            'status' => 'active',
            'source' => 'manual',
        ]);
    }
    $rule = SquadProgressionRule::factory()->create([
        'tenant_id' => $this->tenant->id,
        'from_squad_id' => $fromSquad->id,
        'to_squad_id' => $toSquad->id,
        'is_active' => true,
    ]);
    $readyStudentRowsMethod = new ReflectionMethod(ProgressionRulesRelationManager::class, 'readyStudentRows');
    $readyStudentRowsMethod->setAccessible(true);

    Livewire::actingAs($this->admin)
        ->test(ProgressionRulesRelationManager::class, [
            'ownerRecord' => $fromSquad,
            'pageClass' => ViewSquad::class,
        ])
        ->assertSee('Kelompok usia')
        ->assertTableActionVisible('manualPromotion', $rule);

    $readyStudentRows = $readyStudentRowsMethod->invoke(null, $fromSquad, $rule);

    expect($readyStudentRows)->toHaveCount(1)
        ->and($readyStudentRows[0])->toMatchArray([
            'student_name' => 'Siswa Siap U13',
            'age' => 13,
        ]);
});

test('add student form provides searchable eligible student options', function (): void {
    $age12 = AgeClass::factory()->create([
        'tenant_id' => $this->tenant->id,
        'age' => 12,
        'code' => 'u_12_search_students',
    ]);
    $squad = Squad::factory()->create([
        'tenant_id' => $this->tenant->id,
        'age_class_id' => $age12->id,
    ]);
    $manager = (new ReflectionMethod(StudentMembershipsRelationManager::class, 'formSchema'))
        ->getDeclaringClass()
        ->newInstanceWithoutConstructor();
    $ownerRecord = new ReflectionProperty(StudentMembershipsRelationManager::class, 'ownerRecord');
    $ownerRecord->setAccessible(true);
    $ownerRecord->setValue($manager, $squad);
    $formSchemaMethod = new ReflectionMethod(StudentMembershipsRelationManager::class, 'formSchema');
    $formSchemaMethod->setAccessible(true);
    $components = $formSchemaMethod->invoke($manager);

    expect($components[0]->isSearchable())->toBeTrue();
});

test('squad student relation managers separate active students from history', function (): void {
    $squad = Squad::factory()->create(['tenant_id' => $this->tenant->id]);
    $activeStudent = Student::factory()->create(['tenant_id' => $this->tenant->id, 'name' => 'Siswa Aktif']);
    $historyStudent = Student::factory()->create(['tenant_id' => $this->tenant->id, 'name' => 'Siswa Riwayat']);
    $activeMembership = $squad->memberships()->create([
        'tenant_id' => $this->tenant->id,
        'student_id' => $activeStudent->id,
        'starts_at' => '2026-01-01',
        'status' => StudentSquadMembership::STATUS_ACTIVE,
        'source' => 'manual',
    ]);
    $historyMembership = $squad->memberships()->create([
        'tenant_id' => $this->tenant->id,
        'student_id' => $historyStudent->id,
        'starts_at' => '2025-01-01',
        'ends_at' => '2025-12-31',
        'status' => StudentSquadMembership::STATUS_ENDED,
        'source' => 'manual',
    ]);

    Livewire::actingAs($this->admin)
        ->test(StudentMembershipsRelationManager::class, [
            'ownerRecord' => $squad,
            'pageClass' => ViewSquad::class,
        ])
        ->assertCanSeeTableRecords([$activeMembership])
        ->assertCanNotSeeTableRecords([$historyMembership]);

    Livewire::actingAs($this->admin)
        ->test(StudentMembershipHistoryRelationManager::class, [
            'ownerRecord' => $squad,
            'pageClass' => ViewSquad::class,
        ])
        ->assertCanSeeTableRecords([$historyMembership])
        ->assertCanNotSeeTableRecords([$activeMembership]);
});

test('squad coach relation managers separate active coaches from history', function (): void {
    $squad = Squad::factory()->create(['tenant_id' => $this->tenant->id]);
    $activeCoach = CoachProfile::factory()->create([
        'tenant_id' => $this->tenant->id,
        'employee_id' => Employee::factory()->create(['tenant_id' => $this->tenant->id])->id,
    ]);
    $historyCoach = CoachProfile::factory()->create([
        'tenant_id' => $this->tenant->id,
        'employee_id' => Employee::factory()->create(['tenant_id' => $this->tenant->id])->id,
    ]);
    $activeAssignment = $squad->coachAssignments()->create([
        'tenant_id' => $this->tenant->id,
        'coach_profile_id' => $activeCoach->id,
        'assignment_type' => CoachSquadAssignment::TYPE_HEAD,
        'starts_at' => '2026-01-01',
        'is_active' => true,
    ]);
    $historyAssignment = $squad->coachAssignments()->create([
        'tenant_id' => $this->tenant->id,
        'coach_profile_id' => $historyCoach->id,
        'assignment_type' => CoachSquadAssignment::TYPE_HEAD,
        'starts_at' => '2025-01-01',
        'ends_at' => '2025-12-31',
        'is_active' => false,
    ]);

    Livewire::actingAs($this->admin)
        ->test(CoachAssignmentsRelationManager::class, [
            'ownerRecord' => $squad,
            'pageClass' => ViewSquad::class,
        ])
        ->assertCanSeeTableRecords([$activeAssignment])
        ->assertCanNotSeeTableRecords([$historyAssignment]);

    Livewire::actingAs($this->admin)
        ->test(CoachAssignmentHistoryRelationManager::class, [
            'ownerRecord' => $squad,
            'pageClass' => ViewSquad::class,
        ])
        ->assertCanSeeTableRecords([$historyAssignment])
        ->assertCanNotSeeTableRecords([$activeAssignment]);
});

test('progression tab can manually promote selected students through an active rule', function (): void {
    $age12 = AgeClass::factory()->create(['tenant_id' => $this->tenant->id, 'age' => 12, 'code' => 'u_12_manual']);
    $age13 = AgeClass::factory()->create(['tenant_id' => $this->tenant->id, 'age' => 13, 'code' => 'u_13_manual']);
    $fromSquad = Squad::factory()->create(['tenant_id' => $this->tenant->id, 'age_class_id' => $age12->id]);
    $toSquad = Squad::factory()->create(['tenant_id' => $this->tenant->id, 'age_class_id' => $age13->id]);
    $student = Student::factory()->create([
        'tenant_id' => $this->tenant->id,
        'birth_date' => now()->subYears(13)->subDay()->toDateString(),
    ]);
    $membership = $fromSquad->memberships()->create([
        'tenant_id' => $this->tenant->id,
        'student_id' => $student->id,
        'starts_at' => '2026-01-01',
        'status' => 'active',
        'source' => 'manual',
    ]);
    $rule = SquadProgressionRule::factory()->create([
        'tenant_id' => $this->tenant->id,
        'from_squad_id' => $fromSquad->id,
        'to_squad_id' => $toSquad->id,
        'is_active' => true,
    ]);

    Livewire::actingAs($this->admin)
        ->test(ProgressionRulesRelationManager::class, [
            'ownerRecord' => $fromSquad,
            'pageClass' => ViewSquad::class,
        ])
        ->assertTableActionVisible('manualPromotion', $rule)
        ->callAction(TestAction::make('manualPromotion')->table($rule), [
            'student_ids' => [$student->id],
            'starts_at' => '2026-09-23',
            'notes' => 'Backup kenaikan tahunan',
        ])
        ->assertNotified();

    expect($membership->refresh()->status)->toBe('ended')
        ->and($membership->ends_at?->toDateString())->toBe('2026-09-23')
        ->and($toSquad->memberships()->where('student_id', $student->id)->where('status', 'active')->value('source'))
        ->toBe('promotion')
        ->and($toSquad->memberships()->where('student_id', $student->id)->where('status', 'active')->value('notes'))
        ->toBe('Backup kenaikan tahunan');
});

test('example', function () {
    $response = $this->get('/');

    $response->assertStatus(200);
});
