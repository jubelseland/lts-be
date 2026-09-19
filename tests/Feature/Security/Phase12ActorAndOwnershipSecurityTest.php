<?php

use App\Models\Employee;
use App\Models\FinanceBill;
use App\Models\Injury;
use App\Models\Notification;
use App\Models\Permission;
use App\Models\PlayerReport;
use App\Models\Role;
use App\Models\StudentLeaveRequest;
use App\Models\Tenant;
use App\Models\TrainingPeriod;
use App\Models\User;

beforeEach(function (): void {
    $this->seed();
    $this->tenant = Tenant::query()->where('slug', 'development')->firstOrFail();
});

test('single actor users auto-resolve and unsupported actors are rejected', function (): void {
    $student = User::factory()->asStudent()->create(['tenant_id' => $this->tenant->id]);
    $coach = User::factory()->asCoach()->create(['tenant_id' => $this->tenant->id]);
    $employeeUser = User::factory()->create(['tenant_id' => $this->tenant->id]);
    Employee::factory()->create(['tenant_id' => $this->tenant->id, 'user_id' => $employeeUser->id]);
    Role::factory()->create(['tenant_id' => $this->tenant->id, 'code' => 'operations_staff'])->users()->attach($employeeUser->id);

    $this->withToken($student->createToken('phase-12-security')->plainTextToken)->getJson('/api/v1/pwa/student/me')->assertOk();
    $this->app['auth']->forgetGuards();
    $this->withToken($coach->createToken('phase-12-security')->plainTextToken)->getJson('/api/v1/pwa/coach/me')->assertOk();
    $this->app['auth']->forgetGuards();
    $this->withToken($employeeUser->createToken('phase-12-security')->plainTextToken)->getJson('/api/v1/pwa/employee/me')->assertOk();

    $studentToken = $student->createToken('phase-12-security')->plainTextToken;
    foreach (['admin', 'guardian', 'platform', 'coach'] as $actor) {
        $this->app['auth']->forgetGuards();
        $this->withToken($studentToken)
            ->getJson('/api/v1/auth/me?active_actor=' . $actor)
            ->assertStatus(422)
            ->assertJsonPath('error_code', 'INVALID_ACTOR_CONTEXT');
    }
});

test('admin plus coach keeps full tenant Web access but cannot enter PWA as admin', function (): void {
    $admin = User::factory()->asCoach()->create(['tenant_id' => $this->tenant->id]);
    $admin->roles()->attach(Role::query()->where('tenant_id', $this->tenant->id)->where('code', 'admin')->value('id'));
    $token = $admin->createToken('phase-12-security')->plainTextToken;

    $this->actingAs($admin)
        ->get('/app/dashboard')
        ->assertOk();
    $this->app['auth']->forgetGuards();
    $this->withToken($token)
        ->getJson('/api/v1/pwa/coach/me?active_actor=coach')
        ->assertStatus(403)
        ->assertJsonPath('error_code', 'FORBIDDEN_ROLE');
});

test('student ownership prevents access to another student data across PWA domains', function (): void {
    $studentA = User::factory()->asStudent()->create(['tenant_id' => $this->tenant->id]);
    $studentB = User::factory()->asStudent()->create(['tenant_id' => $this->tenant->id]);
    $period = TrainingPeriod::factory()->create(['tenant_id' => $this->tenant->id]);
    $admin = User::factory()->create(['tenant_id' => $this->tenant->id]);
    $admin->roles()->attach(Role::query()->where('tenant_id', $this->tenant->id)->where('code', 'admin')->value('id'));
    $report = PlayerReport::factory()->create(['tenant_id' => $this->tenant->id, 'student_id' => $studentB->student->id, 'training_period_id' => $period->id, 'uploaded_by' => $admin->id]);
    $bill = FinanceBill::factory()->create(['tenant_id' => $this->tenant->id, 'student_id' => $studentB->student->id]);
    $injury = Injury::factory()->create(['tenant_id' => $this->tenant->id, 'student_id' => $studentB->student->id]);
    $leave = StudentLeaveRequest::factory()->create(['tenant_id' => $this->tenant->id, 'student_id' => $studentB->student->id]);
    $notification = Notification::factory()->create(['tenant_id' => $this->tenant->id, 'user_id' => $studentB->id]);
    $token = $studentA->createToken('phase-12-security')->plainTextToken;

    $this->withToken($token)->getJson('/api/v1/pwa/student/reports/' . $report->id)->assertNotFound();
    $this->app['auth']->forgetGuards();
    $this->withToken($token)->getJson('/api/v1/pwa/student/bills/' . $bill->id)->assertNotFound();
    $this->app['auth']->forgetGuards();
    $this->withToken($token)->getJson('/api/v1/pwa/student/injuries/' . $injury->id)->assertNotFound();
    $this->app['auth']->forgetGuards();
    $this->withToken($token)->getJson('/api/v1/pwa/student/leaves/' . $leave->id)->assertNotFound();
    $this->app['auth']->forgetGuards();
    $this->withToken($token)->postJson('/api/v1/pwa/notifications/' . $notification->id . '/read')->assertNotFound();
});

test('custom role permission union is effective without role-name branching', function (): void {
    $employeeUser = User::factory()->create(['tenant_id' => $this->tenant->id]);
    Employee::factory()->create(['tenant_id' => $this->tenant->id, 'user_id' => $employeeUser->id]);
    $roleA = Role::factory()->create(['tenant_id' => $this->tenant->id, 'code' => 'custom_a']);
    $roleB = Role::factory()->create(['tenant_id' => $this->tenant->id, 'code' => 'custom_b']);
    $roleA->users()->attach($employeeUser->id);
    $roleB->users()->attach($employeeUser->id);
    $view = Permission::query()->where('code', 'employee.view')->firstOrFail();
    $create = Permission::query()->where('code', 'employee.create')->firstOrFail();
    $roleA->permissions()->attach($view->id);
    $roleB->permissions()->attach($create->id);

    expect($employeeUser->refresh()->hasPermission('employee.view'))->toBeTrue()
        ->and($employeeUser->hasPermission('employee.create'))->toBeTrue();

    $this->actingAs($employeeUser)
        ->get('/app/employees')
        ->assertOk();
});
