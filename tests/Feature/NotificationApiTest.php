<?php

use App\Livewire\SsbDatabaseNotifications;
use App\Models\Announcement;
use App\Models\CoachAttendanceEntry;
use App\Models\CoachProfile;
use App\Models\Employee;
use App\Models\FinanceBill;
use App\Models\FinancePaymentAttempt;
use App\Models\Notification;
use App\Models\Squad;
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
        ->and($component->instance()->getNotification($linkedNotification)->getBody())->toContain('Direksi Demo');

    $component->call('openNotification', $linkedNotification->id)
        ->assertDispatched('close-modal', id: 'database-notifications')
        ->assertRedirect($announcementUrl);

    expect($linkedNotification->refresh()->read_at)->not->toBeNull();
});

test('payment notification opens the related bill detail', function (): void {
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
        ->toBe(route('filament.ssb.resources.finance-bills.view', ['record' => $bill]));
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
