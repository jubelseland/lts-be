<?php

use App\Enums\ImportKind;
use App\Models\Notification;
use App\Models\Role;
use App\Models\Tenant;
use App\Models\User;
use App\Models\UserPushToken;
use App\Services\FirebaseMessagingService;
use App\Services\NotificationDestinationResolver;
use Google\Auth\FetchAuthTokenInterface;
use GuzzleHttp\Client;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Middleware;
use GuzzleHttp\Psr7\Response;

/*
 * Every notification an SSB admin can receive must open the dashboard page it is about,
 * from the OS notification, from the in-page toast, and from the bell.
 */

beforeEach(function (): void {
    $this->seed();
    $this->tenant = Tenant::query()->where('slug', 'development')->firstOrFail();
    $this->admin = User::factory()->create(['tenant_id' => $this->tenant->id]);
    $this->admin->roles()->attach(Role::query()->where('tenant_id', $this->tenant->id)->where('code', 'admin')->value('id'));
});

/**
 * @param  array<string, mixed>  $data
 */
function dashboardNotification(User $user, string $type, array $data = []): Notification
{
    return Notification::factory()->create([
        'tenant_id' => $user->tenant_id,
        'user_id' => $user->id,
        'type' => $type,
        'source_type' => null,
        'source_id' => null,
        'data' => ['subject_name' => 'Budi', ...$data],
    ]);
}

test('every notification type an SSB admin receives opens a dashboard page', function (string $type, string $path): void {
    $notification = dashboardNotification($this->admin, $type);

    $destination = app(NotificationDestinationResolver::class)->forFilament($notification);

    expect($destination)->not->toBeNull()
        ->and(parse_url((string) $destination, PHP_URL_PATH))->toBe($path);
})->with([
    'training schedule' => ['training_schedule_changed', '/app/training-sessions'],
    'student leave submitted' => ['student_leave_submitted', '/app/student-leaves'],
    'student leave reviewed by coach' => ['student_leave_coach_reviewed', '/app/student-leaves'],
    'student leave reviewed by admin' => ['student_leave_admin_reviewed', '/app/student-leaves'],
    'official leave submitted' => ['employee_leave_submitted', '/app/employee-leaves'],
    'official leave reviewed' => ['employee_leave_reviewed', '/app/employee-leaves'],
    'injury submitted' => ['student_injury_submitted', '/app/injuries'],
    'injury reviewed' => ['student_injury_reviewed', '/app/injuries'],
    'student payment submitted' => ['finance_payment_attempt_created', '/app/finance-payment-attempts'],
    'student payment verified' => ['finance_proof_approved', '/app/finance-payment-attempts'],
    'student payment rejected' => ['finance_proof_rejected', '/app/finance-payment-attempts'],
    'marketplace order created' => ['marketplace_order_created', '/app/marketplace-orders'],
    'marketplace order cancelled' => ['marketplace_order_cancelled', '/app/marketplace-orders'],
    'announcement' => ['announcement', '/app/announcements'],
    'new student registration' => ['student_registration_submitted', '/app/students'],
    'competition entry approved' => ['competition_entry_approved', '/app/pendaftaran-kompetisi'],
    'competition entry rejected' => ['competition_entry_rejected', '/app/pendaftaran-kompetisi'],
    'competition entry withdrawn' => ['competition_entry_withdrawn', '/app/pendaftaran-kompetisi'],
    'competition entry disqualified' => ['competition_entry_disqualified', '/app/pendaftaran-kompetisi'],
    'competition payment verified' => ['competition_payment_verified', '/app/pendaftaran-kompetisi'],
    'competition payment rejected' => ['competition_payment_rejected', '/app/pendaftaran-kompetisi'],
    'subscription approved' => ['subscription_payment_approved', '/app/paket'],
    'subscription rejected' => ['subscription_payment_rejected', '/app/paket'],
    'subscription reminder' => ['subscription_reminder', '/app/paket'],
    'withdrawal requested' => ['ssb_withdrawal_requested', '/app/ssb-wallet-entries'],
    'bank payment received' => ['finance_payment_received', '/app/finance-payment-attempts'],
    'competition match scheduled' => ['competition_match_scheduled', '/app/pendaftaran-kompetisi'],
    'competition match completed' => ['competition_match_completed', '/app/pendaftaran-kompetisi'],
    'competition title won' => ['competition_entry_podium', '/app/juara-kompetisi'],
    'withdrawal paid' => ['ssb_withdrawal_paid', '/app/ssb-wallet-entries'],
    'withdrawal rejected' => ['ssb_withdrawal_rejected', '/app/ssb-wallet-entries'],
    'withdrawal cancelled' => ['ssb_withdrawal_cancelled', '/app/ssb-wallet-entries'],
]);

test('an import result opens the page of what was imported', function (string $type, ImportKind $kind, string $path): void {
    $notification = dashboardNotification($this->admin, $type, ['kind' => $kind->value]);

    $destination = app(NotificationDestinationResolver::class)->forFilament($notification);

    expect(parse_url((string) $destination, PHP_URL_PATH))->toBe($path);
})->with([
    'students imported' => ['import_completed', ImportKind::Student, '/app/students'],
    'officials imported' => ['import_completed', ImportKind::Employee, '/app/employees'],
    'students placed in squads' => ['import_completed', ImportKind::GlobalSquadStudent, '/app/squads'],
    'student import failed' => ['import_failed', ImportKind::Student, '/app/students'],
    'official import failed' => ['import_failed', ImportKind::Employee, '/app/employees'],
]);

test('an import result without a known kind has no destination instead of a wrong one', function (): void {
    $withoutKind = dashboardNotification($this->admin, 'import_completed', ['kind' => null]);
    $unknownKind = dashboardNotification($this->admin, 'import_completed', ['kind' => 'something-else']);

    expect(app(NotificationDestinationResolver::class)->forFilament($withoutKind))->toBeNull()
        ->and(app(NotificationDestinationResolver::class)->forFilament($unknownKind))->toBeNull();
});

test('a dashboard push carries the destination so the browser notification can open it', function (): void {
    config()->set('services.firebase.enabled', true);
    config()->set('services.firebase.project_id', 'test-project');

    $history = [];
    $handler = HandlerStack::create(new MockHandler([
        new Response(200, [], '{"name":"projects/test-project/messages/1"}'),
        new Response(200, [], '{"name":"projects/test-project/messages/2"}'),
    ]));
    $handler->push(Middleware::history($history));
    $credentials = new class implements FetchAuthTokenInterface
    {
        public function fetchAuthToken(?callable $httpHandler = null): array
        {
            return ['access_token' => 'test-access-token'];
        }

        public function getCacheKey(): string
        {
            return 'test-cache-key';
        }

        public function getLastReceivedToken(): ?array
        {
            return ['access_token' => 'test-access-token'];
        }
    };
    $withdrawal = dashboardNotification($this->admin, 'ssb_withdrawal_paid');
    $import = dashboardNotification($this->admin, 'import_completed', ['kind' => ImportKind::Student->value]);
    $registration = UserPushToken::factory()->create([
        'tenant_id' => $this->tenant->id,
        'user_id' => $this->admin->id,
        'token' => null,
        'firebase_installation_id' => 'test-dashboard-fid',
        'client_type' => UserPushToken::CLIENT_FILAMENT,
    ]);
    $messaging = new FirebaseMessagingService(
        app(NotificationDestinationResolver::class),
        new Client(['handler' => $handler]),
        $credentials,
    );

    $messaging->send($withdrawal, $registration);
    $messaging->send($import, $registration);

    $withdrawalData = json_decode((string) $history[0]['request']->getBody(), true, flags: JSON_THROW_ON_ERROR)['message']['data'];
    $importData = json_decode((string) $history[1]['request']->getBody(), true, flags: JSON_THROW_ON_ERROR)['message']['data'];

    expect(parse_url($withdrawalData['destination'], PHP_URL_PATH))->toBe('/app/ssb-wallet-entries')
        ->and(parse_url($importData['destination'], PHP_URL_PATH))->toBe('/app/students')
        ->and($withdrawalData['client_type'])->toBe(UserPushToken::CLIENT_FILAMENT)
        ->and($withdrawalData['open_url'])->toBe(route('notifications.open', ['notification' => $withdrawal->getKey()], absolute: false));
});

test('a PWA push never carries a dashboard destination', function (): void {
    config()->set('services.firebase.enabled', true);
    config()->set('services.firebase.project_id', 'test-project');

    $history = [];
    $handler = HandlerStack::create(new MockHandler([new Response(200, [], '{"name":"projects/test-project/messages/1"}')]));
    $handler->push(Middleware::history($history));
    $credentials = new class implements FetchAuthTokenInterface
    {
        public function fetchAuthToken(?callable $httpHandler = null): array
        {
            return ['access_token' => 'test-access-token'];
        }

        public function getCacheKey(): string
        {
            return 'test-cache-key';
        }

        public function getLastReceivedToken(): ?array
        {
            return ['access_token' => 'test-access-token'];
        }
    };
    $notification = dashboardNotification($this->admin, 'ssb_withdrawal_paid');
    $registration = UserPushToken::factory()->create([
        'tenant_id' => $this->tenant->id,
        'user_id' => $this->admin->id,
        'token' => null,
        'firebase_installation_id' => 'test-pwa-dashboard-fid',
        'client_type' => UserPushToken::CLIENT_PWA,
    ]);

    (new FirebaseMessagingService(
        app(NotificationDestinationResolver::class),
        new Client(['handler' => $handler]),
        $credentials,
    ))->send($notification, $registration);

    $data = json_decode((string) $history[0]['request']->getBody(), true, flags: JSON_THROW_ON_ERROR)['message']['data'];

    expect($data)->not->toHaveKey('destination')
        ->and($data)->not->toHaveKey('open_url');
});

test('opening a withdrawal or import notification from the bell goes to its page and marks it read', function (): void {
    $withdrawal = dashboardNotification($this->admin, 'ssb_withdrawal_rejected', ['subject_name' => null]);
    $import = dashboardNotification($this->admin, 'import_failed', ['subject_name' => null, 'kind' => ImportKind::Employee->value]);

    $this->actingAs($this->admin)
        ->get(route('notifications.open', ['notification' => $withdrawal]))
        ->assertRedirect(route('filament.ssb.resources.ssb-wallet-entries.index'));
    $this->actingAs($this->admin)
        ->get(route('notifications.open', ['notification' => $import]))
        ->assertRedirect(route('filament.ssb.resources.employees.index'));

    expect($withdrawal->refresh()->read_at)->not->toBeNull()
        ->and($import->refresh()->read_at)->not->toBeNull();
});

test('opening a notification that belongs to another user is not found', function (): void {
    $otherAdmin = User::factory()->create(['tenant_id' => $this->tenant->id]);
    $otherAdmin->roles()->attach(Role::query()->where('tenant_id', $this->tenant->id)->where('code', 'admin')->value('id'));
    $notification = dashboardNotification($otherAdmin, 'ssb_withdrawal_paid');

    $this->actingAs($this->admin)
        ->get(route('notifications.open', ['notification' => $notification]))
        ->assertNotFound();

    expect($notification->refresh()->read_at)->toBeNull();
});

test('the link a dashboard push carries marks the notification read and lands on its page', function (): void {
    $notification = dashboardNotification($this->admin, 'ssb_withdrawal_paid', ['subject_name' => null]);
    $openUrl = route('notifications.open', ['notification' => $notification->getKey()], absolute: false);

    expect($notification->read_at)->toBeNull();

    $this->actingAs($this->admin)
        ->get($openUrl)
        ->assertRedirect(route('filament.ssb.resources.ssb-wallet-entries.index'));

    expect($notification->refresh()->read_at)->not->toBeNull();
});

test('the service worker and the toast open the read-marking link and the toolbar explains a blocked browser', function (): void {
    $worker = view('firebase-messaging-sw', ['firebase' => ['enabled' => true, 'project_id' => 'test-project']])->render();
    $client = file_get_contents(resource_path('js/filament-firebase-messaging.js'));

    expect($worker)->toContain('event.notification.data?.open_url ?? event.notification.data?.destination')
        ->and($client)->toContain('data.open_url ?? data.destination')
        ->and($client)->toContain('setEnableButtonState({ visible: true, blocked: true })')
        ->and($client)->toContain("Notification.permission === 'denied'")
        ->and($client)->toContain('explainBlockedNotifications()')
        ->and($client)->not->toContain("if (Notification.permission === 'denied') {\n        setEnableButtonState({ visible: false })");
});

test('registering a dashboard browser remembers it in the session', function (): void {
    $this->actingAs($this->admin)
        ->postJson(route('filament.push-tokens.store'), ['fid' => 'fid-laptop', 'platform' => 'web'])
        ->assertOk();

    expect(session('filament_push_fid'))->toBe('fid-laptop')
        ->and(UserPushToken::query()->where('firebase_installation_id', 'fid-laptop')->value('is_active'))->toBeTrue();
});

test('signing out through any route releases only the browser of that session', function (): void {
    $laptop = UserPushToken::factory()->create([
        'tenant_id' => $this->tenant->id,
        'user_id' => $this->admin->id,
        'token' => null,
        'firebase_installation_id' => 'fid-laptop',
        'client_type' => UserPushToken::CLIENT_FILAMENT,
        'is_active' => true,
    ]);
    $phone = UserPushToken::factory()->create([
        'tenant_id' => $this->tenant->id,
        'user_id' => $this->admin->id,
        'token' => null,
        'firebase_installation_id' => 'fid-phone',
        'client_type' => UserPushToken::CLIENT_FILAMENT,
        'is_active' => true,
    ]);

    $this->actingAs($this->admin)
        ->withSession(['filament_push_fid' => 'fid-laptop'])
        ->post(route('filament.ssb.auth.logout'));

    expect($laptop->refresh()->is_active)->toBeFalse()
        ->and($phone->refresh()->is_active)->toBeTrue();
});

test('signing out without a remembered browser changes no registration', function (): void {
    $registration = UserPushToken::factory()->create([
        'tenant_id' => $this->tenant->id,
        'user_id' => $this->admin->id,
        'token' => null,
        'firebase_installation_id' => 'fid-other',
        'client_type' => UserPushToken::CLIENT_FILAMENT,
        'is_active' => true,
    ]);

    $this->actingAs($this->admin)->post(route('filament.ssb.auth.logout'));

    expect($registration->refresh()->is_active)->toBeTrue();
});
