<?php

use App\Livewire\SsbDatabaseNotifications;
use App\Models\Announcement;
use App\Models\CoachAttendanceEntry;
use App\Models\CoachProfile;
use App\Models\Employee;
use App\Models\EmployeeLeaveRequest;
use App\Models\FinanceBill;
use App\Models\FinancePaymentAttempt;
use App\Models\Notification;
use App\Models\Squad;
use App\Models\Student;
use App\Models\StudentLeaveRequest;
use App\Models\Tenant;
use App\Models\TrainingSession;
use App\Models\User;
use Filament\Facades\Filament;
use Livewire\Livewire;

beforeEach(function (): void {
    $this->seed();
    $this->tenant = Tenant::query()->where('slug', 'development')->firstOrFail();
});

test('notification list exposes status and supports status filtering', function (): void {
    $tenant = $this->tenant;
    $user = User::factory()->asStudent()->create(['tenant_id' => $tenant->id]);
    $token = $user->createToken('notification-api')->plainTextToken;
    $notification = Notification::factory()->create([
        'tenant_id' => $tenant->id,
        'user_id' => $user->id,
    ]);

    $this->withToken($token)
        ->getJson('/api/v1/pwa/notifications?status=unread')
        ->assertOk()
        ->assertJsonPath('data.0.id', (string) $notification->id)
        ->assertJsonPath('data.0.status', Notification::STATUS_UNREAD)
        ->assertJsonPath('meta.total', 1);

    $notification->update(['read_at' => now()]);

    $this->withToken($token)
        ->getJson('/api/v1/pwa/notifications?status=read')
        ->assertOk()
        ->assertJsonPath('data.0.status', Notification::STATUS_READ)
        ->assertJsonPath('meta.total', 1);
});

test('every Firebase-backed notification type is available in the PWA API and renders in the web bell', function (): void {
    $types = [
        'announcement',
        'training_schedule_changed',
        'student_attendance_recorded',
        'coach_check_in',
        'coach_check_out',
        'employee_check_in',
        'employee_check_out',
        'student_leave_submitted',
        'student_leave_coach_reviewed',
        'student_leave_admin_reviewed',
        'employee_leave_submitted',
        'employee_leave_reviewed',
        'finance_bill_issued',
        'finance_bill_cancelled',
        'finance_payment_attempt_created',
        'finance_payment_settled',
        'marketplace_order_created',
        'marketplace_order_cancelled',
        'marketplace_order_completed',
        'student_injury_submitted',
        'student_injury_reviewed',
    ];
    $user = User::factory()->asStudent()->create(['tenant_id' => $this->tenant->id]);
    $token = $user->createToken('all-notification-types')->plainTextToken;
    $notifications = collect($types)->map(fn (string $type): Notification => Notification::factory()->create([
        'tenant_id' => $this->tenant->id,
        'user_id' => $user->id,
        'type' => $type,
        'title' => ['id' => 'Judul ' . $type],
        'message' => ['id' => 'Pesan ' . $type],
    ]));

    $response = $this->withToken($token)
        ->getJson('/api/v1/pwa/notifications?per_page=100')
        ->assertOk()
        ->assertJsonCount(count($types), 'data');

    expect(collect($response->json('data'))->pluck('type')->all())
        ->toEqualCanonicalizing($types);

    Filament::setCurrentPanel(Filament::getPanel('ssb'));
    $component = new SsbDatabaseNotifications;

    foreach ($notifications as $notification) {
        $rendered = $component->getNotification($notification);

        expect($rendered->getTitle())->toBe('Judul ' . $notification->type)
            ->and($rendered->getBody())->toBe('Pesan ' . $notification->type)
            ->and($rendered->getIcon())->not->toBeNull();
    }
});

test('notification API can delete one notification and all notifications', function (): void {
    $tenant = $this->tenant;
    $user = User::factory()->asStudent()->create(['tenant_id' => $tenant->id]);
    $token = $user->createToken('notification-delete-api')->plainTextToken;
    $notification = Notification::factory()->create([
        'tenant_id' => $tenant->id,
        'user_id' => $user->id,
    ]);

    $this->withToken($token)
        ->deleteJson('/api/v1/pwa/notifications/' . $notification->id)
        ->assertOk();

    expect(Notification::query()->whereKey($notification->id)->exists())->toBeFalse();

    Notification::factory()->count(2)->create([
        'tenant_id' => $tenant->id,
        'user_id' => $user->id,
    ]);

    $this->withToken($token)
        ->deleteJson('/api/v1/pwa/notifications')
        ->assertOk()
        ->assertJsonPath('data.deleted_count', 2);

    expect(Notification::query()->where('tenant_id', $tenant->id)->where('user_id', $user->id)->count())->toBe(0);
});

test('web notification actions use the scoped read, delete, and read-all endpoints', function (): void {
    $user = User::factory()->asStudent()->create(['tenant_id' => $this->tenant->id]);
    $otherUser = User::factory()->asStudent()->create(['tenant_id' => $this->tenant->id]);
    $readNotification = Notification::factory()->create([
        'tenant_id' => $this->tenant->id,
        'user_id' => $user->id,
    ]);
    $deletedNotification = Notification::factory()->create([
        'tenant_id' => $this->tenant->id,
        'user_id' => $user->id,
    ]);
    $remainingNotification = Notification::factory()->create([
        'tenant_id' => $this->tenant->id,
        'user_id' => $user->id,
    ]);
    $otherNotification = Notification::factory()->create([
        'tenant_id' => $this->tenant->id,
        'user_id' => $otherUser->id,
    ]);

    $this->actingAs($user)
        ->patchJson(route('notifications.read', ['notification' => $readNotification]))
        ->assertOk()
        ->assertJsonPath('data.id', (string) $readNotification->id);

    $this->actingAs($user)
        ->deleteJson(route('notifications.destroy', ['notification' => $deletedNotification]))
        ->assertOk()
        ->assertJsonPath('data.id', (string) $deletedNotification->id);

    $this->actingAs($user)
        ->postJson(route('notifications.read-all'))
        ->assertOk()
        ->assertJsonPath('data.updated_count', 1);

    expect($readNotification->refresh()->read_at)->not->toBeNull()
        ->and(Notification::query()->whereKey($deletedNotification->id)->exists())->toBeFalse()
        ->and($remainingNotification->refresh()->read_at)->not->toBeNull()
        ->and($otherNotification->refresh()->read_at)->toBeNull();
});

test('web notification bell reads app notifications and opens the related module', function (): void {
    $user = User::factory()->asStudent()->create(['tenant_id' => $this->tenant->id]);
    $announcement = Announcement::factory()->create(['tenant_id' => $this->tenant->id]);
    $linkedNotification = Notification::factory()->create([
        'tenant_id' => $this->tenant->id,
        'user_id' => $user->id,
        'type' => 'announcement',
        'data' => [
            'status' => 'published',
            'actor_name' => 'Direksi Demo',
            'actor_label' => 'Penerbit',
        ],
        'source_type' => Announcement::class,
        'source_id' => $announcement->id,
    ]);
    Filament::setCurrentPanel(Filament::getPanel('ssb'));

    $component = Livewire::actingAs($user)->test(SsbDatabaseNotifications::class);

    $announcementUrl = route('filament.ssb.resources.announcements.view', ['record' => $announcement]);

    expect($component->instance()->getUnreadNotificationsCount())->toBe(1)
        ->and($component->instance()->getNotificationUrl($linkedNotification))->toBe($announcementUrl)
        ->and($component->instance()->getNotificationPayload($linkedNotification)['url'])->toBe($announcementUrl)
        ->and($component->instance()->getNotification($linkedNotification)->getBody())->toContain('Direksi Demo');

    $component->call('openNotification', $linkedNotification->id)
        ->assertDispatched('close-modal', id: 'database-notifications')
        ->assertRedirect($announcementUrl);

    expect($linkedNotification->refresh()->read_at)->not->toBeNull();

    $linkedNotification->update(['read_at' => null]);

    $this->actingAs($user)
        ->get(route('notifications.open', ['notification' => $linkedNotification]))
        ->assertRedirect($announcementUrl);

    expect($linkedNotification->refresh()->read_at)->not->toBeNull();
});

test('web notification bell shows the exact unread count above ninety-nine', function (): void {
    Filament::setCurrentPanel(Filament::getPanel('ssb'));

    $user = User::factory()->asStudent()->create(['tenant_id' => $this->tenant->id]);
    $component = Livewire::actingAs($user)->test(SsbDatabaseNotifications::class);
    $trigger = $component->instance()->getTrigger();
    $rendered = $trigger?->with(['unreadNotificationsCount' => 150])->render();

    expect($rendered)
        ->toContain('150')
        ->not->toContain('99+');
});

test('web notification clear action sends success feedback and closes the modal', function (): void {
    Filament::setCurrentPanel(Filament::getPanel('ssb'));

    $user = User::factory()->asStudent()->create(['tenant_id' => $this->tenant->id]);
    Notification::factory()->count(2)->create([
        'tenant_id' => $this->tenant->id,
        'user_id' => $user->id,
    ]);

    Livewire::actingAs($user)
        ->test(SsbDatabaseNotifications::class)
        ->call('clearNotifications')
        ->assertNotified('Semua notifikasi berhasil dihapus');

    expect(Notification::query()
        ->where('tenant_id', $this->tenant->id)
        ->where('user_id', $user->id)
        ->count())->toBe(0);
});

test('web notification mark all action sends success feedback', function (): void {
    Filament::setCurrentPanel(Filament::getPanel('ssb'));

    $user = User::factory()->asStudent()->create(['tenant_id' => $this->tenant->id]);
    $notifications = Notification::factory()->count(2)->create([
        'tenant_id' => $this->tenant->id,
        'user_id' => $user->id,
    ]);

    Livewire::actingAs($user)
        ->test(SsbDatabaseNotifications::class)
        ->call('markAllNotificationsAsRead')
        ->assertNotified('Semua notifikasi ditandai dibaca');

    expect($notifications->fresh()->every(fn (Notification $notification): bool => $notification->read_at !== null))->toBeTrue();
});

test('web notification payload uses an icon for each module', function (): void {
    $user = User::factory()->asStudent()->create(['tenant_id' => $this->tenant->id]);
    $expectedIcons = collect([
        'finance_bill_issued' => 'payment',
        'student_leave_submitted' => 'leave',
        'student_injury_submitted' => 'injury',
        'marketplace_order_created' => 'marketplace',
        'training_schedule_changed' => 'training',
    ]);
    $notifications = $expectedIcons->keys()->map(fn (string $type): Notification => Notification::factory()->create([
        'tenant_id' => $this->tenant->id,
        'user_id' => $user->id,
        'type' => $type,
    ]));

    Filament::setCurrentPanel(Filament::getPanel('ssb'));
    $component = Livewire::actingAs($user)->test(SsbDatabaseNotifications::class);

    foreach ($notifications as $notification) {
        expect($component->instance()->getNotificationPayload($notification)['icon'])
            ->toBe($expectedIcons[$notification->type]);
    }
});

test('payment notification opens the payment verification table', function (): void {
    $user = User::factory()->asStudent()->create(['tenant_id' => $this->tenant->id]);
    $bill = FinanceBill::factory()->create(['tenant_id' => $this->tenant->id]);
    $attempt = FinancePaymentAttempt::factory()->create([
        'tenant_id' => $this->tenant->id,
        'finance_bill_id' => $bill->id,
    ]);
    $notification = Notification::factory()->create([
        'tenant_id' => $this->tenant->id,
        'user_id' => $user->id,
        'type' => 'finance_payment_attempt_created',
        'data' => ['payment_attempt_id' => (string) $attempt->id],
        'source_type' => FinancePaymentAttempt::class,
        'source_id' => $attempt->id,
    ]);
    Filament::setCurrentPanel(Filament::getPanel('ssb'));

    $component = Livewire::actingAs($user)->test(SsbDatabaseNotifications::class);

    expect($component->instance()->getNotificationUrl($notification))
        ->toBe(route('filament.ssb.resources.finance-payment-attempts.index', ['search' => $bill->student->name]));
});

test('leave notifications open their tables by searching the subject name', function (): void {
    $user = User::factory()->asStudent()->create(['tenant_id' => $this->tenant->id]);
    $student = Student::factory()->create([
        'tenant_id' => $this->tenant->id,
        'name' => 'Siswa Tujuan Notifikasi',
    ]);
    $studentLeave = StudentLeaveRequest::factory()->create([
        'tenant_id' => $this->tenant->id,
        'student_id' => $student->id,
    ]);
    $employee = Employee::factory()->create([
        'tenant_id' => $this->tenant->id,
        'full_name' => 'Official Tujuan Notifikasi',
    ]);
    $employeeLeave = EmployeeLeaveRequest::factory()->create([
        'tenant_id' => $this->tenant->id,
        'employee_id' => $employee->id,
    ]);
    $studentNotification = Notification::factory()->create([
        'tenant_id' => $this->tenant->id,
        'user_id' => $user->id,
        'type' => 'student_leave_submitted',
        'data' => ['student_leave_id' => (string) $studentLeave->id],
        'source_type' => StudentLeaveRequest::class,
        'source_id' => $studentLeave->id,
    ]);
    $employeeNotification = Notification::factory()->create([
        'tenant_id' => $this->tenant->id,
        'user_id' => $user->id,
        'type' => 'employee_leave_submitted',
        'data' => ['employee_leave_id' => (string) $employeeLeave->id],
        'source_type' => EmployeeLeaveRequest::class,
        'source_id' => $employeeLeave->id,
    ]);

    Filament::setCurrentPanel(Filament::getPanel('ssb'));
    $component = Livewire::actingAs($user)->test(SsbDatabaseNotifications::class);

    expect($component->instance()->getNotificationUrl($studentNotification))
        ->toBe(route('filament.ssb.resources.student-leaves.index', ['search' => $student->name]))
        ->and($component->instance()->getNotificationUrl($employeeNotification))
        ->toBe(route('filament.ssb.resources.employee-leaves.index', ['search' => $employee->full_name]));
});

test('web notification inbox keeps read notifications and paginates older records', function (): void {
    $user = User::factory()->asStudent()->create(['tenant_id' => $this->tenant->id]);
    $readNotification = Notification::factory()->create([
        'tenant_id' => $this->tenant->id,
        'user_id' => $user->id,
        'read_at' => now()->subMinute(),
        'created_at' => now(),
    ]);
    Notification::factory()->count(20)->create([
        'tenant_id' => $this->tenant->id,
        'user_id' => $user->id,
        'created_at' => now()->subMinutes(5),
    ]);

    Filament::setCurrentPanel(Filament::getPanel('ssb'));

    $component = Livewire::actingAs($user)->test(SsbDatabaseNotifications::class);
    $notifications = $component->instance()->getNotifications();

    expect($notifications->perPage())->toBe(20)
        ->and($notifications->hasPages())->toBeTrue()
        ->and($notifications->getCollection()->pluck('id'))->toContain($readNotification->id)
        ->and($component->instance()->getUnreadNotificationsCount())->toBe(20);
});

test('web notification inbox feed returns every page with total counts', function (): void {
    $user = User::factory()->asStudent()->create(['tenant_id' => $this->tenant->id]);
    $readNotification = Notification::factory()->create([
        'tenant_id' => $this->tenant->id,
        'user_id' => $user->id,
        'read_at' => now()->subMinute(),
    ]);
    Notification::factory()->count(21)->create([
        'tenant_id' => $this->tenant->id,
        'user_id' => $user->id,
    ]);

    Filament::setCurrentPanel(Filament::getPanel('ssb'));

    $component = Livewire::actingAs($user)->test(SsbDatabaseNotifications::class);
    $firstPage = $component->instance()->getNotificationFeed();
    $secondPage = $component->instance()->getNotificationFeed(2);
    $unreadPage = $component->instance()->getNotificationFeed(1, 'unread');

    expect($firstPage['data'])->toHaveCount(20)
        ->and($secondPage['data'])->toHaveCount(2)
        ->and($firstPage['meta'])->toMatchArray([
            'page' => 1,
            'per_page' => 20,
            'total' => 22,
            'unread_count' => 21,
            'has_more' => true,
        ])
        ->and($secondPage['meta']['has_more'])->toBeFalse()
        ->and($unreadPage['meta']['total'])->toBe(21)
        ->and(collect($unreadPage['data'])->pluck('id')->all())
        ->not->toContain((string) $readNotification->id);
});

test('web notification details enrich legacy session and coach notifications from their source records', function (): void {
    $user = User::factory()->asStudent()->create(['tenant_id' => $this->tenant->id]);
    $employee = Employee::factory()->create([
        'tenant_id' => $this->tenant->id,
        'full_name' => 'Coach Legacy',
    ]);
    $coach = CoachProfile::factory()->create([
        'tenant_id' => $this->tenant->id,
        'employee_id' => $employee->id,
    ]);
    $squad = Squad::factory()->create([
        'tenant_id' => $this->tenant->id,
        'name' => 'Tim U-14 Legacy',
    ]);
    $session = TrainingSession::factory()->create([
        'tenant_id' => $this->tenant->id,
        'squad_id' => $squad->id,
        'coach_profile_id' => $coach->id,
        'session_date' => '2026-09-20',
        'start_time' => '18:40',
        'end_time' => '19:40',
        'location' => 'Lapangan Utama',
    ]);
    $entry = CoachAttendanceEntry::factory()->create([
        'tenant_id' => $this->tenant->id,
        'training_session_id' => $session->id,
        'coach_profile_id' => $coach->id,
    ]);
    $legacySessionNotification = Notification::factory()->create([
        'tenant_id' => $this->tenant->id,
        'user_id' => $user->id,
        'type' => 'training_schedule_changed',
        'title' => ['id' => 'Absensi sesi latihan dibuka'],
        'message' => ['id' => 'Absensi sesi latihan telah dibuka.'],
        'data' => ['training_session_id' => (string) $session->id, 'action' => 'attendance_opened', 'status' => 'scheduled'],
        'source_type' => TrainingSession::class,
        'source_id' => $session->id,
    ]);
    $legacyCoachNotification = Notification::factory()->create([
        'tenant_id' => $this->tenant->id,
        'user_id' => $user->id,
        'type' => 'coach_check_in',
        'title' => ['id' => 'Coach check-in'],
        'message' => ['id' => 'Coach berhasil check-in untuk sesi latihan.'],
        'data' => ['coach_attendance_id' => (string) $entry->id, 'training_session_id' => (string) $session->id],
        'source_type' => CoachAttendanceEntry::class,
        'source_id' => $entry->id,
    ]);

    Filament::setCurrentPanel(Filament::getPanel('ssb'));
    $component = Livewire::actingAs($user)->test(SsbDatabaseNotifications::class);
    $sessionListItem = $component->instance()->getNotification($legacySessionNotification);
    $legacyCoachListItem = $component->instance()->getNotification($legacyCoachNotification);

    expect($sessionListItem->getTitle())->toContain('Tim U-14 Legacy')
        ->and($sessionListItem->getBody())->toContain('Coach Legacy', '2026-09-20', '18:40 - 19:40', 'Lapangan Utama')
        ->and($legacyCoachListItem->getTitle())->toContain('Coach Legacy')
        ->and($legacyCoachListItem->getBody())->toContain('Tim U-14 Legacy', 'Lapangan Utama');
});

test('web notification actions keep read rows and stay scoped to the acting user', function (): void {
    $user = User::factory()->asStudent()->create(['tenant_id' => $this->tenant->id]);
    $otherUser = User::factory()->asStudent()->create(['tenant_id' => $this->tenant->id]);
    $userNotification = Notification::factory()->create([
        'tenant_id' => $this->tenant->id,
        'user_id' => $user->id,
    ]);
    $otherUserNotification = Notification::factory()->create([
        'tenant_id' => $this->tenant->id,
        'user_id' => $otherUser->id,
    ]);

    Filament::setCurrentPanel(Filament::getPanel('ssb'));

    $component = Livewire::actingAs($user)->test(SsbDatabaseNotifications::class);

    $component->call('markNotificationAsRead', $userNotification->id);

    expect($userNotification->refresh()->read_at)->not->toBeNull()
        ->and($component->instance()->getNotificationsQuery()->whereKey($userNotification->id)->exists())->toBeTrue();

    $component->call('removeNotification', $otherUserNotification->id);

    expect(Notification::query()->whereKey($otherUserNotification->id)->exists())->toBeTrue();

    $component->call('removeNotification', $userNotification->id);

    expect(Notification::query()->whereKey($userNotification->id)->exists())->toBeFalse();
});
