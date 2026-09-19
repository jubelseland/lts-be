<?php

use App\Exceptions\ApiException;
use App\Filament\App\Resources\Employees\EmployeeResource;
use App\Models\Employee;
use App\Models\Role;
use App\Models\Tenant;
use App\Models\User;
use App\Services\CoachProfileService;
use Filament\Forms\Components\Select;

beforeEach(function (): void {
    $this->seed();
    $this->tenant = Tenant::query()->where('slug', 'development')->firstOrFail();
    $this->admin = User::factory()->create(['tenant_id' => $this->tenant->id]);
    $this->admin->roles()->attach(Role::query()
        ->where('tenant_id', $this->tenant->id)
        ->where('code', 'admin')
        ->value('id'));
});

test('coach profiles only accept employees with the coach role', function (): void {
    $coachRole = Role::query()->where('tenant_id', $this->tenant->id)->where('code', 'pelatih')->firstOrFail();
    $staffUser = User::factory()->create(['tenant_id' => $this->tenant->id]);
    $coachUser = User::factory()->create(['tenant_id' => $this->tenant->id]);
    $coachUser->roles()->attach($coachRole);
    $staffEmployee = Employee::factory()->create([
        'tenant_id' => $this->tenant->id,
        'user_id' => $staffUser->id,
    ]);
    $coachEmployee = Employee::factory()->create([
        'tenant_id' => $this->tenant->id,
        'user_id' => $coachUser->id,
    ]);
    $service = app(CoachProfileService::class);

    expect(fn () => $service->create($this->admin, [
        'employee_id' => $staffEmployee->id,
    ]))->toThrow(ApiException::class, 'role Pelatih');

    $profile = $service->create($this->admin, [
        'employee_id' => $coachEmployee->id,
    ]);

    $anotherCoachEmployee = Employee::factory()->create([
        'tenant_id' => $this->tenant->id,
        'user_id' => User::factory()->create(['tenant_id' => $this->tenant->id])->id,
    ]);
    $anotherCoachEmployee->user->roles()->attach($coachRole);
    $anotherProfile = $service->create($this->admin, [
        'employee_id' => $anotherCoachEmployee->id,
    ]);

    expect($profile->employee_id)->toBe($coachEmployee->id)
        ->and(fn () => $service->create($this->admin, [
            'employee_id' => $coachEmployee->id,
        ]))->toThrow(ApiException::class, 'sudah memiliki Profil Coach')
        ->and(fn () => $service->update($this->admin, (string) $profile->getKey(), [
            'employee_id' => $anotherCoachEmployee->id,
        ]))->toThrow(ApiException::class, 'sudah memiliki Profil Coach')
        ->and($anotherProfile->employee_id)->toBe($anotherCoachEmployee->id);
});

test('employee employment status field is a select with canonical options', function (): void {
    $statusField = EmployeeResource::employmentStatusField();

    expect($statusField)
        ->toBeInstanceOf(Select::class)
        ->and($statusField->getOptions())
        ->toBe([
            'active' => 'Aktif',
            'inactive' => 'Tidak aktif',
        ]);
});
