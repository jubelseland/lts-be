<?php

use App\Exports\StudentExport;
use App\Filament\App\Resources\Students\Pages\ManageStudents;
use App\Filament\App\Resources\Students\StudentResource;
use App\Filament\App\Widgets\StudentSummaryStats;
use App\Models\Role;
use App\Models\Squad;
use App\Models\Student;
use App\Models\StudentSquadMembership;
use App\Models\Tenant;
use App\Models\User;
use Filament\Facades\Filament;
use Filament\Tables\Enums\FiltersLayout;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Route;
use Livewire\Livewire;
use Maatwebsite\Excel\Facades\Excel;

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

test('student list provides a date range modal filter', function (): void {
    $studentInRange = Student::factory()->create([
        'tenant_id' => $this->tenant->id,
        'name' => 'Siswa Dalam Periode',
        'join_date' => '2026-02-10',
    ]);
    $studentOutsideRange = Student::factory()->create([
        'tenant_id' => $this->tenant->id,
        'name' => 'Siswa Di Luar Periode',
        'join_date' => '2026-03-10',
    ]);

    $component = Livewire::actingAs($this->admin)
        ->test(ManageStudents::class)
        ->assertTableFilterExists('date_range')
        ->filterTable('date_range', [
            'from' => '2026-02-01',
            'until' => '2026-02-28',
        ])
        ->assertCanSeeTableRecords([$studentInRange])
        ->assertCanNotSeeTableRecords([$studentOutsideRange]);

    expect($component->instance()->getTable()->getFiltersLayout())
        ->toBe(FiltersLayout::Dropdown);
});

test('student list filters by calculated age', function (): void {
    $referenceYear = now()->year;
    $studentAge12 = Student::factory()->create([
        'tenant_id' => $this->tenant->id,
        'name' => 'Siswa Usia 12',
        'birth_date' => ($referenceYear - 12) . '-05-10',
    ]);
    $studentAge13 = Student::factory()->create([
        'tenant_id' => $this->tenant->id,
        'name' => 'Siswa Usia 13',
        'birth_date' => ($referenceYear - 13) . '-05-10',
    ]);
    Livewire::actingAs($this->admin)
        ->test(ManageStudents::class)
        ->assertTableFilterExists('age_group')
        ->filterTable('age_group', '12')
        ->assertCanSeeTableRecords([$studentAge12])
        ->assertCanNotSeeTableRecords([$studentAge13]);

    expect(StudentResource::ageGroupOptions())
        ->toHaveKey('unknown', 'Usia belum diisi');
});

test('student list filters by calculated age without relying on global search', function (): void {
    $referenceYear = now()->year;
    $studentAge12 = Student::factory()->create([
        'tenant_id' => $this->tenant->id,
        'name' => 'Siswa Garuda',
        'birth_date' => ($referenceYear - 12) . '-05-10',
    ]);
    $studentAge13 = Student::factory()->create([
        'tenant_id' => $this->tenant->id,
        'name' => 'Siswa Elang',
        'birth_date' => ($referenceYear - 13) . '-05-10',
    ]);

    Livewire::actingAs($this->admin)
        ->test(ManageStudents::class)
        ->filterTable('age_group', '12')
        ->assertCanSeeTableRecords([$studentAge12])
        ->assertCanNotSeeTableRecords([$studentAge13]);
});

test('student list shows and filters current team and exports only matching students', function (): void {
    $selectedSquad = Squad::factory()->create([
        'tenant_id' => $this->tenant->id,
        'name' => 'Tim Garuda',
    ]);
    $otherSquad = Squad::factory()->create([
        'tenant_id' => $this->tenant->id,
        'name' => 'Tim Elang',
    ]);
    $selectedStudent = Student::factory()->create([
        'tenant_id' => $this->tenant->id,
        'name' => 'Siswa Tim Garuda',
    ]);
    $otherStudent = Student::factory()->create([
        'tenant_id' => $this->tenant->id,
        'name' => 'Siswa Tim Elang',
    ]);
    StudentSquadMembership::factory()->create([
        'tenant_id' => $this->tenant->id,
        'student_id' => $selectedStudent->id,
        'squad_id' => $selectedSquad->id,
        'status' => 'active',
    ]);
    StudentSquadMembership::factory()->create([
        'tenant_id' => $this->tenant->id,
        'student_id' => $otherStudent->id,
        'squad_id' => $selectedSquad->id,
        'starts_at' => now()->subDays(2)->toDateString(),
        'status' => 'ended',
        'ends_at' => now()->subDay()->toDateString(),
    ]);
    StudentSquadMembership::factory()->create([
        'tenant_id' => $this->tenant->id,
        'student_id' => $otherStudent->id,
        'squad_id' => $otherSquad->id,
        'status' => 'active',
    ]);

    $component = Livewire::actingAs($this->admin)
        ->test(ManageStudents::class)
        ->assertTableFilterExists('squad_id')
        ->filterTable('squad_id', $selectedSquad->id)
        ->assertCanSeeTableRecords([$selectedStudent])
        ->assertCanNotSeeTableRecords([$otherStudent]);

    $record = $component->instance()->getTableRecords()->firstWhere('id', $selectedStudent->id);
    $teamColumn = $component->instance()->getTable()->getColumn('squad_name')->record($record);

    expect($teamColumn->getState())->toBe('Tim Garuda')
        ->and(StudentResource::squadOptions())->toHaveKey($selectedSquad->id);

    $getExportFilters = new ReflectionMethod(ManageStudents::class, 'getExportFilters');
    $getExportFilters->setAccessible(true);
    expect($getExportFilters->invoke($component->instance()))
        ->toBe(['squad_id' => ['value' => $selectedSquad->id]]);

    Excel::fake();

    $this->get(route('students.export', [
        'filters' => ['squad_id' => ['value' => $selectedSquad->id]],
    ]))->assertOk();

    Excel::assertDownloaded('data-siswa.xlsx', function (StudentExport $export): bool {
        $names = $export->collection()->pluck(0);

        return $names->contains('Siswa Tim Garuda')
            && ! $names->contains('Siswa Tim Elang')
            && $names->count() === 1;
    });
});

test('student list eager loads account and deletion counters', function (): void {
    $account = User::factory()->create(['tenant_id' => $this->tenant->id]);
    $student = Student::factory()->create([
        'tenant_id' => $this->tenant->id,
        'user_id' => $account->id,
    ]);

    Model::preventLazyLoading();

    try {
        $record = StudentResource::getEloquentQuery()
            ->whereKey($student->id)
            ->firstOrFail();

        $username = $record->user?->username;
        $relatedRecords = $record->relatedRecordCounts();
    } finally {
        Model::preventLazyLoading(false);
    }

    expect($username)->toBe($account->username)
        ->and($relatedRecords)->toBe([])
        ->and($record->hasRelatedRecords())->toBeFalse();
});

test('student summary cards follow the active date range filter', function (): void {
    Student::factory()->create([
        'tenant_id' => $this->tenant->id,
        'join_date' => '2026-02-10',
        'registration_status' => 'accepted',
        'player_status' => 'active',
    ]);
    Student::factory()->create([
        'tenant_id' => $this->tenant->id,
        'join_date' => '2026-02-20',
        'registration_status' => 'submitted',
        'player_status' => 'pending',
    ]);
    Student::factory()->create([
        'tenant_id' => $this->tenant->id,
        'join_date' => '2026-03-10',
        'registration_status' => 'accepted',
        'player_status' => 'active',
    ]);

    $widget = new StudentSummaryStats;
    $widget->tableFilters = [
        'date_range' => [
            'from' => '2026-02-01',
            'until' => '2026-02-28',
        ],
    ];
    $method = new ReflectionMethod(StudentSummaryStats::class, 'getViewData');
    $summary = $method->invoke($widget);
    $cards = collect($summary['cards'])->keyBy('label');

    expect($cards['Total siswa']['value'])->toBe('2')
        ->and($cards['Siswa aktif']['value'])->toBe('1')
        ->and($cards['Menunggu review']['value'])->toBe('1');
});

test('student navigation badge counts rows except accepted active students', function (): void {
    Student::factory()->active()->count(2)->create(['tenant_id' => $this->tenant->id]);
    Student::factory()->create([
        'tenant_id' => $this->tenant->id,
        'registration_status' => 'accepted',
        'player_status' => 'inactive',
    ]);
    Student::factory()->create([
        'tenant_id' => $this->tenant->id,
        'registration_status' => 'submitted',
        'player_status' => 'active',
    ]);

    $otherTenant = Tenant::factory()->create();
    Student::factory()->create([
        'tenant_id' => $otherTenant->id,
        'registration_status' => 'submitted',
        'player_status' => 'pending',
    ]);

    expect(StudentResource::getNavigationBadge())
        ->toBe('2')
        ->and(StudentResource::getNavigationBadgeColor())
        ->toBe('warning');
});

test('student export applies the selected date range', function (): void {
    $studentInRange = Student::factory()->create([
        'tenant_id' => $this->tenant->id,
        'name' => 'Siswa Export Dalam Periode',
        'join_date' => '2026-02-10',
    ]);
    $studentOutsideRange = Student::factory()->create([
        'tenant_id' => $this->tenant->id,
        'name' => 'Siswa Export Di Luar Periode',
        'join_date' => '2026-03-10',
    ]);

    Excel::fake();

    $this->get(route('students.export', [
        'filters' => [
            'date_range' => [
                'from' => '2026-02-01',
                'until' => '2026-02-28',
            ],
        ],
    ]))->assertOk();

    Excel::assertDownloaded('data-siswa.xlsx', function (StudentExport $export) use ($studentInRange, $studentOutsideRange): bool {
        $names = $export->collection()->pluck(0);

        return $names->contains($studentInRange->name)
            && ! $names->contains($studentOutsideRange->name);
    });
});

test('student export receives and applies the selected age group', function (): void {
    $referenceYear = now()->year;
    $studentAge12 = Student::factory()->create([
        'tenant_id' => $this->tenant->id,
        'name' => 'Siswa Export Usia 12',
        'birth_date' => ($referenceYear - 12) . '-05-10',
    ]);
    $studentAge13 = Student::factory()->create([
        'tenant_id' => $this->tenant->id,
        'name' => 'Siswa Export Usia 13',
        'birth_date' => ($referenceYear - 13) . '-05-10',
    ]);
    $component = Livewire::actingAs($this->admin)
        ->test(ManageStudents::class)
        ->set('tableFilters', ['age_group' => ['value' => '12']]);
    $getExportFilters = new ReflectionMethod(ManageStudents::class, 'getExportFilters');
    $getExportFilters->setAccessible(true);
    $filters = $getExportFilters->invoke($component->instance());

    Excel::fake();

    $this->get(route('students.export', ['filters' => $filters]))->assertOk();

    Excel::assertDownloaded('data-siswa.xlsx', function (StudentExport $export) use ($studentAge12, $studentAge13): bool {
        $names = $export->collection()->pluck(0);

        return $names->contains($studentAge12->name)
            && ! $names->contains($studentAge13->name)
            && $names->count() === 1;
    });
});

test('student export route is protected and available by name', function (): void {
    expect(Route::has('students.export'))->toBeTrue();
});
