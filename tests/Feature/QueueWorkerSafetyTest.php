<?php

use App\Jobs\AutoCompleteOpenedTrainingSessions;
use App\Jobs\DispatchNotificationPushes;
use App\Jobs\SendNotificationPush;
use App\Models\Notification;
use App\Models\Tenant;
use App\Models\TenantSetting;
use App\Models\TrainingSession;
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
use Illuminate\Console\Scheduling\Event;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Schedule;

beforeEach(function (): void {
    $this->seed();
    $this->tenant = Tenant::query()->where('slug', 'development')->firstOrFail();
    $this->user = User::factory()->create(['tenant_id' => $this->tenant->id]);
    config()->set('services.firebase.project_id', 'test-project');
});

afterEach(function (): void {
    Carbon::setTestNow();
});

/**
 * @param  array<string, mixed>  $notificationAttributes
 * @return array{Notification, UserPushToken}
 */
function pushFixture(User $user, array $notificationAttributes = []): array
{
    config()->set('services.firebase.enabled', false);
    $notification = Notification::factory()->create([
        'tenant_id' => $user->tenant_id,
        'user_id' => $user->id,
        ...$notificationAttributes,
    ]);
    $registration = UserPushToken::factory()->create([
        'tenant_id' => $user->tenant_id,
        'user_id' => $user->id,
        'token' => null,
        'firebase_installation_id' => 'installation-' . $user->id,
        'is_active' => true,
    ]);
    config()->set('services.firebase.enabled', true);

    return [$notification, $registration];
}

/** @param array<int, array<string, mixed>> $history */
function fcmAnswering(Response $response, array &$history = []): FirebaseMessagingService
{
    $handler = HandlerStack::create(new MockHandler([$response]));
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
            return null;
        }
    };

    return new FirebaseMessagingService(
        app(NotificationDestinationResolver::class),
        new Client(['handler' => $handler]),
        $credentials,
    );
}

/** @param array<string, mixed> $error */
function fcmError(int $status, array $error = []): Response
{
    return new Response($status, [], json_encode(['error' => ['code' => $status, ...$error]], JSON_THROW_ON_ERROR));
}

test('a notification that is too old or already read is never pushed', function (array $attributes): void {
    [$notification, $registration] = pushFixture($this->user, $attributes);
    Queue::fake();
    $history = [];
    $messaging = fcmAnswering(new Response(200), $history);

    (new DispatchNotificationPushes($notification->id))->handle();
    (new SendNotificationPush($notification->id, $registration->id))->handle($messaging);

    Queue::assertNotPushed(SendNotificationPush::class);
    expect($history)->toBeEmpty()
        ->and($registration->refresh()->last_sent_at)->toBeNull();
})->with([
    'older than the default hour' => [fn (): array => ['created_at' => now()->subMinutes(61)]],
    'already read' => [fn (): array => ['read_at' => now()]],
]);

test('the maximum push age is configurable', function (): void {
    [$notification] = pushFixture($this->user, ['created_at' => now()->subMinutes(61)]);
    config()->set('services.firebase.push_max_age_minutes', 90);
    Queue::fake();

    (new DispatchNotificationPushes($notification->id))->handle();

    Queue::assertPushed(SendNotificationPush::class, 1);
});

test('transient FCM failures are reported as such and keep the registration', function (int $status): void {
    [$notification, $registration] = pushFixture($this->user);
    config()->set('queue.default', 'database');
    $messaging = fcmAnswering(fcmError($status, ['message' => 'Try again later.']));

    expect(fn () => (new SendNotificationPush($notification->id, $registration->id))->handle($messaging))
        ->toThrow(RuntimeException::class, 'Try again later.');

    expect($registration->refresh()->is_active)->toBeTrue()
        ->and($registration->last_error_code)->toBe('RuntimeException');
})->with([403, 429, 500]);

test('a missing Firebase project id does not deactivate registrations', function (): void {
    [$notification, $registration] = pushFixture($this->user);
    config()->set('services.firebase.project_id', null);
    config()->set('queue.default', 'database');
    $messaging = fcmAnswering(new Response(200));

    expect(fn () => (new SendNotificationPush($notification->id, $registration->id))->handle($messaging))
        ->toThrow(RuntimeException::class, 'FIREBASE_PROJECT_ID');

    expect($registration->refresh()->is_active)->toBeTrue();
});

test('a rejected payload fails the job without deactivating the registration', function (): void {
    [$notification, $registration] = pushFixture($this->user);
    $messaging = fcmAnswering(fcmError(400, [
        'message' => 'Android message is too big',
        'details' => [['errorCode' => 'INVALID_ARGUMENT']],
    ]));
    $job = (new SendNotificationPush($notification->id, $registration->id))->withFakeQueueInteractions();

    $job->handle($messaging);

    $job->assertFailed();
    expect($registration->refresh()->is_active)->toBeTrue()
        ->and($registration->last_error_code)->toBe('InvalidMessage');
});

test('a 400 that rejects the registration itself deactivates it', function (array $error): void {
    [$notification, $registration] = pushFixture($this->user);
    $messaging = fcmAnswering(fcmError(400, $error));

    (new SendNotificationPush($notification->id, $registration->id))->handle($messaging);

    expect($registration->refresh()->is_active)->toBeFalse()
        ->and($registration->last_error_code)->toBe('InvalidMessage');
})->with([
    'token field violation' => [['details' => [['fieldViolations' => [['field' => 'message.token']]]]]],
    'installation id field violation' => [['details' => [['fieldViolations' => [['field' => 'message.fid']]]]]],
    'invalid token message' => [['message' => 'The registration token is not a valid FCM registration token']],
]);

test('a long leave reason is shortened before it is sent', function (): void {
    [$notification, $registration] = pushFixture($this->user, [
        'type' => 'student_leave_submitted',
        'data' => ['reason' => str_repeat('a', 5000)],
    ]);
    $history = [];
    $messaging = fcmAnswering(new Response(200, [], '{"name":"m"}'), $history);

    (new SendNotificationPush($notification->id, $registration->id))->handle($messaging);

    $data = json_decode((string) $history[0]['request']->getBody(), true)['message']['data'];

    expect(strlen($data['reason']))->toBeLessThanOrEqual(503)
        ->and(strlen((string) $history[0]['request']->getBody()))->toBeLessThan(4096);
});

test('the database queue only releases a job after the longest job timeout', function (): void {
    $longestTimeout = collect(File::files(app_path('Jobs')))
        ->map(fn (SplFileInfo $file): string => 'App\\Jobs\\' . $file->getBasename('.php'))
        ->map(fn (string $job): int => (new ReflectionClass($job))->getDefaultProperties()['timeout'] ?? 60)
        ->max();

    expect(config('queue.connections.database.retry_after'))->toBeGreaterThan($longestTimeout);
});

test('the scheduler completes sessions itself instead of queueing a job every minute', function (): void {
    config()->set('queue.default', 'database');
    TenantSetting::query()->updateOrCreate(['tenant_id' => $this->tenant->id], ['timezone' => 'Asia/Jakarta']);
    $session = TrainingSession::factory()->create([
        'tenant_id' => $this->tenant->id,
        'attendance_opened_at' => Carbon::parse('2026-09-09 17:00:00', 'Asia/Jakarta')->utc(),
    ]);
    Carbon::setTestNow(Carbon::parse('2026-09-09 18:00:00', 'Asia/Jakarta'));
    $event = collect(Schedule::events())->firstOrFail(
        fn (Event $event): bool => str_contains((string) $event->description, class_basename(AutoCompleteOpenedTrainingSessions::class)),
    );
    $completionNotices = fn (): int => Notification::query()
        ->where('source_type', TrainingSession::class)
        ->where('source_id', $session->id)
        ->count();

    $event->run(app());
    $afterFirstRun = $completionNotices();
    $event->run(app());

    expect($session->refresh()->status)->toBe(TrainingSession::STATUS_COMPLETED)
        ->and($afterFirstRun)->toBeGreaterThan(0)
        ->and($completionNotices())->toBe($afterFirstRun)
        ->and(DB::table('jobs')->where('payload', 'like', '%AutoCompleteOpenedTrainingSessions%')->count())->toBe(0);
});
