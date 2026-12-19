<?php

use App\Filament\Platform\Pages\ApplicationLogs;
use App\Models\PlatformUser;
use App\Services\ApplicationLogReader;
use Filament\Facades\Filament;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Livewire\Livewire;

beforeEach(function (): void {
    $this->applicationLogsPath = storage_path('framework/testing/application-logs-' . Str::uuid());

    File::ensureDirectoryExists($this->applicationLogsPath);
    config(['application_logs.path' => $this->applicationLogsPath]);
});

afterEach(function (): void {
    File::deleteDirectory($this->applicationLogsPath);
});

test('every active platform user can open the application logs page', function (): void {
    $platformUser = PlatformUser::factory()->create();

    $this->actingAs($platformUser, 'platform')
        ->get('/platform/application-logs')
        ->assertOk()
        ->assertSee('Log Aplikasi');
});

test('active platform users can search and filter sanitized log entries', function (): void {
    $platformUser = PlatformUser::factory()->create();
    $timestamp = now()->format('Y-m-d H:i:s');
    $logPath = $this->applicationLogsPath . '/laravel-' . now()->toDateString() . '.log';

    file_put_contents($logPath, implode("\n", [
        "[{$timestamp}] production.ERROR: Payment callback failed Authorization: Bearer super-secret-token",
        'authorization: Bearer super-secret-token',
        'password: do-not-store-this',
        'Stack trace: fixture.php:10',
        "[{$timestamp}] production.INFO: User signed in",
        '',
    ]));

    $this->actingAs($platformUser, 'platform');
    Filament::setCurrentPanel(Filament::getPanel('platform'));

    Livewire::test(ApplicationLogs::class)
        ->assertSee('Payment callback failed')
        ->assertSee('User signed in')
        ->set('activeTab', 'error')
        ->searchTable('payment')
        ->assertSee('Payment callback failed')
        ->assertSee('ERROR')
        ->assertSee('Payment / BTN')
        ->assertDontSee('User signed in')
        ->assertDontSee('super-secret-token')
        ->assertDontSee('do-not-store-this');
});

test('active platform users can open sanitized log details and copy them', function (): void {
    $platformUser = PlatformUser::factory()->create();
    $timestamp = now()->format('Y-m-d H:i:s');
    $filename = 'laravel-' . now()->toDateString() . '.log';
    $logPath = $this->applicationLogsPath . '/' . $filename;

    file_put_contents($logPath, "[{$timestamp}] production.ERROR: Request failed\npassword: secret-value\n#0 fixture.php:25\n");

    $this->actingAs($platformUser, 'platform');
    Filament::setCurrentPanel(Filament::getPanel('platform'));

    Livewire::test(ApplicationLogs::class)
        ->mountTableAction('view', 0)
        ->assertMountedActionModalSee(['Salin log asli', 'Request failed', '[REDACTED]', 'fixture.php:25'])
        ->assertMountedActionModalDontSee('secret-value');
});

test('log search is line-streamed, latest-first, paginated, and refuses paths outside retention', function (): void {
    $reader = app(ApplicationLogReader::class);
    $timestamp = now()->format('Y-m-d H:i:s');
    $filename = 'laravel-' . now()->toDateString() . '.log';
    $records = [];

    for ($number = 1; $number <= 30; $number++) {
        $records[] = "[{$timestamp}] production.INFO: event-{$number}";
    }

    file_put_contents($this->applicationLogsPath . '/' . $filename, implode("\n", $records) . "\n");

    $firstPage = $reader->paginate(perPage: 25);
    $secondPage = $reader->paginate(page: 2, perPage: 25);

    expect($firstPage->total())->toBe(30)
        ->and($firstPage->items()[0]['summary'])->toBe('event-30')
        ->and($secondPage->count())->toBe(5)
        ->and($secondPage->items()[0]['summary'])->toBe('event-5')
        ->and($reader->find('../.env', 0))->toBeNull()
        ->and($reader->find('laravel-' . now()->subDays(31)->toDateString() . '.log', 0))->toBeNull();
});

test('inactive platform users cannot view logs', function (): void {
    $platformUser = PlatformUser::factory()->create(['is_active' => false]);

    $this->actingAs($platformUser, 'platform')
        ->get('/platform/application-logs')
        ->assertForbidden();
});

test('date range filters exclude records outside the selected dates', function (): void {
    $platformUser = PlatformUser::factory()->create();
    $today = now()->format('Y-m-d H:i:s');
    $yesterday = now()->subDay()->format('Y-m-d H:i:s');

    file_put_contents($this->applicationLogsPath . '/laravel-' . now()->subDay()->toDateString() . '.log', "[{$yesterday}] production.ERROR: yesterday-only\n");
    file_put_contents($this->applicationLogsPath . '/laravel-' . now()->toDateString() . '.log', "[{$today}] production.ERROR: today-only\n");

    $this->actingAs($platformUser, 'platform');
    Filament::setCurrentPanel(Filament::getPanel('platform'));

    Livewire::test(ApplicationLogs::class)
        ->assertSee('today-only')
        ->assertSee('yesterday-only')
        ->filterTable('date', ['from' => now()->toDateString(), 'until' => now()->toDateString()])
        ->assertSee('today-only')
        ->assertDontSee('yesterday-only');
});

test('severity tabs show cached counts for available log entries', function (): void {
    $timestamp = now()->format('Y-m-d H:i:s');
    $logFile = $this->applicationLogsPath . '/laravel-' . now()->toDateString() . '.log';

    file_put_contents($logFile, implode("\n", [
        "[{$timestamp}] production.ERROR: first error",
        "[{$timestamp}] production.ERROR: second error",
        "[{$timestamp}] production.INFO: informational event",
        '',
    ]));

    $tabs = (new ApplicationLogs)->getTabs();

    expect($tabs['all-logs']->getBadge())->toBe('3')
        ->and($tabs['error']->getBadge())->toBe('2')
        ->and($tabs['info']->getBadge())->toBe('1')
        ->and($tabs['debug']->getBadge())->toBe('0');
});

test('default log pages reuse a short-lived level snapshot until refreshed', function (): void {
    $timestamp = now()->format('Y-m-d H:i:s');
    $filename = 'laravel-' . now()->toDateString() . '.log';
    $logPath = $this->applicationLogsPath . '/' . $filename;
    $records = [];

    for ($number = 1; $number <= 12; $number++) {
        $records[] = "[{$timestamp}] production.ERROR: error-{$number}";
    }

    file_put_contents($logPath, implode("\n", $records) . "\n");

    $reader = app(ApplicationLogReader::class);
    $initialPage = $reader->paginate(level: 'ERROR', perPage: 10);
    file_put_contents($logPath, "[{$timestamp}] production.ERROR: error-13\n", FILE_APPEND);
    $cachedPage = $reader->paginate(level: 'ERROR', perPage: 10);

    $reader->clearLevelSnapshotCache();
    $refreshedPage = $reader->paginate(level: 'ERROR', perPage: 10);

    expect($initialPage->total())->toBe(12)
        ->and($initialPage->count())->toBe(10)
        ->and($initialPage->items()[0]['summary'])->toBe('error-12')
        ->and($cachedPage->total())->toBe(12)
        ->and($refreshedPage->total())->toBe(13)
        ->and($refreshedPage->items()[0]['summary'])->toBe('error-13');
});

test('log details pretty print JSON context and redact sensitive values', function (): void {
    $timestamp = now()->format('Y-m-d H:i:s');
    $filename = 'laravel-' . now()->toDateString() . '.log';
    $logPath = $this->applicationLogsPath . '/' . $filename;
    $json = json_encode([
        'request_id' => 'request-123',
        'password' => 'secret-value',
        'metadata' => ['token' => 'private-token'],
    ], JSON_THROW_ON_ERROR);

    file_put_contents($logPath, "[{$timestamp}] production.ERROR: Request failed {$json}\n");

    $reader = app(ApplicationLogReader::class);
    $detail = $reader->find($filename, 0);
    $row = $reader->paginate(perPage: 10)->items()[0];

    expect($detail)->not->toBeNull()
        ->and($detail['summary'])->toBe('Request failed')
        ->and($row['summary'])->toBe('Request failed')
        ->and($detail['json_context'])->toContain("\n")
        ->and($detail['json_context'])->toContain('"request_id": "request-123"')
        ->and($detail['json_context'])->toContain('"password": "[REDACTED]"')
        ->and($detail['json_context'])->toContain('"token": "[REDACTED]"')
        ->and($detail['detail'])->toContain('"request_id":"request-123"')
        ->and($detail['json_context'])->not->toContain('secret-value', 'private-token')
        ->and($detail['detail'])->not->toContain('secret-value', 'private-token');
});

test('daily Laravel logs redact credentials before writing and retain thirty days by default', function (): void {
    config([
        'logging.channels.daily.path' => $this->applicationLogsPath . '/laravel.log',
        'logging.channels.daily.days' => 30,
    ]);

    Log::forgetChannel('daily');

    Log::channel('daily')->error('Authorization: Bearer raw-token', [
        'password' => 'raw-password',
        'api_key' => 'raw-api-key',
    ]);

    $logFiles = File::glob($this->applicationLogsPath . '/laravel-*.log');
    $contents = file_get_contents($logFiles[0]);

    expect(config('logging.channels.daily.days'))->toBe(30)
        ->and(config('logging.channels.stack.ignore_exceptions'))->toBeTrue()
        ->and($contents)->toContain('[REDACTED]')
        ->and($contents)->not->toContain('raw-token', 'raw-password', 'raw-api-key');
});

test('the log cleanup command removes files outside retention and keeps recent files', function (): void {
    $oldFile = $this->applicationLogsPath . '/laravel-' . now()->subDays(31)->toDateString() . '.log';
    $recentFile = $this->applicationLogsPath . '/laravel-' . now()->toDateString() . '.log';

    file_put_contents($oldFile, 'old');
    file_put_contents($recentFile, 'recent');

    $this->artisan('application-logs:prune')->assertSuccessful();

    expect(File::exists($oldFile))->toBeFalse()
        ->and(File::exists($recentFile))->toBeTrue();
});

test('application log permission column is no longer needed', function (): void {
    expect(Schema::hasColumn('platform_users', 'can_view_application_logs'))->toBeFalse();
});
