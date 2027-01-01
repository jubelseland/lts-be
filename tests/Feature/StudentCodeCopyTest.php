<?php

use App\Filament\App\Resources\Squads\Pages\ManageSquads;
use App\Filament\App\Resources\Students\Pages\ManageStudents;
use App\Models\Role;
use App\Models\Squad;
use App\Models\Student;
use App\Models\Tenant;
use App\Models\User;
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
});

test('student code column can be copied from the students table', function (): void {
    $student = Student::factory()->create(['tenant_id' => $this->tenant->id]);

    Livewire::test(ManageStudents::class)
        ->assertTableColumnExists('student_code', function ($column) use ($student): bool {
            return $column->hasCopyable()
                && $column->getCopyMessage($student->student_code) === 'Kode siswa disalin';
        }, $student);
});

test('panel ships a clipboard fallback for browsers without secure context', function (): void {
    $this->get('/app/students')
        ->assertOk()
        ->assertSee('window.navigator.clipboard', false)
        ->assertSee('document.execCommand(\'copy\')', false);
});

test('team code column can be copied from the teams table', function (): void {
    $squad = Squad::factory()->create(['tenant_id' => $this->tenant->id]);

    Livewire::test(ManageSquads::class)
        ->assertTableColumnExists('code', function ($column) use ($squad): bool {
            return $column->hasCopyable()
                && $column->getCopyMessage($squad->code) === 'Kode tim disalin';
        }, $squad);
});

test('students table lists the newest student first and keeps age grouping optional', function (): void {
    $oldest = Student::factory()->create(['tenant_id' => $this->tenant->id, 'birth_date' => '2010-05-01', 'created_at' => now()->subDays(3)]);
    $middle = Student::factory()->create(['tenant_id' => $this->tenant->id, 'birth_date' => '2025-05-01', 'created_at' => now()->subDays(2)]);
    $newest = Student::factory()->create(['tenant_id' => $this->tenant->id, 'birth_date' => '2008-05-01', 'created_at' => now()->subDay()]);

    $component = Livewire::test(ManageStudents::class);

    expect($component->instance()->getTable()->getDefaultGroup())->toBeNull()
        ->and($component->instance()->getTable()->getGroup('age'))->not->toBeNull()
        ->and($component->instance()->getTable()->areGroupingSettingsHidden())->toBeFalse();

    $component->assertCanSeeTableRecords([$newest, $middle, $oldest], inOrder: true);
});
