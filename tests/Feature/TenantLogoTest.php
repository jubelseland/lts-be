<?php

use App\Jobs\DeleteTenantLogo;
use App\Models\Tenant;
use App\Models\User;
use App\Support\TenantLogoStorage;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;

beforeEach(function (): void {
    $this->seed();
    $this->tenant = Tenant::query()->where('slug', 'development')->firstOrFail();
    $this->student = User::factory()->asStudent()->create(['tenant_id' => $this->tenant->id]);
    $this->token = $this->student->createToken('tenant-logo')->plainTextToken;
});

test('shared SSB profile returns the tenant name and public logo URL', function (): void {
    Storage::fake('s3');
    $path = TenantLogoStorage::store(UploadedFile::fake()->image('logo.png'));
    $this->tenant->update(['name' => 'SSB Bina Banua', 'logo_path' => $path]);

    $this->withToken($this->token)
        ->getJson('/api/v1/pwa/ssb-profile')
        ->assertOk()
        ->assertJsonPath('data.name', 'SSB Bina Banua')
        ->assertJsonPath('data.image', url(Storage::disk('s3')->url($path)));

    expect($path)->toStartWith('tenants/logos/')->toEndWith('.webp');
    Storage::disk('s3')->assertExists($path);
    expect(Storage::disk('s3')->mimeType($path))->toBe('image/webp');
});

test('replacing an SSB logo deletes the previous S3 object', function (): void {
    Storage::fake('s3');
    Queue::fake();
    $oldPath = TenantLogoStorage::store(UploadedFile::fake()->image('old-logo.png'));
    $newPath = TenantLogoStorage::store(UploadedFile::fake()->image('new-logo.png'));
    $this->tenant->update(['logo_path' => $oldPath]);
    $this->tenant->update(['logo_path' => $newPath]);

    Queue::assertPushed(DeleteTenantLogo::class, fn (DeleteTenantLogo $job): bool => $job->path === $oldPath);
    Storage::disk('s3')->assertExists($oldPath);
    Storage::disk('s3')->assertExists($newPath);

    (new DeleteTenantLogo((string) $this->tenant->getKey(), $oldPath))->handle();

    Storage::disk('s3')->assertMissing($oldPath);
    Storage::disk('s3')->assertExists($newPath);
});
