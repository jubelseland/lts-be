<?php

use App\Models\MarketplaceQris;
use App\Models\Role;
use App\Models\Tenant;
use App\Models\User;
use Illuminate\Support\Facades\Storage;

beforeEach(function (): void {
    $this->seed();
    $this->tenant = Tenant::query()->where('slug', 'development')->firstOrFail();
    $this->admin = User::factory()->create(['tenant_id' => $this->tenant->id]);
    $this->admin->roles()->attach(
        Role::query()->where('tenant_id', $this->tenant->id)->where('code', 'admin')->value('id'),
    );
});

test('deleting marketplace qris also deletes its s3 photo', function (): void {
    Storage::fake('s3');
    $path = 'marketplace/qris/qris.webp';
    Storage::disk('s3')->put($path, 'image');
    $qris = MarketplaceQris::query()->create([
        'tenant_id' => $this->tenant->id,
        'photo_qris' => $path,
    ]);

    $qris->delete();

    Storage::disk('s3')->assertMissing($path);
});

test('replacing marketplace qris also deletes the old s3 photo', function (): void {
    Storage::fake('s3');
    $oldPath = 'marketplace/qris/old.webp';
    $newPath = 'marketplace/qris/new.webp';
    Storage::disk('s3')->put($oldPath, 'old image');
    Storage::disk('s3')->put($newPath, 'new image');
    $qris = MarketplaceQris::query()->create([
        'tenant_id' => $this->tenant->id,
        'photo_qris' => $oldPath,
    ]);

    $qris->update(['photo_qris' => $newPath]);

    Storage::disk('s3')->assertMissing($oldPath);
    Storage::disk('s3')->assertExists($newPath);
});

test('example', function () {
    $response = $this->get('/');

    $response->assertStatus(200);
});
