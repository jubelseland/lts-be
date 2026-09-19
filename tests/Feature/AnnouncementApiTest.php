<?php

use App\Models\Announcement;
use App\Models\Notification;
use App\Models\Role;
use App\Models\Tenant;
use App\Models\User;
use Illuminate\Support\Facades\Storage;

test('announcement API lists and shows only active announcements sent to the authenticated user', function (): void {
    Storage::fake('s3');
    $tenant = Tenant::factory()->create();
    $studentRole = Role::factory()->create(['tenant_id' => $tenant->id, 'code' => 'siswa']);
    $recipient = User::factory()->create(['tenant_id' => $tenant->id]);
    $otherUser = User::factory()->create(['tenant_id' => $tenant->id]);
    $studentRole->users()->attach([$recipient->id, $otherUser->id]);
    $attachmentPath = 'announcements/attachments/announcement.webp';
    Storage::disk('s3')->put($attachmentPath, 'attachment');
    $announcement = Announcement::factory()->create([
        'tenant_id' => $tenant->id,
        'attachment_path' => $attachmentPath,
        'status' => 'published',
        'published_at' => now()->subMinute(),
        'expires_at' => now()->addDay(),
    ]);
    $announcement->targets()->create([
        'tenant_id' => $tenant->id,
        'target_type' => 'role',
        'target_id' => $studentRole->id,
        'created_at' => now(),
    ]);
    $notForRecipient = Announcement::factory()->create([
        'tenant_id' => $tenant->id,
        'status' => 'published',
        'published_at' => now()->subMinute(),
    ]);
    $expired = Announcement::factory()->create([
        'tenant_id' => $tenant->id,
        'status' => 'published',
        'published_at' => now()->subDays(2),
        'expires_at' => now()->subMinute(),
    ]);

    Notification::factory()->create([
        'tenant_id' => $tenant->id,
        'user_id' => $recipient->id,
        'type' => 'announcement',
        'source_type' => Announcement::class,
        'source_id' => $announcement->id,
    ]);
    Notification::factory()->create([
        'tenant_id' => $tenant->id,
        'user_id' => $otherUser->id,
        'type' => 'announcement',
        'source_type' => Announcement::class,
        'source_id' => $notForRecipient->id,
    ]);
    Notification::factory()->create([
        'tenant_id' => $tenant->id,
        'user_id' => $recipient->id,
        'type' => 'announcement',
        'source_type' => Announcement::class,
        'source_id' => $expired->id,
    ]);

    $token = $recipient->createToken('announcement-api')->plainTextToken;

    $this->withToken($token)
        ->getJson('/api/v1/pwa/announcements')
        ->assertOk()
        ->assertJsonPath('data.0.id', $announcement->id)
        ->assertJsonPath('data.0.title.id', $announcement->title['id'])
        ->assertJsonPath('data.0.target', [[
            'target_type' => 'role',
            'target_id' => $studentRole->id,
        ]])
        ->assertJsonPath('data.0.attachment_path', fn (mixed $url): bool => is_string($url) && str_starts_with($url, 'http'))
        ->assertJsonCount(1, 'data');

    $this->withToken($token)
        ->getJson('/api/v1/pwa/announcements/' . $announcement->id)
        ->assertOk()
        ->assertJsonPath('data.id', $announcement->id)
        ->assertJsonPath('data.content.id', $announcement->content['id'])
        ->assertJsonPath('data.target', [[
            'target_type' => 'role',
            'target_id' => $studentRole->id,
        ]]);

    $this->withToken($token)
        ->getJson('/api/v1/pwa/announcements/' . $notForRecipient->id)
        ->assertNotFound();

    $this->withToken($token)
        ->getJson('/api/v1/pwa/announcements/' . $expired->id)
        ->assertNotFound();

    $expired->update(['expires_at' => now()->addDay()]);

    $this->withToken($token)
        ->getJson('/api/v1/pwa/announcements')
        ->assertOk()
        ->assertJsonCount(2, 'data')
        ->assertJsonPath('data.1.id', $expired->id);

    $this->withToken($token)
        ->getJson('/api/v1/pwa/announcements/' . $expired->id)
        ->assertOk()
        ->assertJsonPath('data.id', $expired->id);
});
