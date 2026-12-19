<?php

use App\Jobs\DispatchNotificationPushes;
use App\Models\FinanceBill;
use App\Models\FinancePaymentAttempt;
use App\Models\Notification;
use App\Models\Squad;
use App\Models\StudentLeaveRequest;
use App\Models\Tenant;
use App\Models\TrainingSession;
use App\Models\User;
use App\Models\UserPushToken;
use App\Services\StudentReminderService;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Queue;

beforeEach(function (): void {
    $this->seed();
    config()->set('services.firebase.enabled', true);
    Queue::fake();
    Carbon::setTestNow(Carbon::parse('2026-12-17 09:00:00', 'Asia/Jakarta'));

    $this->tenant = Tenant::query()->where('slug', 'development')->firstOrFail();
    $this->studentUser = User::factory()->asStudent()->create(['tenant_id' => $this->tenant->id]);
    UserPushToken::factory()->create([
        'tenant_id' => $this->tenant->id,
        'user_id' => $this->studentUser->id,
        'is_active' => true,
    ]);
});

afterEach(function (): void {
    Carbon::setTestNow();
});

function reminderBill(Tenant $tenant, User $studentUser, string $dueDate, array $attributes = []): FinanceBill
{
    return FinanceBill::factory()->create([
        'tenant_id' => $tenant->id,
        'student_id' => $studentUser->student->id,
        'due_date' => $dueDate,
        'status' => 'issued',
        ...$attributes,
    ]);
}

function reminderCount(User $user, string $type): int
{
    return Notification::query()->where('user_id', $user->id)->where('type', $type)->count();
}

function runReminders(): void
{
    test()->artisan('student-reminders:send')->assertSuccessful();
}

test('a bill due in three days reminds the student and reaches the push pipeline', function (): void {
    $bill = reminderBill($this->tenant, $this->studentUser, '2026-12-20');

    runReminders();

    $notification = Notification::query()->where('user_id', $this->studentUser->id)->where('type', StudentReminderService::BILL_DUE_SOON)->firstOrFail();

    expect($notification->source_id)->toBe($bill->id)
        ->and($notification->title_id)->toBe('Tagihan jatuh tempo 3 hari lagi')
        ->and($notification->data['due_date'])->toBe('2026-12-20');
    Queue::assertPushed(
        DispatchNotificationPushes::class,
        fn (DispatchNotificationPushes $job): bool => $job->notificationId === $notification->id,
    );
});

test('a bill due today and a bill three days overdue each remind the student', function (): void {
    reminderBill($this->tenant, $this->studentUser, '2026-12-17');
    reminderBill($this->tenant, $this->studentUser, '2026-12-14', ['status' => 'partially_paid']);

    runReminders();

    expect(reminderCount($this->studentUser, StudentReminderService::BILL_DUE_TODAY))->toBe(1)
        ->and(reminderCount($this->studentUser, StudentReminderService::BILL_OVERDUE))->toBe(1);
});

test('bills on other days, settled bills, and bills with a payment waiting for review get no reminder', function (): void {
    reminderBill($this->tenant, $this->studentUser, '2026-12-19');
    reminderBill($this->tenant, $this->studentUser, '2026-12-17', ['status' => 'paid']);
    reminderBill($this->tenant, $this->studentUser, '2026-12-17', ['status' => 'cancelled']);
    $underReview = reminderBill($this->tenant, $this->studentUser, '2026-12-17');
    FinancePaymentAttempt::factory()->create([
        'tenant_id' => $this->tenant->id,
        'finance_bill_id' => $underReview->id,
        'status' => 'pending',
    ]);

    runReminders();

    expect(Notification::query()->where('user_id', $this->studentUser->id)->count())->toBe(0);
});

test('running the reminders again does not remind the student twice', function (): void {
    reminderBill($this->tenant, $this->studentUser, '2026-12-17');

    runReminders();
    runReminders();
    Carbon::setTestNow(Carbon::parse('2026-12-17 15:00:00', 'Asia/Jakarta'));
    runReminders();

    expect(reminderCount($this->studentUser, StudentReminderService::BILL_DUE_TODAY))->toBe(1);
});

test('bill reminders wait for the morning in the tenant time zone', function (): void {
    reminderBill($this->tenant, $this->studentUser, '2026-12-17');

    Carbon::setTestNow(Carbon::parse('2026-12-17 03:00:00', 'Asia/Jakarta'));
    runReminders();
    expect(reminderCount($this->studentUser, StudentReminderService::BILL_DUE_TODAY))->toBe(0);

    Carbon::setTestNow(Carbon::parse('2026-12-17 22:00:00', 'Asia/Jakarta'));
    runReminders();
    expect(reminderCount($this->studentUser, StudentReminderService::BILL_DUE_TODAY))->toBe(0);

    Carbon::setTestNow(Carbon::parse('2026-12-17 08:00:00', 'Asia/Jakarta'));
    runReminders();
    expect(reminderCount($this->studentUser, StudentReminderService::BILL_DUE_TODAY))->toBe(1);
});

test('only the student who owns the bill is reminded', function (): void {
    $otherStudent = User::factory()->asStudent()->create(['tenant_id' => $this->tenant->id]);
    reminderBill($this->tenant, $otherStudent, '2026-12-17');

    runReminders();

    expect(reminderCount($this->studentUser, StudentReminderService::BILL_DUE_TODAY))->toBe(0)
        ->and(reminderCount($otherStudent, StudentReminderService::BILL_DUE_TODAY))->toBe(1);
});

test('an inactive student account is not reminded', function (): void {
    reminderBill($this->tenant, $this->studentUser, '2026-12-17');
    $this->studentUser->update(['is_active' => false]);

    runReminders();

    expect(reminderCount($this->studentUser, StudentReminderService::BILL_DUE_TODAY))->toBe(0);
});

test('an inactive tenant is not reminded', function (): void {
    reminderBill($this->tenant, $this->studentUser, '2026-12-17');
    $this->tenant->update(['status' => 'suspended']);

    runReminders();

    expect(reminderCount($this->studentUser, StudentReminderService::BILL_DUE_TODAY))->toBe(0);
});

/**
 * @return array{0: Squad, 1: TrainingSession}
 */
function reminderSession(Tenant $tenant, User $studentUser, string $date, array $attributes = [], ?Squad $squad = null): array
{
    if (! $squad instanceof Squad) {
        $squad = Squad::factory()->create(['tenant_id' => $tenant->id]);
        $squad->memberships()->create([
            'tenant_id' => $tenant->id,
            'student_id' => $studentUser->student->id,
            'starts_at' => '2026-12-01',
            'status' => 'active',
            'source' => 'manual',
        ]);
    }

    return [$squad, TrainingSession::factory()->create([
        'tenant_id' => $tenant->id,
        'training_period_id' => null,
        'squad_id' => $squad->id,
        'session_date' => $date,
        'start_time' => '16:00',
        'end_time' => '18:00',
        'location' => 'Lapangan Utama',
        ...$attributes,
    ])];
}

test('tomorrow training reminds the rostered student in the afternoon', function (): void {
    Carbon::setTestNow(Carbon::parse('2026-12-17 16:30:00', 'Asia/Jakarta'));
    [$squad, $session] = reminderSession($this->tenant, $this->studentUser, '2026-12-18');

    runReminders();

    $notification = Notification::query()->where('user_id', $this->studentUser->id)->where('type', StudentReminderService::TRAINING_TOMORROW)->firstOrFail();

    expect($notification->source_id)->toBe($session->id)
        ->and($notification->title_id)->toBe('Latihan besok · ' . $squad->name)
        ->and($notification->message_id)->toBe('Besok ada latihan pukul 16:00 - 18:00 di Lapangan Utama.');
    Queue::assertPushed(
        DispatchNotificationPushes::class,
        fn (DispatchNotificationPushes $job): bool => $job->notificationId === $notification->id,
    );
});

test('training reminders are sent once and not before the afternoon', function (): void {
    reminderSession($this->tenant, $this->studentUser, '2026-12-18');

    runReminders();
    expect(reminderCount($this->studentUser, StudentReminderService::TRAINING_TOMORROW))->toBe(0);

    Carbon::setTestNow(Carbon::parse('2026-12-17 16:00:00', 'Asia/Jakarta'));
    runReminders();
    Carbon::setTestNow(Carbon::parse('2026-12-17 18:00:00', 'Asia/Jakarta'));
    runReminders();

    expect(reminderCount($this->studentUser, StudentReminderService::TRAINING_TOMORROW))->toBe(1);
});

test('training that is today, later, or cancelled gets no reminder', function (): void {
    Carbon::setTestNow(Carbon::parse('2026-12-17 16:30:00', 'Asia/Jakarta'));
    [$squad] = reminderSession($this->tenant, $this->studentUser, '2026-12-17');
    reminderSession($this->tenant, $this->studentUser, '2026-12-19', squad: $squad);
    reminderSession($this->tenant, $this->studentUser, '2026-12-18', ['status' => TrainingSession::STATUS_CANCELLED], $squad);

    runReminders();

    expect(reminderCount($this->studentUser, StudentReminderService::TRAINING_TOMORROW))->toBe(0);
});

test('a student on approved leave is not reminded about training', function (): void {
    Carbon::setTestNow(Carbon::parse('2026-12-17 16:30:00', 'Asia/Jakarta'));
    reminderSession($this->tenant, $this->studentUser, '2026-12-18');
    StudentLeaveRequest::factory()->approved()->create([
        'tenant_id' => $this->tenant->id,
        'student_id' => $this->studentUser->student->id,
        'start_date' => '2026-12-18',
        'end_date' => '2026-12-19',
    ]);

    runReminders();

    expect(reminderCount($this->studentUser, StudentReminderService::TRAINING_TOMORROW))->toBe(0);
});

test('a student outside the squad is not reminded about its training', function (): void {
    Carbon::setTestNow(Carbon::parse('2026-12-17 16:30:00', 'Asia/Jakarta'));
    reminderSession($this->tenant, $this->studentUser, '2026-12-18');
    $outsider = User::factory()->asStudent()->create(['tenant_id' => $this->tenant->id]);

    runReminders();

    expect(reminderCount($outsider, StudentReminderService::TRAINING_TOMORROW))->toBe(0)
        ->and(reminderCount($this->studentUser, StudentReminderService::TRAINING_TOMORROW))->toBe(1);
});

test('training reminders reach rostered students only and not coaches or admins', function (): void {
    Carbon::setTestNow(Carbon::parse('2026-12-17 16:30:00', 'Asia/Jakarta'));
    reminderSession($this->tenant, $this->studentUser, '2026-12-18');

    runReminders();

    expect(Notification::query()->where('type', StudentReminderService::TRAINING_TOMORROW)->pluck('user_id')->all())
        ->toBe([$this->studentUser->id]);
});

test('the reminders run every hour in the scheduler', function (): void {
    $event = collect(app(Schedule::class)->events())
        ->first(fn ($event): bool => str_contains((string) $event->command, 'student-reminders:send'));

    expect($event)->not->toBeNull()
        ->and($event->expression)->toBe('0 * * * *')
        ->and($event->withoutOverlapping)->toBeTrue();
});
