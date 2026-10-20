<?php

use App\Exports\EmployeeLeaveExport;
use App\Filament\App\Resources\EmployeeLeaves\EmployeeLeaveResource;
use App\Filament\App\Resources\EmployeeLeaves\Pages\ManageEmployeeLeaves;
use App\Filament\App\Widgets\EmployeeLeaveSummaryStats;
use App\Models\Employee;
use App\Models\EmployeeLeaveRequest;
use App\Models\Role;
use App\Models\Tenant;
use App\Models\TrainingPeriod;
use App\Models\User;
use Filament\Facades\Filament;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Support\Facades\DB;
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

    $component = Livewire::actingAs($this->admin)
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

    expect($component->instance()->getTable()->getDefaultGroup()?->getId())->toBe('employee.full_name')
        ->and($component->instance()->getTable()->getDefaultGroup()?->isCollapsible())->toBeTrue()
        ->and($component->instance()->getTable()->areGroupingSettingsHidden())->toBeTrue();

    $widget = new EmployeeLeaveSummaryStats;
    $widget->tableFilters = [
        'date_range' => [
            'date_from' => '2030-09-10',
            'date_until' => '2030-09-20',
        ],
    ];
    $summaryQueryCount = 0;
    $summarySql = null;
    DB::listen(function (QueryExecuted $query) use (&$summaryQueryCount, &$summarySql): void {
        if (str_contains(strtolower($query->sql), 'as total') && str_contains($query->sql, 'employee_leave_requests')) {
            $summaryQueryCount++;
            $summarySql = strtolower($query->sql);
        }
    });
    $stats = (new ReflectionMethod(EmployeeLeaveSummaryStats::class, 'getStats'))->invoke($widget);

    expect(collect($stats)->firstWhere(fn (object $stat): bool => $stat->getLabel() === 'Total pengajuan')->getValue())
        ->toBe('1')
        ->and(collect($stats)->firstWhere(fn (object $stat): bool => $stat->getLabel() === 'Total pengajuan')->getDescription())
        ->toBe('Sesuai rentang tanggal')
        ->and(collect($stats)->firstWhere(fn (object $stat): bool => $stat->getLabel() === 'Menunggu persetujuan')->getValue())
        ->toBe('0')
        ->and($summaryQueryCount)->toBe(1)
        ->and($summarySql)->not->toContain('order by');
});

test('employee leave summary describes the selected training period', function (): void {
    $period = TrainingPeriod::factory()->create([
        'tenant_id' => $this->tenant->id,
        'name' => 'Periode September 2026',
        'start_date' => '2026-09-01',
        'end_date' => '2026-09-30',
        'is_active' => false,
    ]);
    $widget = new EmployeeLeaveSummaryStats;
    $widget->tableFilters = ['training_period_id' => ['value' => $period->id]];

    $stats = (new ReflectionMethod(EmployeeLeaveSummaryStats::class, 'getStats'))->invoke($widget);

    expect(collect($stats)->firstWhere(fn (object $stat): bool => $stat->getLabel() === 'Total pengajuan')->getDescription())
        ->toBe('Periode: Periode September 2026');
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

test('employee leave table shows the latest submissions first', function (): void {
    $employee = Employee::factory()->create(['tenant_id' => $this->tenant->id]);
    $older = EmployeeLeaveRequest::factory()->create([
        'tenant_id' => $this->tenant->id,
        'employee_id' => $employee->id,
        'created_at' => '2026-09-10 08:00:00',
    ]);
    $newer = EmployeeLeaveRequest::factory()->create([
        'tenant_id' => $this->tenant->id,
        'employee_id' => $employee->id,
        'created_at' => '2026-09-11 08:00:00',
    ]);

    expect(EmployeeLeaveResource::getEloquentQuery()->pluck('id')->all())
        ->toBe([$newer->id, $older->id]);
});

test('employee leave table groups one employee history within the active period', function (): void {
    TrainingPeriod::query()
        ->where('tenant_id', $this->tenant->id)
        ->update(['is_active' => false]);
    $activePeriod = TrainingPeriod::factory()->active()->create([
        'tenant_id' => $this->tenant->id,
        'start_date' => '2026-09-01',
        'end_date' => '2026-09-30',
    ]);
    $employee = Employee::factory()->create([
        'tenant_id' => $this->tenant->id,
        'full_name' => 'Official Satu Group',
    ]);
    $older = EmployeeLeaveRequest::factory()->create([
        'tenant_id' => $this->tenant->id,
        'employee_id' => $employee->id,
        'start_date' => '2026-09-05',
        'end_date' => '2026-09-06',
        'created_at' => '2026-09-10 08:00:00',
    ]);
    $newer = EmployeeLeaveRequest::factory()->create([
        'tenant_id' => $this->tenant->id,
        'employee_id' => $employee->id,
        'start_date' => '2026-09-20',
        'end_date' => '2026-09-21',
        'created_at' => '2026-09-11 08:00:00',
    ]);
    $latestEmployee = Employee::factory()->create([
        'tenant_id' => $this->tenant->id,
        'full_name' => 'Official Group Terbaru',
    ]);
    $latest = EmployeeLeaveRequest::factory()->create([
        'tenant_id' => $this->tenant->id,
        'employee_id' => $latestEmployee->id,
        'start_date' => '2026-09-25',
        'end_date' => '2026-09-26',
        'created_at' => '2026-09-12 08:00:00',
    ]);
    $outsidePeriod = EmployeeLeaveRequest::factory()->create([
        'tenant_id' => $this->tenant->id,
        'employee_id' => $employee->id,
        'start_date' => '2026-10-01',
        'end_date' => '2026-10-02',
    ]);

    Filament::setCurrentPanel(Filament::getPanel('ssb'));
    $component = Livewire::actingAs($this->admin)
        ->test(ManageEmployeeLeaves::class)
        ->assertTableFilterExists('training_period_id')
        ->assertCanSeeTableRecords([$older, $newer])
        ->assertCanNotSeeTableRecords([$outsidePeriod]);

    expect($component->instance()->getTableRecords()->pluck('id')->all())
        ->toBe([$latest->id, $newer->id, $older->id])
        ->and($component->instance()->getTable()->getDefaultGroup()?->getId())
        ->toBe('employee.full_name')
        ->and($activePeriod->is_active)->toBeTrue();
});

test('employee leave table eager loads employee role data', function (): void {
    $role = Role::query()->where('tenant_id', $this->tenant->id)->where('code', 'pelatih')->firstOrFail();
    $user = User::factory()->create(['tenant_id' => $this->tenant->id]);
    $user->roles()->attach($role);
    $employee = Employee::factory()->create([
        'tenant_id' => $this->tenant->id,
        'user_id' => $user->id,
    ]);
    $leave = EmployeeLeaveRequest::factory()->create([
        'tenant_id' => $this->tenant->id,
        'employee_id' => $employee->id,
    ]);

    Model::preventLazyLoading();

    try {
        $record = EmployeeLeaveResource::getEloquentQuery()->whereKey($leave->id)->firstOrFail();
        $roleNames = $record->employee->user->roles->pluck('name')->all();
        $record->employee->coachProfile;
        $record->reviewedBy;
    } finally {
        Model::preventLazyLoading(false);
    }

    expect($roleNames)->toContain($role->name);
});

test('employee leave navigation badge counts submitted requests in the current tenant', function (): void {
    $employee = Employee::factory()->create(['tenant_id' => $this->tenant->id]);
    EmployeeLeaveRequest::factory()->count(2)->create([
        'tenant_id' => $this->tenant->id,
        'employee_id' => $employee->id,
        'status' => 'submitted',
    ]);
    EmployeeLeaveRequest::factory()->create([
        'tenant_id' => $this->tenant->id,
        'employee_id' => $employee->id,
        'status' => 'approved',
    ]);

    $otherTenant = Tenant::factory()->create();
    $otherEmployee = Employee::factory()->create(['tenant_id' => $otherTenant->id]);
    EmployeeLeaveRequest::factory()->create([
        'tenant_id' => $otherTenant->id,
        'employee_id' => $otherEmployee->id,
        'status' => 'submitted',
    ]);

    expect(EmployeeLeaveResource::getNavigationBadge())
        ->toBe('2')
        ->and(EmployeeLeaveResource::getNavigationBadgeColor())
        ->toBe('warning');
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

test('employee leave export follows all active table filters', function (): void {
    TrainingPeriod::query()
        ->where('tenant_id', $this->tenant->id)
        ->update(['is_active' => false]);
    $period = TrainingPeriod::factory()->active()->create([
        'tenant_id' => $this->tenant->id,
        'name' => 'Periode Ekspor Terpilih',
        'start_date' => '2026-09-01',
        'end_date' => '2026-09-30',
    ]);
    $trainerRole = Role::query()->where('tenant_id', $this->tenant->id)->where('code', 'pelatih')->firstOrFail();
    $otherRole = Role::factory()->create([
        'tenant_id' => $this->tenant->id,
        'code' => 'manager',
        'name' => 'Manager',
    ]);

    $createLeave = function (Role $role, array $attributes = []): EmployeeLeaveRequest {
        $employeeUser = User::factory()->create(['tenant_id' => $this->tenant->id]);
        $employeeUser->roles()->attach($role);
        $employee = Employee::factory()->create([
            'tenant_id' => $this->tenant->id,
            'user_id' => $employeeUser->id,
        ]);

        return EmployeeLeaveRequest::factory()->create(array_merge([
            'tenant_id' => $this->tenant->id,
            'employee_id' => $employee->id,
            'leave_type' => EmployeeLeaveRequest::TYPE_SICK,
            'status' => 'approved',
            'start_date' => '2026-09-12',
            'end_date' => '2026-09-13',
        ], $attributes));
    };

    $included = $createLeave($trainerRole);
    $createLeave($trainerRole, ['status' => 'submitted']);
    $createLeave($trainerRole, ['leave_type' => EmployeeLeaveRequest::TYPE_PERMISSION]);
    $createLeave($trainerRole, ['start_date' => '2026-10-02', 'end_date' => '2026-10-03']);
    $createLeave($otherRole);

    Filament::setCurrentPanel(Filament::getPanel('ssb'));
    $component = Livewire::actingAs($this->admin)
        ->test(ManageEmployeeLeaves::class)
        ->set('tableFilters', [
            'status' => ['value' => 'approved'],
            'leave_type' => ['value' => EmployeeLeaveRequest::TYPE_SICK],
            'training_period_id' => ['value' => $period->id],
            'employee_role' => ['value' => $trainerRole->id],
            'date_range' => [
                'date_from' => '2026-09-10',
                'date_until' => '2026-09-20',
            ],
        ])
        ->assertCanSeeTableRecords([$included]);

    $exportFilters = (new ReflectionMethod(ManageEmployeeLeaves::class, 'getExportFilters'))
        ->invoke($component->instance());

    expect($exportFilters)->toBe([
        'date_range' => [
            'date_from' => '2026-09-10',
            'date_until' => '2026-09-20',
        ],
        'status' => ['value' => 'approved'],
        'training_period_id' => ['value' => $period->id],
        'leave_type' => ['value' => EmployeeLeaveRequest::TYPE_SICK],
        'employee_role' => ['value' => $trainerRole->id],
    ]);

    Excel::fake();

    $this->get(route('employee-leaves.export', ['filters' => $exportFilters]))->assertOk();

    Excel::assertDownloaded('data-izin-official.xlsx', function (EmployeeLeaveExport $export) use ($included): bool {
        $rows = $export->collection();

        return $rows->count() === 1 && $rows->first()[0] === $included->employee?->full_name;
    });
});
