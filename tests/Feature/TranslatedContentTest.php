<?php

use App\Jobs\TranslateModelAttribute;
use App\Models\Announcement;
use App\Models\Notification;
use App\Models\Tenant;
use App\Models\User;
use App\Services\TranslationService;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;

test('indonesian form values are stored as id and en JSON', function (): void {
    config(['services.google_translate.key' => null]);
    $tenant = Tenant::factory()->create();
    $user = User::factory()->create(['tenant_id' => $tenant->id]);

    $announcement = Announcement::query()->create([
        'tenant_id' => $tenant->id,
        'created_by' => $user->id,
        'title_id' => 'Latihan sore',
        'content_id' => 'Latihan dimulai pukul empat.',
        'status' => 'draft',
    ]);

    expect($announcement->title)->toBe(['id' => 'Latihan sore', 'en' => 'Latihan sore'])
        ->and($announcement->content)->toBe(['id' => 'Latihan dimulai pukul empat.', 'en' => 'Latihan dimulai pukul empat.']);
});

test('configured translation provider is used for english values', function (): void {
    config(['services.google_translate.key' => 'test-key']);
    Http::fake([
        'https://translation.googleapis.com/*' => Http::response([
            'data' => ['translations' => [['translatedText' => 'Afternoon training']]],
        ]),
    ]);

    expect(app(TranslationService::class)->translateToEnglish('Latihan sore'))->toBe('Afternoon training');
    Http::assertSent(fn ($request): bool => $request->data()['source'] === 'id' && $request->data()['target'] === 'en');
});

test('successful translations are cached', function (): void {
    config(['services.google_translate.key' => 'test-key']);
    Http::fake([
        'https://translation.googleapis.com/*' => Http::response([
            'data' => ['translations' => [['translatedText' => 'Evening training']]],
        ]),
    ]);

    $service = app(TranslationService::class);

    expect($service->translateToEnglish('Latihan malam'))->toBe('Evening training')
        ->and($service->translateToEnglish('Latihan malam'))->toBe('Evening training');

    Http::assertSentCount(1);
});

test('rich content is sent to google translate as html', function (): void {
    config(['services.google_translate.key' => 'test-key']);
    Http::fake([
        'https://translation.googleapis.com/*' => Http::response([
            'data' => ['translations' => [['translatedText' => '<p>Afternoon training</p>']]],
        ]),
    ]);

    expect(app(TranslationService::class)->translateToEnglish('<p>Latihan sore</p>', 'html'))
        ->toBe('<p>Afternoon training</p>');
    Http::assertSent(fn ($request): bool => $request->data()['format'] === 'html');
});

test('model translation can be queued after saving', function (): void {
    config([
        'services.google_translate.key' => 'test-key',
        'services.google_translate.async' => true,
        'queue.default' => 'database',
    ]);
    Queue::fake();

    $tenant = Tenant::factory()->create();
    $user = User::factory()->create(['tenant_id' => $tenant->id]);
    $announcement = Announcement::query()->create([
        'tenant_id' => $tenant->id,
        'created_by' => $user->id,
        'title_id' => 'Pengumuman baru',
        'status' => 'draft',
    ]);

    expect($announcement->title)->toBe(['id' => 'Pengumuman baru', 'en' => 'Pengumuman baru']);
    Queue::assertPushed(TranslateModelAttribute::class, fn (TranslateModelAttribute $job): bool => $job->modelId === $announcement->id
        && $job->attribute === 'title'
        && $job->indonesian === 'Pengumuman baru');
});

test('translation job updates only the matching source value', function (): void {
    config(['services.google_translate.key' => 'test-key']);
    Http::fake([
        'https://translation.googleapis.com/*' => Http::response([
            'data' => ['translations' => [['translatedText' => 'New announcement']]],
        ]),
    ]);

    $announcement = Announcement::factory()->create([
        'title' => ['id' => 'Pengumuman baru', 'en' => 'Pengumuman baru'],
    ]);

    (new TranslateModelAttribute(Announcement::class, $announcement->id, 'title', 'Pengumuman baru'))
        ->handle(app(TranslationService::class));

    expect($announcement->fresh()->title)->toBe(['id' => 'Pengumuman baru', 'en' => 'New announcement']);
});

test('backfill command queues missing english values', function (): void {
    config([
        'services.google_translate.key' => 'test-key',
        'queue.default' => 'database',
    ]);
    Queue::fake();
    $notification = Notification::factory()->create([
        'title' => ['id' => 'Judul Indonesia', 'en' => 'Judul Indonesia'],
    ]);

    $this->artisan('translations:backfill', ['--model' => 'notification'])
        ->assertExitCode(0);

    Queue::assertPushed(TranslateModelAttribute::class, fn (TranslateModelAttribute $job): bool => $job->modelId === $notification->id
        && $job->attribute === 'title');
});

test('notification API data exposes the translated JSON object', function (): void {
    $notification = Notification::factory()->create();

    expect($notification->title)->toHaveKeys(['id', 'en'])
        ->and($notification->message)->toHaveKeys(['id', 'en']);
});
test('example', function () {
    $response = $this->get('/');

    $response->assertStatus(200);
});
