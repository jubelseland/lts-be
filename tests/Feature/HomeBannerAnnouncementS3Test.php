<?php

use App\Models\Announcement;
use App\Models\HomeBanner;
use Illuminate\Support\Facades\Storage;

test('replacing and deleting a home banner deletes its s3 image', function (): void {
    Storage::fake('s3');
    $oldPath = 'home-banners/old.webp';
    $newPath = 'home-banners/new.webp';
    Storage::disk('s3')->put($oldPath, 'old banner');
    Storage::disk('s3')->put($newPath, 'new banner');
    $banner = HomeBanner::factory()->create(['image_path' => $oldPath]);

    $banner->update(['image_path' => $newPath]);

    Storage::disk('s3')->assertMissing($oldPath);
    Storage::disk('s3')->assertExists($newPath);

    $banner->delete();

    Storage::disk('s3')->assertMissing($newPath);
});

test('replacing and deleting an announcement attachment deletes its s3 file', function (): void {
    Storage::fake('s3');
    $oldPath = 'announcements/attachments/old.webp';
    $newPath = 'announcements/attachments/new.webp';
    Storage::disk('s3')->put($oldPath, 'old attachment');
    Storage::disk('s3')->put($newPath, 'new attachment');
    $announcement = Announcement::factory()->create(['attachment_path' => $oldPath]);

    $announcement->update(['attachment_path' => $newPath]);

    Storage::disk('s3')->assertMissing($oldPath);
    Storage::disk('s3')->assertExists($newPath);

    $announcement->delete();

    Storage::disk('s3')->assertMissing($newPath);
});
