<?php

use App\Filament\App\Resources\Squads\Pages\ManageSquads;
use App\Filament\App\Resources\Squads\Pages\ViewManagedSquad;
use App\Filament\App\Resources\Squads\Pages\ViewSquad;
use App\Filament\App\Resources\Squads\RelationManagers\CoachAssignmentsRelationManager;
use App\Filament\App\Resources\Squads\RelationManagers\StudentMembershipsRelationManager;
use App\Models\AgeClass;
use App\Models\CoachProfile;
use App\Models\CoachSquadAssignment;
use App\Models\Employee;
use App\Models\Role;
use App\Models\Squad;
use App\Models\Student;
use App\Models\StudentSquadMembership;
use App\Models\Tenant;
use App\Models\User;
use Filament\Actions\CreateAction;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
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
    $this->actingAs($this->admin);
    Filament::setCurrentPanel(Filament::getPanel('ssb'));
    Filament::setTenant($this->tenant);
});

test('data tim form auto generates team code when team name is updated and can create record', function (): void {
    $ageClass = AgeClass::factory()->create([
        'tenant_id' => $this->tenant->id,
        'age' => 15,
        'name' => 'Usia 15',
        'code' => 'usia_15_auto',
    ]);

    $component = Livewire::test(ManageSquads::class)
        ->mountAction(CreateAction::class)
        ->fillForm([
            'age_class_id' => $ageClass->id,
            'name' => 'Tim Utama',
            'is_active' => true,
        ]);

    $generatedCode = $component->get('mountedActions.0.data.code');

    expect($generatedCode)->toBeString()
        ->and($generatedCode)->toStartWith('tim_utama_');

    $component
        ->callMountedAction()
        ->assertHasNoFormErrors()
        ->assertNotified();

    $squad = Squad::query()
        ->where('tenant_id', $this->tenant->id)
        ->where('name', 'Tim Utama')
        ->first();

    expect($squad)->not->toBeNull()
        ->and($squad->code)->toBe($generatedCode)
        ->and($squad->age_class_id)->toBe($ageClass->id)
        ->and($squad->is_active)->toBeTrue();
});

test('data tim create generates fallback code if code is omitted and allows custom valid code', function (): void {
    $ageClass = AgeClass::factory()->create([
        'tenant_id' => $this->tenant->id,
        'age' => 16,
        'name' => 'Usia 16',
        'code' => 'usia_16_fallback',
    ]);

    Livewire::test(ManageSquads::class)
        ->callAction(CreateAction::class, [
            'age_class_id' => $ageClass->id,
            'name' => 'Tim Pelapis',
            'code' => '',
            'is_active' => true,
        ])
        ->assertHasNoFormErrors()
        ->assertNotified();

    $fallbackSquad = Squad::query()
        ->where('tenant_id', $this->tenant->id)
        ->where('name', 'Tim Pelapis')
        ->first();

    expect($fallbackSquad)->not->toBeNull()
        ->and($fallbackSquad->code)->toStartWith('tim_pelapis_');

    Livewire::test(ManageSquads::class)
        ->callAction(CreateAction::class, [
            'age_class_id' => $ageClass->id,
            'name' => 'Tim Elit',
            'code' => 'ELIT-U16_01',
            'is_active' => false,
        ])
        ->assertHasNoFormErrors()
        ->assertNotified();

    $customSquad = Squad::query()
        ->where('tenant_id', $this->tenant->id)
        ->where('code', 'ELIT-U16_01')
        ->first();

    expect($customSquad)->not->toBeNull()
        ->and($customSquad->name)->toBe('Tim Elit')
        ->and($customSquad->is_active)->toBeFalse();
});

test('data tim create and edit validate required, format, length, and duplicate code rules', function (): void {
    $ageClass = AgeClass::factory()->create([
        'tenant_id' => $this->tenant->id,
        'age' => 17,
        'name' => 'Usia 17',
        'code' => 'usia_17_validation',
    ]);

    $existingSquad = Squad::factory()->create([
        'tenant_id' => $this->tenant->id,
        'age_class_id' => $ageClass->id,
        'name' => 'Tim A',
        'code' => 'tim_a_existing',
    ]);

    Livewire::test(ManageSquads::class)
        ->callAction(CreateAction::class, [
            'age_class_id' => null,
            'name' => '',
            'code' => 'kode tidak valid!',
        ])
        ->assertHasFormErrors([
            'age_class_id' => 'required',
            'name' => 'required',
            'code' => 'alpha_dash',
        ]);

    Livewire::test(ManageSquads::class)
        ->callAction(CreateAction::class, [
            'age_class_id' => $ageClass->id,
            'name' => str_repeat('T', 101),
            'code' => 'tim_a_existing',
        ])
        ->assertHasFormErrors([
            'name' => 'max',
            'code' => 'Kode tim sudah digunakan.',
        ]);

    Livewire::test(ManageSquads::class)
        ->callAction(TestAction::make(EditAction::class)->table($existingSquad), [
            'name' => '',
            'code' => 'tim_a_existing',
        ])
        ->assertHasFormErrors([
            'name' => 'required',
        ]);
});

test('data tim edit preserves immutable code, guards age class when active students exist, and toggles status', function (): void {
    $ageClass = AgeClass::factory()->create([
        'tenant_id' => $this->tenant->id,
        'age' => 11,
        'name' => 'Usia 11',
        'code' => 'usia_11_edit',
    ]);
    $otherAgeClass = AgeClass::factory()->create([
        'tenant_id' => $this->tenant->id,
        'age' => 12,
        'name' => 'Usia 12',
        'code' => 'usia_12_edit',
    ]);
    $squad = Squad::factory()->create([
        'tenant_id' => $this->tenant->id,
        'age_class_id' => $ageClass->id,
        'name' => 'Tim Lama',
        'code' => 'tim_lama_01',
        'is_active' => true,
    ]);

    Livewire::test(ManageSquads::class)
        ->callAction(TestAction::make(EditAction::class)->table($squad), [
            'age_class_id' => $otherAgeClass->id,
            'name' => '  Tim Diperbarui  ',
            'is_active' => false,
        ])
        ->assertHasNoFormErrors()
        ->assertNotified('Data Tim berhasil diperbarui');

    $squad->refresh();

    expect($squad->name)->toBe('Tim Diperbarui')
        ->and($squad->code)->toBe('tim_lama_01')
        ->and($squad->age_class_id)->toBe($otherAgeClass->id)
        ->and($squad->is_active)->toBeFalse();

    Livewire::test(ManageSquads::class)
        ->assertTableActionVisible('activate', $squad)
        ->assertTableActionHidden('deactivate', $squad)
        ->callAction(TestAction::make('activate')->table($squad))
        ->assertNotified('Tim berhasil diaktifkan');

    expect($squad->fresh()->is_active)->toBeTrue();

    $student = Student::factory()->create([
        'tenant_id' => $this->tenant->id,
        'birth_date' => now()->subYears(12)->toDateString(),
    ]);
    StudentSquadMembership::factory()->create([
        'tenant_id' => $this->tenant->id,
        'student_id' => $student->id,
        'squad_id' => $squad->id,
        'status' => StudentSquadMembership::STATUS_ACTIVE,
    ]);

    Livewire::test(ManageSquads::class)
        ->mountAction(TestAction::make(EditAction::class)->table($squad))
        ->assertFormFieldDisabled('age_class_id')
        ->fillForm([
            'name' => 'Tim Dengan Siswa',
        ])
        ->callMountedAction()
        ->assertHasNoFormErrors()
        ->assertNotified();

    expect($squad->fresh()->name)->toBe('Tim Dengan Siswa')
        ->and($squad->fresh()->age_class_id)->toBe($otherAgeClass->id);
});

test('data tim delete row action removes unused squad and detail pages show info and edit action', function (): void {
    $ageClass = AgeClass::factory()->create([
        'tenant_id' => $this->tenant->id,
        'age' => 14,
        'name' => 'Usia 14',
        'code' => 'usia_14_detail_crud',
    ]);
    $squad = Squad::factory()->create([
        'tenant_id' => $this->tenant->id,
        'age_class_id' => $ageClass->id,
        'name' => 'Tim View Detail',
        'code' => 'tim_view_detail_14',
        'is_active' => true,
    ]);

    Livewire::test(ViewSquad::class, ['record' => $squad->getRouteKey()])
        ->assertSee('Tim View Detail')
        ->assertSee('tim_view_detail_14')
        ->assertSee('Usia 14 (U-14)')
        ->assertActionExists(EditAction::class)
        ->callAction(EditAction::class, [
            'name' => 'Tim Detail Terubah',
        ])
        ->assertHasNoFormErrors()
        ->assertNotified('Data Tim berhasil diperbarui');

    expect($squad->fresh()->name)->toBe('Tim Detail Terubah');

    Livewire::test(ViewManagedSquad::class, ['record' => $squad->getRouteKey()])
        ->assertSee('Tim Detail Terubah')
        ->assertSee('tim_view_detail_14')
        ->assertActionExists(EditAction::class);

    Livewire::test(ManageSquads::class)
        ->callAction(TestAction::make(DeleteAction::class)->table($squad))
        ->assertNotified('Data Tim berhasil dihapus');

    expect(Squad::query()->whereKey($squad->id)->exists())->toBeFalse();
});

test('squad relation managers validate dates and show danger notification instead of throwing ApiException', function (): void {
    $ageClass = AgeClass::factory()->create([
        'tenant_id' => $this->tenant->id,
        'age' => 13,
        'name' => 'Usia 13',
        'code' => 'usia_13_rel_crud',
    ]);
    $squad = Squad::factory()->create([
        'tenant_id' => $this->tenant->id,
        'age_class_id' => $ageClass->id,
    ]);
    $student = Student::factory()->create(['tenant_id' => $this->tenant->id]);
    $membership = StudentSquadMembership::factory()->create([
        'tenant_id' => $this->tenant->id,
        'student_id' => $student->id,
        'squad_id' => $squad->id,
        'starts_at' => '2026-06-10',
        'status' => StudentSquadMembership::STATUS_ACTIVE,
    ]);

    Livewire::test(StudentMembershipsRelationManager::class, [
        'ownerRecord' => $squad,
        'pageClass' => ViewSquad::class,
    ])
        ->callAction(TestAction::make('endMembership')->table($membership), [
            'ends_at' => '2026-06-05',
        ])
        ->assertHasFormErrors(['ends_at']);

    $employee = Employee::factory()->create(['tenant_id' => $this->tenant->id]);
    $coachProfile = CoachProfile::factory()->create([
        'tenant_id' => $this->tenant->id,
        'employee_id' => $employee->id,
    ]);
    $assignment = $squad->coachAssignments()->create([
        'tenant_id' => $this->tenant->id,
        'coach_profile_id' => $coachProfile->id,
        'assignment_type' => CoachSquadAssignment::TYPE_HEAD,
        'starts_at' => '2026-06-10',
        'is_active' => true,
    ]);

    Livewire::test(CoachAssignmentsRelationManager::class, [
        'ownerRecord' => $squad,
        'pageClass' => ViewSquad::class,
    ])
        ->callAction(TestAction::make('replaceCoach')->table($assignment), [
            'coach_profile_id' => $coachProfile->id,
            'starts_at' => '2026-06-15',
        ])
        ->assertNotified('Gagal mengganti pelatih');
});
