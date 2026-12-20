<?php

use App\Jobs\DispatchNotificationPushes;
use App\Jobs\SendNotificationPush;
use App\Models\Notification;
use App\Models\Permission;
use App\Models\Role;
use App\Models\Tenant;
use App\Models\User;
use App\Models\UserPushToken;
use App\Services\FirebaseMessagingService;
use App\Services\NotificationDestinationResolver;
use App\Services\NotificationService;
use App\Services\PushRegistrationService;
use Google\Auth\FetchAuthTokenInterface;
use GuzzleHttp\Client;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Middleware;
use GuzzleHttp\Psr7\Response;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Kreait\Firebase\Exception\Messaging\NotFound;

beforeEach(function (): void {
    $this->seed();
    $this->tenant = Tenant::query()->where('slug', 'development')->firstOrFail();
});

test('pwa push registration is owned by the authenticated user and supports ownership changes', function (): void {
    $firstUser = User::factory()->asStudent()->create(['tenant_id' => $this->tenant->id]);
    $secondUser = User::factory()->asStudent()->create(['tenant_id' => $this->tenant->id]);
    $firstToken = $firstUser->createToken('push-registration')->plainTextToken;

    $this->withToken($firstToken)
        ->postJson('/api/v1/pwa/push-tokens', [
            'token' => 'shared-fcm-token',
            'platform' => 'web',
        ])
        ->assertOk()
        ->assertJsonPath('data.client_type', UserPushToken::CLIENT_PWA);

    app(PushRegistrationService::class)->register(
        $secondUser,
        'shared-fcm-token',
        'web',
        UserPushToken::CLIENT_PWA,
    );

    $registration = UserPushToken::query()->where('token', 'shared-fcm-token')->firstOrFail();

    expect($registration->user_id)->toBe($secondUser->id)
        ->and(UserPushToken::query()->where('token', 'shared-fcm-token')->count())->toBe(1);
});

test('filament push registration uses the web session and client type', function (): void {
    $user = User::factory()->create(['tenant_id' => $this->tenant->id]);

    $this->withoutMiddleware(PreventRequestForgery::class)
        ->actingAs($user)
        ->postJson('/app/push-tokens', [
            'fid' => 'filament-fid',
            'platform' => 'web',
        ])
        ->assertOk()
        ->assertJsonPath('requires_firebase_refresh', false)
        ->assertJsonPath('data.client_type', UserPushToken::CLIENT_FILAMENT);

    expect(UserPushToken::query()->where('firebase_installation_id', 'filament-fid')->value('user_id'))
        ->toBe($user->id);
});

test('filament registration requests automatic Firebase recovery after a not found response', function (): void {
    $user = User::factory()->create(['tenant_id' => $this->tenant->id]);
    $registration = app(PushRegistrationService::class)->registerFirebaseInstallation(
        $user,
        'stale-filament-fid',
        'web',
        UserPushToken::CLIENT_FILAMENT,
    );
    $registration->update([
        'is_active' => false,
        'last_error_code' => 'NotFound',
    ]);

    $this->withoutMiddleware(PreventRequestForgery::class)
        ->actingAs($user)
        ->postJson('/app/push-tokens', [
            'fid' => 'stale-filament-fid',
            'platform' => 'web',
        ])
        ->assertOk()
        ->assertJsonPath('requires_firebase_refresh', true)
        ->assertJsonPath('data.is_active', true)
        ->assertJsonPath('data.last_error_code', null);
});

test('pwa registration accepts and removes a Firebase Installation ID', function (): void {
    $user = User::factory()->asStudent()->create(['tenant_id' => $this->tenant->id]);
    $token = $user->createToken('push-fid')->plainTextToken;

    $this->withToken($token)
        ->postJson('/api/v1/pwa/push-tokens', [
            'fid' => 'pwa-fid',
            'platform' => 'web',
        ])
        ->assertOk()
        ->assertJsonPath('data.firebase_installation_id', 'pwa-fid');

    $this->withToken($token)
        ->deleteJson('/api/v1/pwa/push-tokens/pwa-fid')
        ->assertOk();

    expect(UserPushToken::query()->where('firebase_installation_id', 'pwa-fid')->value('is_active'))
        ->toBeFalse();
});

test('pwa registration can be removed by its registration ID', function (): void {
    $owner = User::factory()->asStudent()->create(['tenant_id' => $this->tenant->id]);
    $ownerToken = $owner->createToken('push-owner')->plainTextToken;

    $registration = app(PushRegistrationService::class)->registerFirebaseInstallation(
        $owner,
        'owner-pwa-fid',
        'web',
        UserPushToken::CLIENT_PWA,
    );

    $this->withToken($ownerToken)
        ->deleteJson('/api/v1/pwa/push-tokens/' . $registration->id)
        ->assertOk()
        ->assertJsonPath('message', 'Push registration dinonaktifkan');

    expect($registration->refresh()->is_active)->toBeFalse();
});

test('pwa registration ID cannot be removed by another user', function (): void {
    $owner = User::factory()->asStudent()->create(['tenant_id' => $this->tenant->id]);
    $otherUser = User::factory()->asStudent()->create(['tenant_id' => $this->tenant->id]);
    $otherToken = $otherUser->createToken('push-other')->plainTextToken;

    $registration = app(PushRegistrationService::class)->registerFirebaseInstallation(
        $owner,
        'owner-pwa-fid',
        'web',
        UserPushToken::CLIENT_PWA,
    );

    $this->withToken($otherToken)
        ->deleteJson('/api/v1/pwa/push-tokens/' . $registration->id)
        ->assertNotFound();

    expect($registration->refresh()->is_active)->toBeTrue();
});

test('pwa registration requires exactly one Firebase identifier and a supported platform', function (): void {
    $user = User::factory()->asStudent()->create(['tenant_id' => $this->tenant->id]);
    $token = $user->createToken('push-validation')->plainTextToken;

    $this->withToken($token)
        ->postJson('/api/v1/pwa/push-tokens', [
            'token' => 'legacy-token',
            'fid' => 'firebase-installation-id',
            'platform' => 'web',
        ])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['token', 'fid']);

    $this->withToken($token)
        ->postJson('/api/v1/pwa/push-tokens', [
            'fid' => 'firebase-installation-id',
            'platform' => 'unsupported',
        ])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['platform']);

    expect(UserPushToken::query()->where('user_id', $user->id)->exists())->toBeFalse();
});

test('pwa push removal keeps the existing token route contract', function (): void {
    $user = User::factory()->asStudent()->create(['tenant_id' => $this->tenant->id]);
    $token = $user->createToken('push-removal')->plainTextToken;

    $this->withToken($token)
        ->postJson('/api/v1/pwa/push-tokens', [
            'token' => 'pwa-token-to-remove',
            'platform' => 'web',
        ])
        ->assertOk();

    $this->withToken($token)
        ->deleteJson('/api/v1/pwa/push-tokens/pwa-token-to-remove')
        ->assertOk();

    expect(UserPushToken::query()->where('token', 'pwa-token-to-remove')->value('is_active'))
        ->toBeFalse();
});

test('notification creation dispatches push after commit', function (): void {
    config()->set('services.firebase.enabled', true);
    Queue::fake();

    $user = User::factory()->create(['tenant_id' => $this->tenant->id]);
    $notification = Notification::factory()->create([
        'tenant_id' => $this->tenant->id,
        'user_id' => $user->id,
    ]);

    Queue::assertPushed(
        DispatchNotificationPushes::class,
        fn (DispatchNotificationPushes $job): bool => $job->notificationId === $notification->id,
    );
});

test('every dashboard notification type enters the Firebase push pipeline', function (): void {
    config()->set('services.firebase.enabled', true);
    Queue::fake();

    $user = User::factory()->create(['tenant_id' => $this->tenant->id]);
    $registration = UserPushToken::factory()->create([
        'tenant_id' => $this->tenant->id,
        'user_id' => $user->id,
        'is_active' => true,
    ]);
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

    $notifications = collect($types)->map(fn (string $type): Notification => Notification::factory()->create([
        'tenant_id' => $this->tenant->id,
        'user_id' => $user->id,
        'type' => $type,
    ]));

    foreach ($notifications as $notification) {
        Queue::assertPushed(
            DispatchNotificationPushes::class,
            fn (DispatchNotificationPushes $job): bool => $job->notificationId === $notification->id,
        );

        (new DispatchNotificationPushes($notification->id))->handle();
    }

    $sendJobs = Queue::pushed(SendNotificationPush::class);

    expect($sendJobs)->toHaveCount(count($types));

    foreach ($notifications as $notification) {
        expect($sendJobs->contains(
            fn (SendNotificationPush $job): bool => $job->notificationId === $notification->id
                && $job->registrationId === $registration->id,
        ))->toBeTrue();
    }
});

test('notification created in a rolled back transaction does not dispatch push', function (): void {
    config()->set('services.firebase.enabled', true);
    Queue::fake();

    $user = User::factory()->create(['tenant_id' => $this->tenant->id]);

    try {
        DB::transaction(function () use ($user): void {
            Notification::query()->create([
                'tenant_id' => $user->tenant_id,
                'user_id' => $user->id,
                'type' => 'test',
                'title' => ['id' => 'Tes'],
                'message' => ['id' => 'Pesan tes'],
                'created_at' => now(),
            ]);

            throw new RuntimeException('rollback');
        });
    } catch (RuntimeException) {
        // Expected rollback.
    }

    Queue::assertNothingPushed();
});

test('push dispatcher only targets active registrations for the notification user and tenant', function (): void {
    config()->set('services.firebase.enabled', true);
    Queue::fake();

    $user = User::factory()->create(['tenant_id' => $this->tenant->id]);
    $otherUser = User::factory()->create(['tenant_id' => $this->tenant->id]);
    $notification = Notification::factory()->create([
        'tenant_id' => $this->tenant->id,
        'user_id' => $user->id,
    ]);
    $active = UserPushToken::factory()->create([
        'tenant_id' => $this->tenant->id,
        'user_id' => $user->id,
        'is_active' => true,
    ]);
    UserPushToken::factory()->create([
        'tenant_id' => $this->tenant->id,
        'user_id' => $user->id,
        'is_active' => false,
    ]);
    UserPushToken::factory()->create([
        'tenant_id' => $this->tenant->id,
        'user_id' => $otherUser->id,
        'is_active' => true,
    ]);

    (new DispatchNotificationPushes($notification->id))->handle();

    Queue::assertPushed(
        SendNotificationPush::class,
        fn (SendNotificationPush $job): bool => $job->notificationId === $notification->id
            && $job->registrationId === $active->id,
    );
    expect(Queue::pushed(SendNotificationPush::class))->toHaveCount(1);
});

test('push dispatcher skips registrations owned by an inactive user', function (): void {
    config()->set('services.firebase.enabled', true);
    Queue::fake();

    $user = User::factory()->create([
        'tenant_id' => $this->tenant->id,
        'is_active' => false,
    ]);
    $notification = Notification::factory()->create([
        'tenant_id' => $this->tenant->id,
        'user_id' => $user->id,
    ]);
    UserPushToken::factory()->create([
        'tenant_id' => $this->tenant->id,
        'user_id' => $user->id,
        'is_active' => true,
    ]);

    (new DispatchNotificationPushes($notification->id))->handle();

    Queue::assertNotPushed(SendNotificationPush::class);
});

test('operational notification reviewers include active users with matching permissions', function (): void {
    $role = Role::factory()->create(['tenant_id' => $this->tenant->id]);
    $role->permissions()->attach(Permission::query()->whereIn('code', [
        'marketplace.order.view',
        'injury.update',
        'coach_attendance.view',
        'employee_attendance.override',
    ])->pluck('id'));

    $activeReviewer = User::factory()->create(['tenant_id' => $this->tenant->id]);
    $inactiveReviewer = User::factory()->create([
        'tenant_id' => $this->tenant->id,
        'is_active' => false,
    ]);
    $unprivilegedUser = User::factory()->create(['tenant_id' => $this->tenant->id]);
    $activeReviewer->roles()->attach($role->id);
    $inactiveReviewer->roles()->attach($role->id);

    $notifications = app(NotificationService::class);
    $reviewerCollections = [
        $notifications->marketplaceOrderReviewers((string) $this->tenant->id),
        $notifications->injuryReviewers((string) $this->tenant->id),
        $notifications->coachAttendanceReviewers((string) $this->tenant->id),
        $notifications->employeeAttendanceReviewers((string) $this->tenant->id),
    ];

    foreach ($reviewerCollections as $reviewers) {
        expect($reviewers->modelKeys())->toContain($activeReviewer->id)
            ->not->toContain($inactiveReviewer->id, $unprivilegedUser->id);
    }
});

test('permanently invalid firebase registration is deactivated', function (): void {
    config()->set('services.firebase.enabled', true);

    $user = User::factory()->create(['tenant_id' => $this->tenant->id]);
    $notification = Notification::factory()->create([
        'tenant_id' => $this->tenant->id,
        'user_id' => $user->id,
    ]);
    $registration = UserPushToken::factory()->create([
        'tenant_id' => $this->tenant->id,
        'user_id' => $user->id,
        'is_active' => true,
    ]);

    $this->mock(FirebaseMessagingService::class, function ($mock): void {
        $mock->shouldReceive('send')
            ->once()
            ->andThrow(NotFound::becauseTokenNotFound('invalid-token'));
    });

    (new SendNotificationPush($notification->id, $registration->id))
        ->handle(app(FirebaseMessagingService::class));

    expect($registration->refresh()->is_active)->toBeFalse()
        ->and($registration->last_error_code)->toBe('NotFound');
});

test('synchronous push credential failures do not break the notification flow', function (): void {
    config()->set('services.firebase.enabled', true);
    config()->set('queue.default', 'sync');

    $user = User::factory()->create(['tenant_id' => $this->tenant->id]);
    $notification = Notification::factory()->create([
        'tenant_id' => $this->tenant->id,
        'user_id' => $user->id,
    ]);
    $registration = UserPushToken::factory()->create([
        'tenant_id' => $this->tenant->id,
        'user_id' => $user->id,
        'is_active' => true,
    ]);

    $this->mock(FirebaseMessagingService::class, function ($mock): void {
        $mock->shouldReceive('send')
            ->once()
            ->andThrow(new RuntimeException('Firebase service-account credentials are not readable.'));
    });

    (new SendNotificationPush($notification->id, $registration->id))
        ->handle(app(FirebaseMessagingService::class));

    expect($registration->refresh()->is_active)->toBeTrue()
        ->and($registration->last_error_code)->toBe('RuntimeException');
});

test('firebase messaging sends new registrations using the FID target field', function (): void {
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
    $user = User::factory()->create(['tenant_id' => $this->tenant->id]);
    $notification = Notification::factory()->create([
        'tenant_id' => $this->tenant->id,
        'user_id' => $user->id,
        'type' => 'student_leave_submitted',
        'message' => ['id' => 'Siswa mengajukan izin dengan alasan yang bersifat pribadi.'],
        'data' => ['reason' => 'Izin keluarga'],
    ]);
    $registration = UserPushToken::factory()->create([
        'tenant_id' => $this->tenant->id,
        'user_id' => $user->id,
        'token' => null,
        'firebase_installation_id' => 'test-fid',
        'client_type' => UserPushToken::CLIENT_FILAMENT,
    ]);
    $pwaRegistration = UserPushToken::factory()->create([
        'tenant_id' => $this->tenant->id,
        'user_id' => $user->id,
        'token' => null,
        'firebase_installation_id' => 'test-pwa-fid',
        'client_type' => UserPushToken::CLIENT_PWA,
    ]);
    $messaging = new FirebaseMessagingService(
        app(NotificationDestinationResolver::class),
        new Client(['handler' => $handler]),
        $credentials,
    );

    $messaging->send($notification, $registration);
    $messaging->send($notification, $pwaRegistration);

    $payload = json_decode((string) $history[0]['request']->getBody(), true, flags: JSON_THROW_ON_ERROR);
    $pwaPayload = json_decode((string) $history[1]['request']->getBody(), true, flags: JSON_THROW_ON_ERROR);

    expect($payload['message']['fid'])->toBe('test-fid')
        ->and($payload['message']['token'] ?? null)->toBeNull()
        ->and($payload['message']['data']['body'])->toBe('Ada pembaruan terkait pengajuan izin. Catatan: Izin keluarga')
        ->and($payload['message']['data']['reason'])->toBe('Izin keluarga')
        ->and($pwaPayload['message']['fid'])->toBe('test-pwa-fid')
        ->and($pwaPayload['message']['token'] ?? null)->toBeNull()
        ->and($pwaPayload['message']['data']['client_type'])->toBe(UserPushToken::CLIENT_PWA);
});

test('announcement push body is plain text even though the announcement is rich text', function (string $html, string $expectedBody): void {
    config()->set('services.firebase.enabled', true);
    config()->set('services.firebase.project_id', 'test-project');

    $history = [];
    $handler = HandlerStack::create(new MockHandler([
        new Response(200, [], '{"name":"projects/test-project/messages/1"}'),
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
    $user = User::factory()->asStudent()->create(['tenant_id' => $this->tenant->id]);
    $notification = Notification::factory()->create([
        'tenant_id' => $this->tenant->id,
        'user_id' => $user->id,
        'type' => 'announcement',
        'title' => ['id' => 'Pengumuman'],
        'message' => ['id' => $html],
    ]);
    $registration = UserPushToken::factory()->create([
        'tenant_id' => $this->tenant->id,
        'user_id' => $user->id,
        'token' => null,
        'firebase_installation_id' => 'test-announcement-fid',
        'client_type' => UserPushToken::CLIENT_PWA,
    ]);

    (new FirebaseMessagingService(
        app(NotificationDestinationResolver::class),
        new Client(['handler' => $handler]),
        $credentials,
    ))->send($notification, $registration);

    $payload = json_decode((string) $history[0]['request']->getBody(), true, flags: JSON_THROW_ON_ERROR);

    expect($payload['message']['data']['body'])->toBe($expectedBody);
})->with([
    'paragraph' => ['<p>Latihan <strong>libur</strong> hari ini</p>', 'Latihan libur hari ini'],
    'separate blocks keep a space between them' => ['<p>Latihan libur.</p><p>Bawa jersey.</p>', 'Latihan libur. Bawa jersey.'],
    'line breaks and list items' => ['<p>Bawa:<br>sepatu</p><ul><li>botol</li><li>handuk</li></ul>', 'Bawa: sepatu botol handuk'],
    'html entities are decoded' => ['<p>Putra &amp; Putri&nbsp;U12</p>', 'Putra & Putri U12'],
    'only markup falls back to the default text' => ['<p><br></p>', 'Anda memiliki notifikasi baru.'],
]);

test('long announcement push body is trimmed after the markup is removed', function (): void {
    config()->set('services.firebase.enabled', true);

    $user = User::factory()->asStudent()->create(['tenant_id' => $this->tenant->id]);
    $notification = Notification::factory()->create([
        'tenant_id' => $this->tenant->id,
        'user_id' => $user->id,
        'type' => 'announcement',
        'message' => ['id' => '<p>' . str_repeat('a', 400) . '</p>'],
    ]);
    $body = (new ReflectionMethod(FirebaseMessagingService::class, 'safeBody'))
        ->invoke(app(FirebaseMessagingService::class), $notification);

    expect($body)->toBe(str_repeat('a', 160) . '...');
});

test('unregistered FID responses deactivate the registration', function (): void {
    config()->set('services.firebase.enabled', true);
    config()->set('services.firebase.project_id', 'test-project');

    $handler = HandlerStack::create(new MockHandler([
        new Response(404, [], json_encode([
            'error' => [
                'code' => 404,
                'message' => 'Requested entity was not found.',
                'details' => [
                    ['errorCode' => 'UNREGISTERED'],
                ],
            ],
        ], JSON_THROW_ON_ERROR)),
    ]));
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
    $user = User::factory()->create(['tenant_id' => $this->tenant->id]);
    $notification = Notification::factory()->create([
        'tenant_id' => $this->tenant->id,
        'user_id' => $user->id,
    ]);
    $registration = UserPushToken::factory()->create([
        'tenant_id' => $this->tenant->id,
        'user_id' => $user->id,
        'token' => null,
        'firebase_installation_id' => 'stale-fid',
        'client_type' => UserPushToken::CLIENT_FILAMENT,
        'is_active' => true,
    ]);
    $messaging = new FirebaseMessagingService(
        app(NotificationDestinationResolver::class),
        new Client(['handler' => $handler]),
        $credentials,
    );

    (new SendNotificationPush($notification->id, $registration->id))
        ->handle($messaging);

    expect($registration->refresh()->is_active)->toBeFalse()
        ->and($registration->last_error_code)->toBe('NotFound');
});

test('filament embeds firebase web configuration from runtime Laravel config', function (): void {
    config()->set('services.firebase.web', [
        'enabled' => true,
        'api_key' => 'runtime-api-key',
        'auth_domain' => 'runtime.firebaseapp.com',
        'project_id' => 'runtime-project',
        'storage_bucket' => 'runtime.firebasestorage.app',
        'messaging_sender_id' => '123456789',
        'app_id' => '1:123456789:web:runtime',
        'vapid_key' => 'runtime-vapid-key',
    ]);
    $role = Role::query()->firstOrCreate(
        ['tenant_id' => $this->tenant->id, 'code' => 'admin'],
        ['name' => 'Administrator', 'is_system' => true],
    );
    $user = User::factory()->create(['tenant_id' => $this->tenant->id]);
    $user->roles()->attach($role->id);

    $response = $this->actingAs($user)->get('/app/dashboard')->assertOk();

    $response->assertSee('ssb-firebase-web-config', false)
        ->assertSee('runtime-project', false)
        ->assertSee('runtime-vapid-key', false)
        ->assertSee('data-ssb-push-enable', false)
        ->assertSee('Aktifkan notifikasi browser', false)
        ->assertSee('rel="stylesheet"', false)
        ->assertDontSee('rel="preload"', false)
        ->assertDontSee('FIREBASE_CREDENTIALS', false)
        ->assertDontSee('private_key', false);
});

test('firebase messaging service worker uses the same public runtime config', function (): void {
    config()->set('services.firebase.web', [
        'enabled' => true,
        'api_key' => 'runtime-api-key',
        'auth_domain' => 'runtime.firebaseapp.com',
        'project_id' => 'runtime-project',
        'storage_bucket' => 'runtime.firebasestorage.app',
        'messaging_sender_id' => '123456789',
        'app_id' => '1:123456789:web:runtime',
        'vapid_key' => 'runtime-vapid-key',
    ]);

    $this->get('/firebase-messaging-sw.js')
        ->assertOk()
        ->assertHeader('Content-Type', 'application/javascript; charset=UTF-8')
        ->assertSee('runtime-project', false)
        ->assertSee('const soundClient = panelClients.find(isVisible) ?? dashboardClients.find(isVisible) ?? panelClients[0];', false)
        ->assertSee('playSound: client === soundClient', false)
        ->assertSee('silent: false', false)
        ->assertDontSee('renotify: true', false)
        ->assertDontSee('FIREBASE_CREDENTIALS', false)
        ->assertDontSee('private_key', false);
});

test('filament firebase client attempts mp3 playback without a memory flag hard stop', function (): void {
    $client = file_get_contents(resource_path('js/filament-firebase-messaging.js'));

    expect($client)
        ->toBeString()
        ->toContain('fetch(notificationAudioUrl')
        ->toContain('audioContext.decodeAudioData(audioData.slice(0))')
        ->toContain('audioContext.createBufferSource()')
        ->toContain('await notificationAudio.play()')
        ->toContain('await recoverFirebaseRegistration()')
        ->toContain('await waitForFirebaseUnregistration()')
        ->not->toContain('firebaseInstallationId: staleFid')
        ->not->toContain("'[SSB Push] Foreground notification received.'")
        ->not->toContain("'[SSB Push] Background notification received from service worker.'")
        ->not->toContain('if (!audioUnlocked) {');
});

test('firebase disabled keeps database notifications working without dispatching push', function (): void {
    config()->set('services.firebase.enabled', false);
    Queue::fake();

    $user = User::factory()->create(['tenant_id' => $this->tenant->id]);
    $notification = Notification::factory()->create([
        'tenant_id' => $this->tenant->id,
        'user_id' => $user->id,
    ]);

    expect(Notification::query()->whereKey($notification->id)->exists())->toBeTrue();
    Queue::assertNothingPushed();
});
