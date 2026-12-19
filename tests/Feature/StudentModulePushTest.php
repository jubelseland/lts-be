<?php

use App\Actions\Announcement\CreateAnnouncement;
use App\Actions\Announcement\PublishAnnouncement;
use App\Actions\Finance\CancelFinanceBill;
use App\Actions\Finance\CreateFinanceBill;
use App\Actions\Finance\SettleFinancePayment;
use App\Actions\Leave\ReviewStudentLeaveByAdmin;
use App\Actions\Leave\ReviewStudentLeaveByCoach;
use App\Actions\Marketplace\CompleteMarketplaceOrder;
use App\Jobs\DispatchNotificationPushes;
use App\Jobs\SendNotificationPush;
use App\Models\BillType;
use App\Models\CoachSquadAssignment;
use App\Models\FinanceBill;
use App\Models\Injury;
use App\Models\MarketplaceOrder;
use App\Models\Notification;
use App\Models\PaymentMethod;
use App\Models\Role;
use App\Models\Squad;
use App\Models\StudentLeaveRequest;
use App\Models\Tenant;
use App\Models\TrainingSession;
use App\Models\User;
use App\Models\UserPushToken;
use App\Services\InjuryService;
use App\Services\TrainingSessionService;
use Illuminate\Support\Facades\Queue;

/*
 * Each student-facing module must hand its notification to the Firebase pipeline.
 * These tests run the real module action instead of inserting a notification by hand.
 */

beforeEach(function (): void {
    $this->seed();
    config()->set('services.firebase.enabled', true);
    Queue::fake();

    $this->tenant = Tenant::query()->where('slug', 'development')->firstOrFail();
    $this->admin = User::factory()->create(['tenant_id' => $this->tenant->id]);
    $this->admin->roles()->attach(Role::query()->where('tenant_id', $this->tenant->id)->where('code', 'admin')->value('id'));
    $this->studentUser = User::factory()->asStudent()->create(['tenant_id' => $this->tenant->id]);
    $this->registration = UserPushToken::factory()->create([
        'tenant_id' => $this->tenant->id,
        'user_id' => $this->studentUser->id,
        'is_active' => true,
    ]);
});

/**
 * Asserts the student got a notification of this type and that it reaches their registered device.
 */
function expectStudentPush(User $studentUser, UserPushToken $registration, string $type): Notification
{
    $notification = Notification::query()
        ->where('user_id', $studentUser->id)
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
function studentRosterSession(Tenant $tenant, User $studentUser, ?User $coach = null): array
{
    $squad = Squad::factory()->create(['tenant_id' => $tenant->id]);
    $squad->memberships()->create([
        'tenant_id' => $tenant->id,
        'student_id' => $studentUser->student->id,
        'starts_at' => now()->subDay()->toDateString(),
        'status' => 'active',
        'source' => 'manual',
    ]);

    if ($coach instanceof User) {
        CoachSquadAssignment::factory()->create([
            'tenant_id' => $tenant->id,
            'coach_profile_id' => $coach->coachProfile->id,
            'squad_id' => $squad->id,
        ]);
    }

    $session = TrainingSession::factory()->create([
        'tenant_id' => $tenant->id,
        'training_period_id' => null,
        'squad_id' => $squad->id,
        'coach_profile_id' => $coach?->coachProfile->id,
        'session_date' => now()->toDateString(),
    ]);

    return [$squad, $session];
}

test('publishing an announcement pushes it to the targeted student', function (): void {
    $announcement = app(CreateAnnouncement::class)($this->admin, [
        'title_id' => 'Jadwal Latihan',
        'content_id' => '<p>Latihan <strong>dimajukan</strong> ke pukul 15.00</p>',
        'targets' => [['target_type' => 'student', 'target_id' => [$this->studentUser->student->id]]],
    ]);

    app(PublishAnnouncement::class)($announcement, $this->admin);

    $notification = expectStudentPush($this->studentUser, $this->registration, 'announcement');

    expect($notification->source_id)->toBe($announcement->id);
});

test('a student who is not targeted by the announcement gets no push', function (): void {
    $otherStudent = User::factory()->asStudent()->create(['tenant_id' => $this->tenant->id]);
    $announcement = app(CreateAnnouncement::class)($this->admin, [
        'title_id' => 'Khusus siswa lain',
        'content_id' => '<p>Isi</p>',
        'targets' => [['target_type' => 'student', 'target_id' => [$otherStudent->student->id]]],
    ]);

    app(PublishAnnouncement::class)($announcement, $this->admin);

    expect(Notification::query()->where('user_id', $this->studentUser->id)->where('type', 'announcement')->exists())->toBeFalse();
    Queue::assertPushed(
        DispatchNotificationPushes::class,
        fn (DispatchNotificationPushes $job): bool => Notification::query()
            ->whereKey($job->notificationId)
            ->where('user_id', $otherStudent->id)
            ->exists(),
    );
});

test('training session lifecycle pushes to the rostered student', function (): void {
    [, $session] = studentRosterSession($this->tenant, $this->studentUser);

    app(TrainingSessionService::class)->openAttendance($this->admin, $session);

    $notification = expectStudentPush($this->studentUser, $this->registration, 'training_schedule_changed');

    expect($notification->data['action'])->toBe('attendance_opened');
});

test('cancelling a training session pushes to the rostered student', function (): void {
    [, $session] = studentRosterSession($this->tenant, $this->studentUser);

    app(TrainingSessionService::class)->cancel($this->admin, $session);

    $notification = expectStudentPush($this->studentUser, $this->registration, 'training_schedule_changed');

    expect($notification->data['action'])->toBe('cancelled');
});

test('recording attendance pushes to the student', function (): void {
    [, $session] = studentRosterSession($this->tenant, $this->studentUser);
    $service = app(TrainingSessionService::class);
    $service->openAttendance($this->admin, $session);
    Notification::query()->where('user_id', $this->studentUser->id)->delete();

    $service->recordStudentAttendance($this->admin, $session->refresh(), $this->studentUser->student, ['status' => 'hadir']);

    $notification = expectStudentPush($this->studentUser, $this->registration, 'student_attendance_recorded');

    expect($notification->data['status'])->toBe('hadir');
});

test('coach review of a leave request pushes to the student', function (): void {
    $coach = User::factory()->asCoach()->create(['tenant_id' => $this->tenant->id]);
    studentRosterSession($this->tenant, $this->studentUser, $coach);
    $leave = StudentLeaveRequest::factory()->create([
        'tenant_id' => $this->tenant->id,
        'student_id' => $this->studentUser->student->id,
    ]);

    app(ReviewStudentLeaveByCoach::class)($leave, $coach, true);

    $notification = expectStudentPush($this->studentUser, $this->registration, 'student_leave_coach_reviewed');

    expect($notification->data['status'])->toBe('coach_approved');
});

test('admin review of a leave request pushes to the student', function (): void {
    $leave = StudentLeaveRequest::factory()->create([
        'tenant_id' => $this->tenant->id,
        'student_id' => $this->studentUser->student->id,
    ]);

    app(ReviewStudentLeaveByAdmin::class)($leave, $this->admin, false, 'Dokumen kurang');

    $notification = expectStudentPush($this->studentUser, $this->registration, 'student_leave_admin_reviewed');

    expect($notification->data['status'])->toBe('rejected');
});

test('reviewing an injury report pushes to the student', function (): void {
    $injury = Injury::factory()->create([
        'tenant_id' => $this->tenant->id,
        'student_id' => $this->studentUser->student->id,
    ]);

    app(InjuryService::class)->review($this->admin, $injury, Injury::STATUS_APPROVED);

    $notification = expectStudentPush($this->studentUser, $this->registration, 'student_injury_reviewed');

    expect($notification->data['status'])->toBe(Injury::STATUS_APPROVED);
});

test('issuing a bill pushes to the student', function (): void {
    $billType = BillType::factory()->create(['tenant_id' => $this->tenant->id, 'billing_cycle' => 'one_time']);

    $bill = app(CreateFinanceBill::class)($this->admin, [
        'student_id' => $this->studentUser->student->id,
        'bill_type_id' => $billType->id,
        'title' => 'Biaya kaos',
    ]);

    $notification = expectStudentPush($this->studentUser, $this->registration, 'finance_bill_issued');

    expect($notification->source_id)->toBe($bill->id);
});

test('issuing bills to many students pushes to each of them', function (): void {
    $secondStudent = User::factory()->asStudent()->create(['tenant_id' => $this->tenant->id]);
    $secondRegistration = UserPushToken::factory()->create([
        'tenant_id' => $this->tenant->id,
        'user_id' => $secondStudent->id,
        'is_active' => true,
    ]);
    $billType = BillType::factory()->create(['tenant_id' => $this->tenant->id, 'billing_cycle' => 'one_time']);

    app(CreateFinanceBill::class)->createMany($this->admin, [
        'recipient_type' => CreateFinanceBill::TARGET_ALL,
        'bill_type_id' => $billType->id,
        'title' => 'Biaya turnamen',
    ]);

    expectStudentPush($this->studentUser, $this->registration, 'finance_bill_issued');
    expectStudentPush($secondStudent, $secondRegistration, 'finance_bill_issued');
});

test('cancelling a bill pushes to the student', function (): void {
    $bill = FinanceBill::factory()->create([
        'tenant_id' => $this->tenant->id,
        'student_id' => $this->studentUser->student->id,
        'status' => 'issued',
    ]);

    app(CancelFinanceBill::class)($this->admin, $bill);

    expectStudentPush($this->studentUser, $this->registration, 'finance_bill_cancelled');
});

test('recording a payment pushes to the student', function (): void {
    config(['finance.offline_payments_enabled' => true]);

    $bill = FinanceBill::factory()->create([
        'tenant_id' => $this->tenant->id,
        'student_id' => $this->studentUser->student->id,
        'amount_due' => 500000,
        'original_amount' => 500000,
        'status' => 'issued',
    ]);
    $token = $this->studentUser->createToken('student-module-push-test')->plainTextToken;
    $attempt = $this->withToken($token)
        ->postJson('/api/v1/pwa/student/bills/' . $bill->id . '/payment-attempts', [
            'amount' => 500000,
            'payment_method_id' => (string) PaymentMethod::query()->where('tenant_id', $this->tenant->id)->where('code', 'transfer')->value('id'),
        ])
        ->assertCreated()
        ->json('data');

    app(SettleFinancePayment::class)($this->admin, $attempt['id']);

    expectStudentPush($this->studentUser, $this->registration, 'finance_payment_settled');
});

test('completing a marketplace order pushes to the buyer', function (): void {
    $order = MarketplaceOrder::factory()->create([
        'tenant_id' => $this->tenant->id,
        'buyer_user_id' => $this->studentUser->id,
        'status' => 'pending',
    ]);

    app(CompleteMarketplaceOrder::class)($this->admin, (string) $order->id, ['payment_method' => 'cash']);

    $notification = expectStudentPush($this->studentUser, $this->registration, 'marketplace_order_completed');

    expect($notification->source_id)->toBe($order->id);
});

test('no student module push is sent while Firebase is disabled', function (): void {
    config()->set('services.firebase.enabled', false);
    $bill = FinanceBill::factory()->create([
        'tenant_id' => $this->tenant->id,
        'student_id' => $this->studentUser->student->id,
        'status' => 'issued',
    ]);

    app(CancelFinanceBill::class)($this->admin, $bill);

    expect(Notification::query()->where('user_id', $this->studentUser->id)->where('type', 'finance_bill_cancelled')->exists())->toBeTrue();
    Queue::assertNotPushed(DispatchNotificationPushes::class);
});
