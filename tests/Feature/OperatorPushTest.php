<?php

use App\Jobs\SendOperatorPush;
use App\Models\LtsRole;
use App\Models\LtsUser;
use App\Models\OperatorPushToken;
use App\Models\PlatformUser;
use App\Models\Tenant;
use App\Services\FirebaseMessagingService;
use App\Services\LtsAuthorizationSynchronizer;
use App\Services\LtsTenantImpersonationService;
use App\Services\PlatformWorkflowNotificationService;
use Filament\Actions\Action;
use Filament\Facades\Filament;
use Filament\Notifications\Notification;
use Illuminate\Support\Facades\Bus;
use Kreait\Firebase\Exception\Messaging\NotFound;

function enableFirebaseWeb(): void
{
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
}

function platformApplicationNotification(PlatformUser $operator): string
{
    app(PlatformWorkflowNotificationService::class)->tenantApplicationSubmitted((string) makeTenantApplication(['academy_name' => 'SSB Rahasia'])->getKey());

    return (string) $operator->notifications()->sole()->getKey();
}

test('each operator registers a browser only under their own guard', function (string $guard, string $model): void {
    $operator = $model::factory()->create(['is_active' => true]);

    $this->postJson('/' . $guard . '/push-tokens', ['fid' => 'browser-fid-1'])->assertUnauthorized();

    $this->actingAs($operator, $guard)
        ->postJson('/' . $guard . '/push-tokens', ['fid' => 'browser-fid-1'])
        ->assertOk()
        ->assertJson(['success' => true, 'requires_firebase_refresh' => false]);
    $this->postJson('/' . $guard . '/push-tokens', ['fid' => 'browser-fid-1'])->assertOk();

    expect($operator->pushTokens()->where('is_active', true)->pluck('firebase_installation_id')->all())->toBe(['browser-fid-1']);

    $this->deleteJson('/' . $guard . '/push-tokens/browser-fid-1')->assertOk();

    expect($operator->pushTokens()->sole()->is_active)->toBeFalse();
})->with([
    'platform' => ['platform', PlatformUser::class],
    'lts' => ['lts', LtsUser::class],
]);

test('registration rejects malformed identifiers and inactive operators', function (): void {
    $this->actingAs(PlatformUser::factory()->create(), 'platform')
        ->postJson('/platform/push-tokens', ['fid' => '<script>'])
        ->assertUnprocessable();

    $this->actingAs(PlatformUser::factory()->create(['is_active' => false]), 'platform')
        ->postJson('/platform/push-tokens', ['fid' => 'browser-fid-1'])
        ->assertForbidden();

    expect(OperatorPushToken::query()->count())->toBe(0);
});

test('a browser handed to another operator stops receiving the previous pushes', function (): void {
    $previous = OperatorPushToken::factory()->create(['firebase_installation_id' => 'shared-browser']);
    $next = PlatformUser::factory()->create();

    $this->actingAs($next, 'platform')->postJson('/platform/push-tokens', ['fid' => 'shared-browser'])->assertOk();

    expect(OperatorPushToken::query()->whereKey($previous->getKey())->exists())->toBeFalse()
        ->and($next->pushTokens()->count())->toBe(1);
});

test('a new notification is pushed to every active browser of its recipient', function (): void {
    config()->set('services.firebase.enabled', true);
    Bus::fake([SendOperatorPush::class]);
    $operator = PlatformUser::factory()->create();
    $active = $operator->pushTokens()->create(['firebase_installation_id' => 'active-browser']);
    $operator->pushTokens()->create(['firebase_installation_id' => 'old-browser', 'is_active' => false]);

    platformApplicationNotification($operator);

    Bus::assertDispatchedTimes(SendOperatorPush::class, 1);
    Bus::assertDispatched(SendOperatorPush::class, fn (SendOperatorPush $job): bool => $job->tokenId === $active->getKey());
});

test('the push names nobody and points at the panel page', function (): void {
    $operator = PlatformUser::factory()->create();
    $token = $operator->pushTokens()->create(['firebase_installation_id' => 'browser-fid-1']);
    $notificationId = platformApplicationNotification($operator);
    config()->set('services.firebase.enabled', true);
    $sent = [];
    $messaging = mock(FirebaseMessagingService::class);
    $messaging->shouldReceive('sendData')->once()->andReturnUsing(function (string $fid, array $data) use (&$sent): void {
        $sent = ['fid' => $fid, ...$data];
    });

    (new SendOperatorPush($notificationId, $token->getKey()))->handle($messaging);

    expect($sent['fid'])->toBe('browser-fid-1')
        ->and($sent['panel'])->toBe('platform')
        ->and($sent['destination'])->toBe('/platform/tenant-applications')
        ->and($sent['open_url'])->toBe(route('platform.notifications.open', ['notification' => $notificationId], absolute: false))
        ->and(json_encode($sent))->not->toContain('SSB Rahasia')
        ->and($token->fresh()->last_sent_at)->not->toBeNull();
});

test('old, read, foreign or disabled-account notifications are not pushed', function (string $case): void {
    $operator = PlatformUser::factory()->create();
    $token = $operator->pushTokens()->create(['firebase_installation_id' => 'browser-fid-1']);
    $notificationId = platformApplicationNotification($operator);

    match ($case) {
        'old' => $this->travel(2)->hours(),
        'read' => $operator->notifications()->sole()->markAsRead(),
        'foreign' => $token->forceFill(['owner_id' => PlatformUser::factory()->create()->getKey()])->save(),
        'disabled' => $operator->update(['is_active' => false]),
    };

    config()->set('services.firebase.enabled', true);
    $messaging = mock(FirebaseMessagingService::class);
    $messaging->shouldNotReceive('sendData');

    (new SendOperatorPush($notificationId, $token->getKey()))->handle($messaging);
})->with(['old', 'read', 'foreign', 'disabled']);

test('a browser Firebase no longer knows is deactivated and asked to refresh', function (): void {
    $operator = PlatformUser::factory()->create();
    $token = $operator->pushTokens()->create(['firebase_installation_id' => 'gone-browser']);
    $notificationId = platformApplicationNotification($operator);
    config()->set('services.firebase.enabled', true);
    $messaging = mock(FirebaseMessagingService::class);
    $messaging->shouldReceive('sendData')->once()->andThrow(new NotFound('gone'));

    (new SendOperatorPush($notificationId, $token->getKey()))->handle($messaging);

    expect($token->fresh()->is_active)->toBeFalse();

    $this->actingAs($operator, 'platform')
        ->postJson('/platform/push-tokens', ['fid' => 'gone-browser'])
        ->assertJson(['requires_firebase_refresh' => true]);
});

test('the Platform and LTS toolbars offer push with their own endpoint', function (): void {
    enableFirebaseWeb();

    $this->actingAs(PlatformUser::factory()->create(), 'platform')
        ->get('/platform')
        ->assertOk()
        ->assertSee('data-ssb-push-enable', false)
        ->assertSee('platform\/push-tokens', false)
        ->assertDontSee('private_key', false);

    app(LtsAuthorizationSynchronizer::class)->sync();

    $ltsUser = LtsUser::factory()->create(['is_active' => true]);
    $ltsUser->roles()->attach(LtsRole::query()->where('key', 'superadmin')->value('id'));

    $this->actingAs($ltsUser, 'lts')
        ->followingRedirects()
        ->get('/lts')
        ->assertOk()
        ->assertSee('data-ssb-push-enable', false)
        ->assertSee('lts\/push-tokens', false);
});

test('an operator viewing an SSB is not offered that SSB push', function (): void {
    $this->actingAs(subscriptionAdmin((string) Tenant::factory()->create()->getKey()));
    Filament::setCurrentPanel(Filament::getPanel('ssb'));
    session([LtsTenantImpersonationService::SESSION_KEY => ['operator_id' => 'x']]);

    expect(view('filament.ssb.page-toolbar')->render())->not->toContain('ssb-firebase-web-config');
});

test('the link an operator push carries marks the notification read and lands on its page', function (string $guard, string $model): void {
    $operator = $model::factory()->create(['is_active' => true]);
    app(LtsAuthorizationSynchronizer::class)->sync();
    Notification::make()
        ->title('Perlu ditinjau')
        ->actions([Action::make('open')->url('/' . $guard . '/somewhere')])
        ->sendToDatabase($operator);
    $notification = $operator->notifications()->sole();

    expect($notification->unread())->toBeTrue();

    $this->actingAs($operator, $guard)
        ->get(route($guard . '.notifications.open', ['notification' => $notification->getKey()], absolute: false))
        ->assertRedirect('/' . $guard . '/somewhere');

    expect($notification->refresh()->unread())->toBeFalse();
})->with([
    'platform' => ['platform', PlatformUser::class],
    'lts' => ['lts', LtsUser::class],
]);

test('an operator cannot open another operator notification and a stored external link is never followed', function (): void {
    $owner = PlatformUser::factory()->create();
    $other = PlatformUser::factory()->create();
    Notification::make()
        ->title('Rahasia')
        ->actions([Action::make('open')->url('https://evil.example/phish')])
        ->sendToDatabase($owner);
    $notification = $owner->notifications()->sole();
    $url = route('platform.notifications.open', ['notification' => $notification->getKey()], absolute: false);

    $this->actingAs($other, 'platform')->get($url)->assertNotFound();
    expect($notification->refresh()->unread())->toBeTrue();

    $this->actingAs($owner, 'platform')->get($url)->assertRedirect('/platform');
    expect($notification->refresh()->unread())->toBeFalse();
});

test('registering an operator browser remembers it and any sign out releases only that browser', function (string $guard, string $model): void {
    $operator = $model::factory()->create(['is_active' => true]);
    $phone = $operator->pushTokens()->create(['firebase_installation_id' => 'fid-phone']);

    $this->actingAs($operator, $guard)->postJson('/' . $guard . '/push-tokens', ['fid' => 'fid-laptop'])->assertOk();

    expect(session('operator_push_fid'))->toBe('fid-laptop');

    $laptop = $operator->pushTokens()->where('firebase_installation_id', 'fid-laptop')->sole();

    $this->post(route('filament.' . $guard . '.auth.logout'));

    expect($laptop->refresh()->is_active)->toBeFalse()
        ->and($phone->refresh()->is_active)->toBeTrue();
})->with([
    'platform' => ['platform', PlatformUser::class],
    'lts' => ['lts', LtsUser::class],
]);

test('signing out an operator without a remembered browser changes no registration', function (): void {
    $operator = PlatformUser::factory()->create();
    $token = $operator->pushTokens()->create(['firebase_installation_id' => 'fid-other']);

    $this->actingAs($operator, 'platform')->post(route('filament.platform.auth.logout'));

    expect($token->refresh()->is_active)->toBeTrue();
});
