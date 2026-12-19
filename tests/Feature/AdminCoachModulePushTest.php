<?php

use App\Actions\Announcement\CreateAnnouncement;
use App\Actions\Announcement\PublishAnnouncement;
use App\Actions\Leave\ReviewEmployeeLeave;
use App\Actions\Marketplace\CancelMarketplaceOrder;
use App\Jobs\DispatchNotificationPushes;
use App\Jobs\SendNotificationPush;
use App\Models\AttendanceSetting;
use App\Models\CoachSquadAssignment;
use App\Models\Employee;
use App\Models\EmployeeLeaveRequest;
use App\Models\FinanceBill;
use App\Models\MarketplaceOrder;
use App\Models\Notification;
use App\Models\PaymentMethod;
use App\Models\Permission;
use App\Models\Role;
use App\Models\Squad;
use App\Models\Tenant;
use App\Models\TrainingSession;
use App\Models\User;
use App\Models\UserPushToken;
use App\Services\InjuryService;
use App\Services\LeaveSubmissionService;
use App\Services\TrainingSessionService;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Queue;

/*
 * Admin and coach receive pushes about what students and staff do.
 * These tests run the real module action and check that the notification reaches the recipient's device.
 */

beforeEach(function (): void {
    $this->seed();
    config()->set('services.firebase.enabled', true);
    Queue::fake();
    Carbon::setTestNow(Carbon::parse('2026-12-16 09:00:00', 'Asia/Jakarta'));

    $this->tenant = Tenant::query()->where('slug', 'development')->firstOrFail();
    $this->admin = User::factory()->create(['tenant_id' => $this->tenant->id]);
    $this->admin->roles()->attach(Role::query()->where('tenant_id', $this->tenant->id)->where('code', 'admin')->value('id'));
    $this->adminRegistration = staffRegistration($this->tenant, $this->admin);
    $this->coach = User::factory()->asCoach()->create(['tenant_id' => $this->tenant->id]);
    $this->coachRegistration = staffRegistration($this->tenant, $this->coach);
    $this->studentUser = User::factory()->asStudent()->create(['tenant_id' => $this->tenant->id]);
    [$this->squad, $this->session] = staffSquadSession($this->tenant, $this->studentUser, $this->coach);
});

afterEach(function (): void {
    Carbon::setTestNow();
});

function staffRegistration(Tenant $tenant, User $user): UserPushToken
{
    return UserPushToken::factory()->create([
        'tenant_id' => $tenant->id,
        'user_id' => $user->id,
        'is_active' => true,
    ]);
}

/**
 * Asserts the user got a notification of this type and that it reaches their registered device.
 */
function expectStaffPush(User $user, UserPushToken $registration, string $type): Notification
{
    $notification = Notification::query()
        ->where('user_id', $user->id)
        ->where('type', $type)
        ->latest('created_at')
        ->first();

    expect($notification)->toBeInstanceOf(Notification::class);

    Queue::assertPushed(
        DispatchNotificationPushes::class,
        fn (DispatchNotificationPushes $job): bool => $job->notificationId === $notification->id,
    );

    (new DispatchNotificationPushes($notification->id))->handle();

    Queue::assertPushed(
        SendNotificationPush::class,
        fn (SendNotificationPush $job): bool => $job->notificationId === $notification->id
            && $job->registrationId === $registration->id,
    );

    return $notification;
}

/**
 * @return array{0: Squad, 1: TrainingSession}
 */
function staffSquadSession(Tenant $tenant, User $studentUser, User $coach): array
{
    $squad = Squad::factory()->create(['tenant_id' => $tenant->id]);
    $squad->memberships()->create([
        'tenant_id' => $tenant->id,
        'student_id' => $studentUser->student->id,
        'starts_at' => now()->subDay()->toDateString(),
        'status' => 'active',
        'source' => 'manual',
    ]);
    CoachSquadAssignment::factory()->create([
        'tenant_id' => $tenant->id,
        'coach_profile_id' => $coach->coachProfile->id,
        'squad_id' => $squad->id,
    ]);
    $session = TrainingSession::factory()->create([
        'tenant_id' => $tenant->id,
        'training_period_id' => null,
        'squad_id' => $squad->id,
        'coach_profile_id' => $coach->coachProfile->id,
        'session_date' => now()->toDateString(),
    ]);

    return [$squad, $session];
}

/**
 * @return array{start_date: string, end_date: string, reason: string}
 */
function staffLeaveData(): array
{
    return [
        'start_date' => now()->addDay()->toDateString(),
        'end_date' => now()->addDays(2)->toDateString(),
        'reason' => 'Acara keluarga',
    ];
}

test('a student leave request pushes to the admin', function (): void {
    $leave = app(LeaveSubmissionService::class)->submitStudent($this->studentUser, $this->studentUser->student, staffLeaveData());

    $notification = expectStaffPush($this->admin, $this->adminRegistration, 'student_leave_submitted');

    expect($notification->source_id)->toBe($leave->id);
});

test('a student leave request pushes to the coach of the student squad', function (): void {
    app(LeaveSubmissionService::class)->submitStudent($this->studentUser, $this->studentUser->student, staffLeaveData());

    expectStaffPush($this->coach, $this->coachRegistration, 'student_leave_submitted');
});

test('an injury report pushes to the admin', function (): void {
    $injury = app(InjuryService::class)->submit($this->studentUser, $this->studentUser->student, [
        'category' => 'Cedera kaki',
        'detail' => 'Kaki terkilir saat latihan.',
    ]);

    $notification = expectStaffPush($this->admin, $this->adminRegistration, 'student_injury_submitted');

    expect($notification->source_id)->toBe($injury->id);
});

test('an injury report pushes to the coach', function (): void {
    app(InjuryService::class)->submit($this->studentUser, $this->studentUser->student, [
        'category' => 'Cedera kaki',
        'detail' => 'Kaki terkilir saat latihan.',
    ]);

    expectStaffPush($this->coach, $this->coachRegistration, 'student_injury_submitted');
});

test('an official leave request pushes to the admin', function (): void {
    $leave = app(LeaveSubmissionService::class)->submitEmployee($this->coach, $this->coach->employee, staffLeaveData());

    $notification = expectStaffPush($this->admin, $this->adminRegistration, 'employee_leave_submitted');

    expect($notification->source_id)->toBe($leave->id);
});

test('the admin decision on an official leave request pushes to the coach', function (): void {
    $leave = EmployeeLeaveRequest::factory()->create([
        'tenant_id' => $this->tenant->id,
        'employee_id' => $this->coach->employee->id,
    ]);

    app(ReviewEmployeeLeave::class)($leave, $this->admin, true);

    $notification = expectStaffPush($this->coach, $this->coachRegistration, 'employee_leave_reviewed');

    expect($notification->data['status'])->toBe('approved');
});

test('a payment submitted by a student pushes to the admin', function (): void {
    config(['finance.offline_payments_enabled' => true]);
    $bill = FinanceBill::factory()->create([
        'tenant_id' => $this->tenant->id,
        'student_id' => $this->studentUser->student->id,
        'amount_due' => 500000,
        'original_amount' => 500000,
        'status' => 'issued',
    ]);

    $this->withToken($this->studentUser->createToken('admin-coach-push-test')->plainTextToken)
        ->postJson('/api/v1/pwa/student/bills/' . $bill->id . '/payment-attempts', [
            'amount' => 500000,
            'payment_method_id' => (string) PaymentMethod::query()->where('tenant_id', $this->tenant->id)->where('code', 'transfer')->value('id'),
        ])
        ->assertCreated();

    expectStaffPush($this->admin, $this->adminRegistration, 'finance_payment_attempt_created');
});

test('a marketplace order cancelled by a student pushes to the admin', function (): void {
    $order = MarketplaceOrder::factory()->create([
        'tenant_id' => $this->tenant->id,
        'buyer_user_id' => $this->studentUser->id,
        'status' => 'pending',
    ]);

    app(CancelMarketplaceOrder::class)($this->studentUser, (string) $order->id);

    $notification = expectStaffPush($this->admin, $this->adminRegistration, 'marketplace_order_cancelled');

    expect($notification->source_id)->toBe($order->id);
});

test('coach check-in and check-out push to the admin', function (): void {
    AttendanceSetting::factory()->create(['tenant_id' => $this->tenant->id, 'require_selfie' => false]);
    $token = $this->coach->createToken('admin-coach-push-test')->plainTextToken;

    $this->withToken($token)
        ->postJson('/api/v1/pwa/coach/sessions/' . $this->session->id . '/check-in', ['latitude' => -6.2, 'longitude' => 106.8])
        ->assertOk();
    expectStaffPush($this->admin, $this->adminRegistration, 'coach_check_in');

    $this->app['auth']->forgetGuards();
    $this->withToken($token)
        ->postJson('/api/v1/pwa/coach/sessions/' . $this->session->id . '/check-out', ['latitude' => -6.2, 'longitude' => 106.8])
        ->assertOk();
    expectStaffPush($this->admin, $this->adminRegistration, 'coach_check_out');
});

test('official check-in and check-out push to the admin', function (): void {
    AttendanceSetting::factory()->create(['tenant_id' => $this->tenant->id, 'require_selfie' => false]);
    $officialUser = User::factory()->create(['tenant_id' => $this->tenant->id]);
    Employee::factory()->create(['tenant_id' => $this->tenant->id, 'user_id' => $officialUser->id]);
    Role::factory()->create(['tenant_id' => $this->tenant->id, 'code' => 'operations_staff', 'is_system' => false])
        ->users()->attach($officialUser->id);
    $token = $officialUser->createToken('admin-coach-push-test')->plainTextToken;

    $this->withToken($token)
        ->postJson('/api/v1/pwa/employee/attendance/check-in', ['latitude' => -6.2, 'longitude' => 106.8])
        ->assertOk();
    expectStaffPush($this->admin, $this->adminRegistration, 'employee_check_in');

    $this->app['auth']->forgetGuards();
    $this->withToken($token)
        ->postJson('/api/v1/pwa/employee/attendance/check-out', ['latitude' => -6.2, 'longitude' => 106.8])
        ->assertOk();
    expectStaffPush($this->admin, $this->adminRegistration, 'employee_check_out');
});

test('a training session change pushes to the admin and to the coach of the squad', function (): void {
    app(TrainingSessionService::class)->cancel($this->admin, $this->session);

    $adminNotification = expectStaffPush($this->admin, $this->adminRegistration, 'training_schedule_changed');
    $coachNotification = expectStaffPush($this->coach, $this->coachRegistration, 'training_schedule_changed');

    expect($adminNotification->data['action'])->toBe('cancelled')
        ->and($coachNotification->data['action'])->toBe('cancelled');
});

test('a published announcement for everyone pushes to the admin and the coach', function (): void {
    $announcement = app(CreateAnnouncement::class)($this->admin, [
        'title_id' => 'Libur nasional',
        'content_id' => '<p>Latihan <strong>libur</strong>.</p>',
        'targets' => [['target_type' => 'all', 'target_id' => null]],
    ]);

    app(PublishAnnouncement::class)($announcement, $this->admin);

    expectStaffPush($this->admin, $this->adminRegistration, 'announcement');
    expectStaffPush($this->coach, $this->coachRegistration, 'announcement');
});

test('a coach of another squad gets no push about leave or injury of a student outside their squad', function (): void {
    $otherCoach = User::factory()->asCoach()->create(['tenant_id' => $this->tenant->id]);
    $otherRegistration = staffRegistration($this->tenant, $otherCoach);
    $otherSquad = Squad::factory()->create(['tenant_id' => $this->tenant->id]);
    CoachSquadAssignment::factory()->create([
        'tenant_id' => $this->tenant->id,
        'coach_profile_id' => $otherCoach->coachProfile->id,
        'squad_id' => $otherSquad->id,
    ]);

    app(LeaveSubmissionService::class)->submitStudent($this->studentUser, $this->studentUser->student, staffLeaveData());
    app(InjuryService::class)->submit($this->studentUser, $this->studentUser->student, [
        'category' => 'Cedera kaki',
        'detail' => 'Kaki terkilir saat latihan.',
    ]);

    expect(Notification::query()->where('user_id', $otherCoach->id)->whereIn('type', ['student_leave_submitted', 'student_injury_submitted'])->count())->toBe(0);
    Queue::assertNotPushed(
        SendNotificationPush::class,
        fn (SendNotificationPush $job): bool => $job->registrationId === $otherRegistration->id,
    );
});

test('a coach who coaches the squad of the student still gets the leave and injury push while another coach does not', function (): void {
    $otherCoach = User::factory()->asCoach()->create(['tenant_id' => $this->tenant->id]);

    app(LeaveSubmissionService::class)->submitStudent($this->studentUser, $this->studentUser->student, staffLeaveData());
    app(InjuryService::class)->submit($this->studentUser, $this->studentUser->student, [
        'category' => 'Cedera kaki',
        'detail' => 'Kaki terkilir saat latihan.',
    ]);

    expect(Notification::query()->where('user_id', $this->coach->id)->pluck('type')->all())
        ->toContain('student_leave_submitted', 'student_injury_submitted')
        ->and(Notification::query()->where('user_id', $otherCoach->id)->count())->toBe(0);
});

test('a coach whose assignment to the squad has ended gets no leave or injury push', function (): void {
    CoachSquadAssignment::query()
        ->where('coach_profile_id', $this->coach->coachProfile->id)
        ->update(['is_active' => false, 'starts_at' => now()->subDays(10)->toDateString(), 'ends_at' => now()->subDay()->toDateString()]);

    app(LeaveSubmissionService::class)->submitStudent($this->studentUser, $this->studentUser->student, staffLeaveData());

    expect(Notification::query()->where('user_id', $this->coach->id)->where('type', 'student_leave_submitted')->count())->toBe(0);
});

test('staff who are not coaches keep getting leave and injury pushes through their permissions', function (): void {
    $role = Role::factory()->create(['tenant_id' => $this->tenant->id, 'code' => 'health_staff', 'is_system' => false]);
    $role->permissions()->attach(Permission::query()->whereIn('code', ['student_leave.review', 'injury.view', 'injury.update'])->pluck('id'));
    $reviewer = User::factory()->create(['tenant_id' => $this->tenant->id]);
    $reviewer->roles()->attach($role->id);
    $reviewerRegistration = staffRegistration($this->tenant, $reviewer);

    app(LeaveSubmissionService::class)->submitStudent($this->studentUser, $this->studentUser->student, staffLeaveData());
    app(InjuryService::class)->submit($this->studentUser, $this->studentUser->student, [
        'category' => 'Cedera kaki',
        'detail' => 'Kaki terkilir saat latihan.',
    ]);

    expectStaffPush($reviewer, $reviewerRegistration, 'student_leave_submitted');
    expectStaffPush($reviewer, $reviewerRegistration, 'student_injury_submitted');
});

test('a push is not sent to an admin who turned the device registration off', function (): void {
    $this->adminRegistration->update(['is_active' => false]);

    app(LeaveSubmissionService::class)->submitStudent($this->studentUser, $this->studentUser->student, staffLeaveData());

    $notification = Notification::query()->where('user_id', $this->admin->id)->where('type', 'student_leave_submitted')->firstOrFail();
    (new DispatchNotificationPushes($notification->id))->handle();

    Queue::assertNotPushed(
        SendNotificationPush::class,
        fn (SendNotificationPush $job): bool => $job->registrationId === $this->adminRegistration->id,
    );
});
