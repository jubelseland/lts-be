<?php

use App\Jobs\AutoCompleteOpenedTrainingSessions;
use App\Jobs\DispatchNotificationPushes;
use App\Jobs\SendNotificationPush;
use App\Models\CalendarEvent;
use App\Models\CoachSquadAssignment;
use App\Models\Notification;
use App\Models\Role;
use App\Models\Squad;
use App\Models\Tenant;
use App\Models\TenantSetting;
use App\Models\TrainingPeriod;
use App\Models\TrainingScheduleTemplate;
use App\Models\TrainingSession;
use App\Models\User;
use App\Models\UserPushToken;
use App\Services\CalendarEventService;
use App\Services\NotificationService;
use App\Services\TrainingSessionGenerator;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Queue;

/*
 * A whole period of sessions is created or cancelled at once, so each recipient gets one summary per squad, not one notification per session.
 */

beforeEach(function (): void {
    $this->seed();
    Carbon::setTestNow(Carbon::parse('2026-12-17 09:00:00', 'Asia/Jakarta'));

    $this->tenant = Tenant::query()->where('slug', 'development')->firstOrFail();
    $this->admin = User::factory()->create(['tenant_id' => $this->tenant->id]);
    $this->admin->roles()->attach(Role::query()->where('tenant_id', $this->tenant->id)->where('code', 'admin')->value('id'));
    $this->coach = User::factory()->asCoach()->create(['tenant_id' => $this->tenant->id]);
    $this->studentUser = User::factory()->asStudent()->create(['tenant_id' => $this->tenant->id]);
    $this->squad = batchSquad($this->tenant, $this->studentUser, $this->coach);
});

afterEach(function (): void {
    Carbon::setTestNow();
});

function batchSquad(Tenant $tenant, ?User $studentUser = null, ?User $coach = null): Squad
{
    $squad = Squad::factory()->create(['tenant_id' => $tenant->id]);

    if ($studentUser !== null) {
        $squad->memberships()->create([
            'tenant_id' => $tenant->id,
            'student_id' => $studentUser->student->id,
            'starts_at' => '2026-01-01',
            'status' => 'active',
            'source' => 'manual',
        ]);
    }

    if ($coach !== null) {
        CoachSquadAssignment::factory()->create([
            'tenant_id' => $tenant->id,
            'coach_profile_id' => $coach->coachProfile->id,
            'squad_id' => $squad->id,
        ]);
    }

    return $squad;
}

function batchTemplate(Tenant $tenant, Squad $squad, int $dayOfWeek, string $from, string $to): TrainingScheduleTemplate
{
    $period = TrainingPeriod::factory()->create(['tenant_id' => $tenant->id, 'start_date' => $from, 'end_date' => $to]);

    return TrainingScheduleTemplate::factory()->create([
        'tenant_id' => $tenant->id,
        'training_period_id' => $period->id,
        'squad_id' => $squad->id,
        'day_of_week' => $dayOfWeek,
        'starts_on' => $from,
        'ends_on' => $to,
        'is_active' => true,
    ]);
}

function batchNotifications(User $user): int
{
    return Notification::query()->where('user_id', $user->id)->where('type', 'training_schedule_changed')->count();
}

test('generating a four month schedule sends one summary instead of one notification per session', function (): void {
    $template = batchTemplate($this->tenant, $this->squad, 1, '2027-01-04', '2027-04-26');

    $created = app(TrainingSessionGenerator::class)->generateForTemplate($template);

    expect($created)->toBe(17);

    foreach ([$this->admin, $this->coach, $this->studentUser] as $recipient) {
        expect(batchNotifications($recipient))->toBe(1);
    }

    $notification = Notification::query()->where('user_id', $this->studentUser->id)->where('type', 'training_schedule_changed')->firstOrFail();

    expect($notification->title_id)->toStartWith('Jadwal latihan baru')
        ->and($notification->message_id)->toContain('17 sesi latihan baru 2027-01-04 sampai 2027-04-26')
        ->and($notification->data['action'])->toBe('generated')
        ->and($notification->data['session_count'])->toBe(17)
        ->and($notification->data['date_from'])->toBe('2027-01-04')
        ->and($notification->data['date_to'])->toBe('2027-04-26');
});

test('running the generator again without new sessions stays silent', function (): void {
    $template = batchTemplate($this->tenant, $this->squad, 1, '2027-01-04', '2027-02-01');
    $generator = app(TrainingSessionGenerator::class);

    $generator->generateForTemplate($template);
    $generator->generateForTemplate($template);

    expect(batchNotifications($this->admin))->toBe(1)
        ->and(TrainingSession::query()->where('schedule_template_id', $template->id)->count())->toBe(5);
});

test('one session created alone is announced as a single date', function (): void {
    $template = batchTemplate($this->tenant, $this->squad, 1, '2027-01-04', '2027-01-10');

    app(TrainingSessionGenerator::class)->generateForTemplate($template);

    $notification = Notification::query()->where('user_id', $this->admin->id)->where('type', 'training_schedule_changed')->firstOrFail();

    expect($notification->message_id)->toContain('Ada 1 sesi latihan baru pada 2027-01-04');
});

test('generating for a whole SSB sends one summary per squad even with several templates', function (): void {
    $otherSquad = batchSquad($this->tenant);
    batchTemplate($this->tenant, $this->squad, 1, '2027-01-04', '2027-01-31');
    batchTemplate($this->tenant, $this->squad, 3, '2027-01-04', '2027-01-31');
    batchTemplate($this->tenant, $otherSquad, 2, '2027-01-04', '2027-01-31');

    $created = app(TrainingSessionGenerator::class)->generateForTenant((string) $this->tenant->id);

    expect($created)->toBe(12)
        ->and(batchNotifications($this->studentUser))->toBe(1)
        ->and(batchNotifications($this->admin))->toBe(2)
        ->and(Notification::query()->where('user_id', $this->studentUser->id)->firstOrFail()->data['session_count'])->toBe(8);
});

test('a holiday that cancels many sessions sends one summary per squad with the reason', function (): void {
    foreach (['2027-01-05', '2027-01-06', '2027-01-07'] as $date) {
        TrainingSession::factory()->create([
            'tenant_id' => $this->tenant->id,
            'squad_id' => $this->squad->id,
            'training_period_id' => null,
            'session_date' => $date,
            'status' => TrainingSession::STATUS_SCHEDULED,
        ]);
    }

    app(CalendarEventService::class)->create($this->admin, [
        'title' => 'Libur Tahun Baru',
        'type' => CalendarEvent::TYPE_HOLIDAY,
        'start_date' => '2027-01-05',
        'end_date' => '2027-01-07',
        'affects_training' => true,
    ]);

    $notification = Notification::query()->where('user_id', $this->studentUser->id)->where('type', 'training_schedule_changed')->firstOrFail();

    expect(batchNotifications($this->studentUser))->toBe(1)
        ->and(batchNotifications($this->admin))->toBe(1)
        ->and($notification->title_id)->toStartWith('Sesi latihan dibatalkan')
        ->and($notification->message_id)->toContain('3 sesi latihan 2027-01-05 sampai 2027-01-07 dibatalkan')
        ->and($notification->message_id)->toContain('Dilewati karena Libur Tahun Baru')
        ->and($notification->data['action'])->toBe('cancelled');
});

test('a holiday with no sessions in range sends nothing', function (): void {
    app(CalendarEventService::class)->create($this->admin, [
        'title' => 'Libur Kosong',
        'type' => CalendarEvent::TYPE_HOLIDAY,
        'start_date' => '2027-02-01',
        'end_date' => '2027-02-02',
        'affects_training' => true,
    ]);

    expect(Notification::query()->where('type', 'training_schedule_changed')->count())->toBe(0);
});

test('an automatically completed session stays in the bell but never pushes to a device', function (): void {
    config()->set('services.firebase.enabled', true);
    Queue::fake();
    TenantSetting::factory()->create(['tenant_id' => $this->tenant->id, 'timezone' => 'Asia/Jakarta']);
    Carbon::setTestNow(Carbon::parse('2026-12-17 18:00:00', 'Asia/Jakarta'));
    $device = UserPushToken::factory()->create(['tenant_id' => $this->tenant->id, 'user_id' => $this->admin->id, 'is_active' => true]);
    $session = TrainingSession::factory()->create([
        'tenant_id' => $this->tenant->id,
        'squad_id' => $this->squad->id,
        'training_period_id' => null,
        'session_date' => '2026-12-17',
        'attendance_opened_at' => Carbon::parse('2026-12-17 17:00:00', 'Asia/Jakarta')->utc(),
    ]);

    (new AutoCompleteOpenedTrainingSessions)->handle();

    $notification = Notification::query()->where('user_id', $this->admin->id)->where('source_id', $session->id)->firstOrFail();

    expect($notification->data['action'])->toBe('completed')
        ->and($notification->isPushSuppressed())->toBeTrue()
        ->and($notification->isDeliverableByPush())->toBeFalse()
        ->and($session->refresh()->status)->toBe(TrainingSession::STATUS_COMPLETED);

    Queue::assertNothingPushed();

    (new DispatchNotificationPushes($notification->id))->handle();

    Queue::assertNotPushed(SendNotificationPush::class);
    expect($device->refresh()->is_active)->toBeTrue();
});

test('a session completed by a person still pushes', function (): void {
    config()->set('services.firebase.enabled', true);
    Queue::fake();

    $session = TrainingSession::factory()->create([
        'tenant_id' => $this->tenant->id,
        'squad_id' => $this->squad->id,
        'training_period_id' => null,
        'session_date' => '2026-12-17',
    ]);

    app(NotificationService::class)->notifyTrainingSessionChange($session, 'completed', $this->coach);

    $notification = Notification::query()->where('user_id', $this->admin->id)->where('source_id', $session->id)->firstOrFail();

    expect($notification->isPushSuppressed())->toBeFalse()
        ->and($notification->isDeliverableByPush())->toBeTrue();

    Queue::assertPushed(DispatchNotificationPushes::class, fn (DispatchNotificationPushes $job): bool => $job->notificationId === $notification->id);
});
