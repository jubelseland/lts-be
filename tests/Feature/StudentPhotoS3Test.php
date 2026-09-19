<?php

use App\Models\Student;
use Illuminate\Support\Facades\Storage;

test('replacing or clearing a student photo deletes the old s3 file', function (): void {
    Storage::fake('s3');
    $oldPath = 'students/photos/old.webp';
    $newPath = 'students/photos/new.webp';
    Storage::disk('s3')->put($oldPath, 'old photo');
    Storage::disk('s3')->put($newPath, 'new photo');
    $student = Student::factory()->create(['photo_path' => $oldPath]);

    $student->update(['photo_path' => $newPath]);

    Storage::disk('s3')->assertMissing($oldPath);
    Storage::disk('s3')->assertExists($newPath);

    $student->update(['photo_path' => null]);

    Storage::disk('s3')->assertMissing($newPath);
});

test('deleting a student deletes the photo from s3', function (): void {
    Storage::fake('s3');
    $path = 'students/photos/student.webp';
    Storage::disk('s3')->put($path, 'student photo');
    $student = Student::factory()->create(['photo_path' => $path]);

    $student->delete();

    Storage::disk('s3')->assertMissing($path);
});
