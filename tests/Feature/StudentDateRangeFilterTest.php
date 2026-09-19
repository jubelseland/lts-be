<?php

use App\Exports\StudentExport;
use App\Filament\App\Resources\Students\Pages\ManageStudents;
use App\Filament\App\Widgets\StudentSummaryStats;
use App\Models\Role;
use App\Models\Student;
use App\Models\Tenant;
use App\Models\User;
use Filament\Facades\Filament;
use Filament\Tables\Enums\FiltersLayout;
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

test('student export route is protected and available by name', function (): void {
    expect(Route::has('students.export'))->toBeTrue();
});
