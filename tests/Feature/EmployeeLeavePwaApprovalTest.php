<?php

use App\Models\Employee;
use App\Models\EmployeeLeaveRequest;
use App\Models\Permission;
use App\Models\Role;
use App\Models\Tenant;
use App\Models\User;
use Illuminate\Support\Facades\Storage;

beforeEach(function (): void {
    $this->seed();
    $this->tenant = Tenant::query()->where('slug', 'development')->firstOrFail();
});

test('employee leave types are available to the employee pwa', function (): void {
    $admin = superAdminForEmployeeLeavePwa($this->tenant);

    $this->withToken($admin->createToken('employee-leave-types')->plainTextToken)
        ->withHeaders(['X-Active-Actor' => 'employee'])
        ->getJson('/api/v1/pwa/employee/leaves/types')
        ->assertOk()
        ->assertJsonPath('data.0.code', EmployeeLeaveRequest::TYPE_PERMISSION)
        ->assertJsonPath('data.0.label', 'Izin')
        ->assertJsonPath('data.1.code', EmployeeLeaveRequest::TYPE_SICK)
        ->assertJsonPath('data.2.code', EmployeeLeaveRequest::TYPE_ANNUAL_LEAVE)
        ->assertJsonCount(3, 'data');
});

test('employee can submit a categorized leave request', function (): void {
    $admin = superAdminForEmployeeLeavePwa($this->tenant);

    $this->withToken($admin->createToken('categorized-employee-leave')->plainTextToken)
        ->withHeaders(['X-Active-Actor' => 'employee'])
        ->postJson('/api/v1/pwa/employee/leaves', [
            'leave_type' => EmployeeLeaveRequest::TYPE_SICK,
            'start_date' => '2030-09-01',
            'end_date' => '2030-09-02',
            'reason' => 'Perlu istirahat dan pemeriksaan dokter.',
        ])
        ->assertCreated()
        ->assertJsonPath('data.leave_type_code', EmployeeLeaveRequest::TYPE_SICK)
        ->assertJsonPath('data.leave_type_label', 'Sakit');
});

function superAdminForEmployeeLeavePwa(Tenant $tenant): User
{
    $admin = User::factory()->create(['tenant_id' => $tenant->id]);
    Employee::factory()->create(['tenant_id' => $tenant->id, 'user_id' => $admin->id]);
    $admin->roles()->sync([
        Role::query()->where('tenant_id', $tenant->id)->where('code', 'admin')->value('id'),
    ]);

    return $admin;
}

test('super admin can list official and coach leaves with s3 attachment urls', function (): void {
    Storage::fake('s3');
    $admin = superAdminForEmployeeLeavePwa($this->tenant);
    $official = Employee::factory()->create(['tenant_id' => $this->tenant->id]);
    $coachUser = User::factory()->asCoach()->create(['tenant_id' => $this->tenant->id]);
    $coach = $coachUser->employee;
    EmployeeLeaveRequest::factory()->create([
        'tenant_id' => $this->tenant->id,
        'employee_id' => $official->id,
        'attachment_path' => 'employees/leaves/official-note.pdf',
    ]);
    $coachLeave = EmployeeLeaveRequest::factory()->create([
        'tenant_id' => $this->tenant->id,
        'employee_id' => $coach->id,
        'attachment_path' => 'employees/leaves/coach-note.pdf',
    ]);
    Storage::disk('s3')->put('employees/leaves/official-note.pdf', 'official');
    Storage::disk('s3')->put('employees/leaves/coach-note.pdf', 'coach');

    $response = $this->withToken($admin->createToken('employee-leave-management')->plainTextToken)
        ->withHeaders(['X-Active-Actor' => 'employee'])
        ->getJson('/api/v1/pwa/employee/leave-requests?role=coach');

    $response->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.id', $coachLeave->id)
        ->assertJsonPath('data.0.employee_role', 'coach')
        ->assertJsonPath('data.0.employee_role_label', 'Pelatih')
        ->assertJsonPath('data.0.attachment_url', fn (mixed $url): bool => is_string($url) && str_starts_with($url, 'http'))
        ->assertJsonMissingPath('data.0.attachment_path');
});

test('super admin can approve and reject employee leaves from pwa', function (): void {
    $admin = superAdminForEmployeeLeavePwa($this->tenant);
    $employee = Employee::factory()->create(['tenant_id' => $this->tenant->id]);
    $approve = EmployeeLeaveRequest::factory()->create([
        'tenant_id' => $this->tenant->id,
        'employee_id' => $employee->id,
    ]);
    $reject = EmployeeLeaveRequest::factory()->create([
        'tenant_id' => $this->tenant->id,
        'employee_id' => $employee->id,
    ]);
    $token = $admin->createToken('employee-leave-review')->plainTextToken;

    $this->withToken($token)
        ->withHeaders(['X-Active-Actor' => 'employee'])
        ->postJson('/api/v1/pwa/employee/leave-requests/' . $approve->id . '/approve')
        ->assertOk()
        ->assertJsonPath('data.status', 'approved')
        ->assertJsonPath('data.reviewed_by', $admin->id);

    $this->withToken($token)
        ->withHeaders(['X-Active-Actor' => 'employee'])
        ->postJson('/api/v1/pwa/employee/leave-requests/' . $reject->id . '/reject', [
            'review_notes' => 'Dokumen belum lengkap.',
        ])
        ->assertOk()
        ->assertJsonPath('data.status', 'rejected')
        ->assertJsonPath('data.review_notes', 'Dokumen belum lengkap.');
});

test('employee leave review rejects missing rejection reason and repeated decisions', function (): void {
    $admin = superAdminForEmployeeLeavePwa($this->tenant);
    $employee = Employee::factory()->create(['tenant_id' => $this->tenant->id]);
    $leave = EmployeeLeaveRequest::factory()->create([
        'tenant_id' => $this->tenant->id,
        'employee_id' => $employee->id,
    ]);
    $token = $admin->createToken('employee-leave-validation')->plainTextToken;

    $this->withToken($token)
        ->withHeaders(['X-Active-Actor' => 'employee'])
        ->postJson('/api/v1/pwa/employee/leave-requests/' . $leave->id . '/reject')
        ->assertUnprocessable()
        ->assertJsonValidationErrors('review_notes');

    $this->withToken($token)
        ->withHeaders(['X-Active-Actor' => 'employee'])
        ->postJson('/api/v1/pwa/employee/leave-requests/' . $leave->id . '/approve')
        ->assertOk();

    $this->withToken($token)
        ->withHeaders(['X-Active-Actor' => 'employee'])
        ->postJson('/api/v1/pwa/employee/leave-requests/' . $leave->id . '/approve')
        ->assertConflict()
        ->assertJsonPath('error_code', 'LEAVE_ALREADY_REVIEWED');
});

test('employee leave management is tenant scoped and permission protected', function (): void {
    $admin = superAdminForEmployeeLeavePwa($this->tenant);
    $otherTenant = Tenant::factory()->create();
    $otherEmployee = Employee::factory()->create(['tenant_id' => $otherTenant->id]);
    $otherLeave = EmployeeLeaveRequest::factory()->create([
        'tenant_id' => $otherTenant->id,
        'employee_id' => $otherEmployee->id,
    ]);
    $token = $admin->createToken('employee-leave-scope')->plainTextToken;

    $this->withToken($token)
        ->withHeaders(['X-Active-Actor' => 'employee'])
        ->getJson('/api/v1/pwa/employee/leave-requests')
        ->assertOk()
        ->assertJsonMissing(['id' => $otherLeave->id]);

    $operator = User::factory()->create(['tenant_id' => $this->tenant->id]);
    Employee::factory()->create(['tenant_id' => $this->tenant->id, 'user_id' => $operator->id]);
    $role = Role::factory()->create(['tenant_id' => $this->tenant->id, 'code' => 'leave_submitter']);
    $role->permissions()->attach(Permission::query()->where('code', 'employee_leave.create')->value('id'));
    $operator->roles()->attach($role->id);

    expect($operator->hasPermission('employee_leave.view'))->toBeFalse();

    $response = $this->actingAs($operator, 'sanctum')
        ->withHeaders(['X-Active-Actor' => 'employee'])
        ->getJson('/api/v1/pwa/employee/leave-requests');
    $response->assertForbidden()
        ->assertJsonPath('error_code', 'FORBIDDEN_PERMISSION');
});
