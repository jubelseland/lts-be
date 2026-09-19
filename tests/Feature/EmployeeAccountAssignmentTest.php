<?php

use App\Exceptions\ApiException;
use App\Models\Employee;
use App\Models\Role;
use App\Models\Student;
use App\Models\Tenant;
use App\Models\User;
use App\Services\EmployeeService;

beforeEach(function (): void {
    $this->seed();
    $this->tenant = Tenant::query()->where('slug', 'development')->firstOrFail();
    $this->admin = User::factory()->create(['tenant_id' => $this->tenant->id]);
    $this->admin->roles()->attach(Role::query()
        ->where('tenant_id', $this->tenant->id)
        ->where('code', 'admin')
        ->value('id'));
});

test('employee assignment only accepts an account that is not used by employee or student', function (): void {
    $employeeAccount = User::factory()->create(['tenant_id' => $this->tenant->id]);
    $employee = Employee::factory()->create([
        'tenant_id' => $this->tenant->id,
        'user_id' => $employeeAccount->id,
    ]);
    $studentAccount = User::factory()->create(['tenant_id' => $this->tenant->id]);
    Student::factory()->create([
        'tenant_id' => $this->tenant->id,
        'user_id' => $studentAccount->id,
    ]);
    $availableAccount = User::factory()->create(['tenant_id' => $this->tenant->id]);
    $service = app(EmployeeService::class);

    expect(fn (): Employee => $service->create($this->admin, [
        'user_id' => $employeeAccount->id,
        'full_name' => 'Duplicate Employee',
    ]))->toThrow(ApiException::class, 'Akun sudah digunakan')
        ->and(fn (): Employee => $service->create($this->admin, [
            'user_id' => $studentAccount->id,
            'full_name' => 'Student Account Employee',
        ]))->toThrow(ApiException::class, 'Akun sudah digunakan');

    $createdEmployee = $service->create($this->admin, [
        'user_id' => $availableAccount->id,
        'full_name' => 'Available Employee',
    ]);

    expect($createdEmployee->user_id)->toBe($availableAccount->id)
        ->and($service->update($this->admin, (string) $employee->getKey(), [
            'user_id' => $employeeAccount->id,
        ])->user_id)->toBe($employeeAccount->id);
});
