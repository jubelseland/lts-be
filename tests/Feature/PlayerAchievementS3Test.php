<?php

use App\Models\PlayerAchievement;
use Illuminate\Support\Facades\Storage;

test('replacing a player achievement certificate deletes the old s3 file', function (): void {
    Storage::fake('s3');
    $oldPath = 'students/certificates/old.webp';
    $newPath = 'students/certificates/new.webp';
    Storage::disk('s3')->put($oldPath, 'old certificate');
    Storage::disk('s3')->put($newPath, 'new certificate');
    $achievement = PlayerAchievement::factory()->create(['certificate_path' => $oldPath]);

    $achievement->update(['certificate_path' => $newPath]);

    Storage::disk('s3')->assertMissing($oldPath);
    Storage::disk('s3')->assertExists($newPath);
});

test('deleting a player achievement deletes its certificate from s3', function (): void {
    Storage::fake('s3');
    $path = 'students/certificates/certificate.webp';
    Storage::disk('s3')->put($path, 'certificate');
    $achievement = PlayerAchievement::factory()->create(['certificate_path' => $path]);

    $achievement->delete();

    Storage::disk('s3')->assertMissing($path);
});
