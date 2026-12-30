<?php

use App\Models\Employee;
use App\Models\EmployeeLeaveRequest;
use App\Models\Role;
use App\Models\StudentLeaveRequest;
use App\Models\Tenant;
use App\Models\User;
use Illuminate\Support\Carbon;

beforeEach(function (): void {
    $this->seed();
    $this->tenant = Tenant::query()->where('slug', 'development')->firstOrFail();
});

function employeeWithLeaveAccess(Tenant $tenant): array
{
    $user = User::factory()->create(['tenant_id' => $tenant->id]);
    $employee = Employee::factory()->create(['tenant_id' => $tenant->id, 'user_id' => $user->id]);
    $role = Role::factory()->create(['tenant_id' => $tenant->id, 'code' => 'leave_policy_employee_' . uniqid()]);
    $role->users()->attach($user->id);

    return [$user, $employee];
}

test('student can submit only one leave request per day', function (): void {
    Carbon::setTestNow(Carbon::parse('2035-09-10 10:00:00', 'Asia/Jakarta'));
    $user = User::factory()->asStudent()->create(['tenant_id' => $this->tenant->id]);
    $token = $user->createToken('student-leave-policy')->plainTextToken;
    $payload = ['start_date' => '2035-09-10', 'end_date' => '2035-09-12', 'reason' => 'Sakit'];

    $this->withToken($token)->postJson('/api/v1/pwa/student/leaves', $payload)->assertCreated();
    $this->withToken($token)->postJson('/api/v1/pwa/student/leaves', $payload)
        ->assertStatus(409)
        ->assertJsonPath('error_code', 'LEAVE_DAILY_LIMIT')
        ->assertJsonPath('message', 'Anda sudah mengajukan izin hari ini (2035-09-10). Pengajuan berikutnya dapat dilakukan pada 2035-09-11.')
        ->assertJsonMissingPath('errors.today')
        ->assertJsonMissingPath('errors.next_allowed_submission_date');

    Carbon::setTestNow();

    expect(StudentLeaveRequest::query()->where('student_id', $user->student->id)->count())->toBe(1);
});

test('employee can submit again on the next day but not twice on the same day', function (): void {
    Carbon::setTestNow(Carbon::parse('2035-09-10 10:00:00', 'Asia/Jakarta'));
    [$user, $employee] = employeeWithLeaveAccess($this->tenant);
    $token = $user->createToken('employee-leave-policy')->plainTextToken;
    $payload = ['start_date' => '2035-10-10', 'end_date' => '2035-10-12', 'reason' => 'Cuti'];

    $this->withToken($token)->postJson('/api/v1/pwa/employee/leaves', $payload)->assertCreated();
    $this->withToken($token)->postJson('/api/v1/pwa/employee/leaves', $payload)
        ->assertStatus(409)
        ->assertJsonPath('error_code', 'LEAVE_DAILY_LIMIT')
        ->assertJsonPath('message', 'Anda sudah mengajukan izin hari ini (2035-09-10). Pengajuan berikutnya dapat dilakukan pada 2035-09-11.')
        ->assertJsonMissingPath('errors.today')
        ->assertJsonMissingPath('errors.next_allowed_submission_date');

    Carbon::setTestNow(Carbon::parse('2035-09-11 10:00:00', 'Asia/Jakarta'));
    $this->withToken($token)->postJson('/api/v1/pwa/employee/leaves', $payload)->assertCreated();
    Carbon::setTestNow();

    expect(EmployeeLeaveRequest::query()->where('employee_id', $employee->id)->count())->toBe(2);
});

test('employee can resubmit on the same day after a leave is rejected', function (): void {
    [$user, $employee] = employeeWithLeaveAccess($this->tenant);
    EmployeeLeaveRequest::factory()->create([
        'tenant_id' => $this->tenant->id,
        'employee_id' => $employee->id,
        'status' => 'rejected',
        'created_at' => now(),
    ]);
    $token = $user->createToken('leave-rejected')->plainTextToken;
    $payload = ['start_date' => '2035-11-10', 'end_date' => '2035-11-12', 'reason' => 'Diajukan ulang'];

    $this->withToken($token)->postJson('/api/v1/pwa/employee/leaves', $payload)->assertCreated();

    // Pengajuan ulang yang masih menunggu tinjauan tetap kena batas harian.
    $this->withToken($token)->postJson('/api/v1/pwa/employee/leaves', $payload)
        ->assertStatus(409)
        ->assertJsonPath('error_code', 'LEAVE_DAILY_LIMIT');

    expect(EmployeeLeaveRequest::query()->where('employee_id', $employee->id)->count())->toBe(2);
});

test('student can resubmit on the same day after a leave is rejected', function (): void {
    $user = User::factory()->asStudent()->create(['tenant_id' => $this->tenant->id]);
    StudentLeaveRequest::factory()->create([
        'tenant_id' => $this->tenant->id,
        'student_id' => $user->student->id,
        'status' => 'rejected',
        'created_at' => now(),
    ]);

    $this->withToken($user->createToken('student-leave-rejected')->plainTextToken)
        ->postJson('/api/v1/pwa/student/leaves', [
            'start_date' => '2035-11-10',
            'end_date' => '2035-11-12',
            'reason' => 'Diajukan ulang',
        ])
        ->assertCreated();
});

test('coach uses the same one-submission-per-day employee policy', function (): void {
    Carbon::setTestNow(Carbon::parse('2035-12-10 10:00:00', 'Asia/Jakarta'));
    $coach = User::factory()->asCoach()->create(['tenant_id' => $this->tenant->id]);
    $token = $coach->createToken('coach-leave')->plainTextToken;
    $payload = ['start_date' => '2035-12-10', 'end_date' => '2035-12-12', 'reason' => 'Keperluan keluarga'];

    $this->withToken($token)->withHeaders(['X-Active-Actor' => 'coach'])
        ->postJson('/api/v1/pwa/employee/leaves', $payload)->assertCreated();
    $this->withToken($token)->withHeaders(['X-Active-Actor' => 'coach'])
        ->postJson('/api/v1/pwa/employee/leaves', $payload)
        ->assertStatus(409)
        ->assertJsonPath('error_code', 'LEAVE_DAILY_LIMIT')
        ->assertJsonPath('message', 'Anda sudah mengajukan izin hari ini (2035-12-10). Pengajuan berikutnya dapat dilakukan pada 2035-12-11.')
        ->assertJsonMissingPath('errors.today')
        ->assertJsonMissingPath('errors.next_allowed_submission_date');
    Carbon::setTestNow();
});
