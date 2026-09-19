<?php

use App\Exports\EmployeeLeaveExport;
use App\Filament\App\Resources\EmployeeLeaves\EmployeeLeaveResource;
use App\Filament\App\Resources\EmployeeLeaves\Pages\ManageEmployeeLeaves;
use App\Filament\App\Widgets\EmployeeLeaveSummaryStats;
use App\Models\Employee;
use App\Models\EmployeeLeaveRequest;
use App\Models\Role;
use App\Models\Tenant;
use App\Models\User;
use Filament\Facades\Filament;
use Illuminate\Database\Eloquent\Builder;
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
});

test('employee leave table and summary use the selected date range', function (): void {
    $employee = Employee::factory()->create(['tenant_id' => $this->tenant->id]);
    $included = EmployeeLeaveRequest::factory()->create([
        'tenant_id' => $this->tenant->id,
        'employee_id' => $employee->id,
        'start_date' => '2030-09-01',
        'end_date' => '2030-09-12',
        'status' => 'approved',
    ]);
    $excluded = EmployeeLeaveRequest::factory()->create([
        'tenant_id' => $this->tenant->id,
        'employee_id' => $employee->id,
        'start_date' => '2030-09-21',
        'end_date' => '2030-09-22',
        'status' => 'submitted',
    ]);

    Filament::setCurrentPanel(Filament::getPanel('ssb'));

    Livewire::actingAs($this->admin)
        ->test(ManageEmployeeLeaves::class)
        ->set('tableFilters', [
            'date_range' => [
                'date_from' => '2030-09-10',
                'date_until' => '2030-09-20',
            ],
        ])
        ->assertCanSeeTableRecords([$included])
        ->assertCanNotSeeTableRecords([$excluded])
        ->assertSee('employee-leaves/export', false);

    $widget = new EmployeeLeaveSummaryStats;
    $widget->tableFilters = [
        'date_range' => [
            'date_from' => '2030-09-10',
            'date_until' => '2030-09-20',
        ],
    ];
    $stats = (new ReflectionMethod(EmployeeLeaveSummaryStats::class, 'getStats'))->invoke($widget);

    expect(collect($stats)->firstWhere(fn (object $stat): bool => $stat->getLabel() === 'Total pengajuan')->getValue())
        ->toBe('1')
        ->and(collect($stats)->firstWhere(fn (object $stat): bool => $stat->getLabel() === 'Total pengajuan')->getDescription())
        ->toBe('Sesuai rentang tanggal')
        ->and(collect($stats)->firstWhere(fn (object $stat): bool => $stat->getLabel() === 'Menunggu persetujuan')->getValue())
        ->toBe('0');
});

test('employee leave date range filter applies overlapping leave periods', function (): void {
    $query = EmployeeLeaveRequest::query();

    expect($query)->toBeInstanceOf(Builder::class);

    $filter = EmployeeLeaveResource::dateRangeFilter();
    $employee = Employee::factory()->create(['tenant_id' => $this->tenant->id]);
    $overlapping = EmployeeLeaveRequest::factory()->create([
        'tenant_id' => $this->tenant->id,
        'employee_id' => $employee->id,
        'start_date' => '2030-09-01',
        'end_date' => '2030-09-12',
    ]);
    $outside = EmployeeLeaveRequest::factory()->create([
        'tenant_id' => $this->tenant->id,
        'employee_id' => $employee->id,
        'start_date' => '2030-09-21',
        'end_date' => '2030-09-22',
    ]);

    $ids = $filter->apply($query, [
        'date_from' => '2030-09-10',
        'date_until' => '2030-09-20',
    ])->pluck('id');

    expect($ids)->toContain($overlapping->id)->not->toContain($outside->id);
});

test('employee leave export is downloadable and respects the selected range', function (): void {
    $employee = Employee::factory()->create(['tenant_id' => $this->tenant->id]);
    $included = EmployeeLeaveRequest::factory()->create([
        'tenant_id' => $this->tenant->id,
        'employee_id' => $employee->id,
        'start_date' => '2030-09-01',
        'end_date' => '2030-09-12',
    ]);
    $excluded = EmployeeLeaveRequest::factory()->create([
        'tenant_id' => $this->tenant->id,
        'employee_id' => $employee->id,
        'start_date' => '2030-09-21',
        'end_date' => '2030-09-22',
    ]);

    $this->get(route('employee-leaves.export', [
        'filters' => [
            'date_range' => [
                'date_from' => '2030-09-10',
                'date_until' => '2030-09-20',
            ],
        ],
    ]))
        ->assertOk()
        ->assertHeader('content-type', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');

    $query = EmployeeLeaveResource::getEloquentQuery();
    EmployeeLeaveResource::applyDateRangeFilter($query, [
        'date_from' => '2030-09-10',
        'date_until' => '2030-09-20',
    ]);
    $rows = (new EmployeeLeaveExport($query))->collection();

    expect($rows)->toHaveCount(1)
        ->and($rows->first()[0])->toBe($included->employee?->full_name)
        ->and($rows->first()[2])->toBe('2030-09-01');
});
