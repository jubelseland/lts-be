<?php

use App\Models\PlayerReport;
use App\Models\Role;
use App\Models\Student;
use App\Models\Tenant;
use App\Models\TrainingPeriod;
use App\Models\User;
use App\Services\PlayerReportService;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

beforeEach(function (): void {
    $this->seed();
    $this->tenant = Tenant::query()->where('slug', 'development')->firstOrFail();
    $this->admin = User::factory()->create(['tenant_id' => $this->tenant->id]);
    $this->admin->roles()->attach(
        Role::query()->where('tenant_id', $this->tenant->id)->where('code', 'admin')->value('id'),
    );
});

test('replacing or clearing a player report deletes the old s3 file', function (): void {
    Storage::fake('s3');
    $oldPath = 'students/reports/old.pdf';
    $newPath = 'students/reports/new.pdf';
    Storage::disk('s3')->put($oldPath, 'old report');
    Storage::disk('s3')->put($newPath, 'new report');
    $report = PlayerReport::factory()->create(['tenant_id' => $this->tenant->id, 'file_path' => $oldPath]);
    $service = app(PlayerReportService::class);

    $service->update($this->admin, $report, ['file_path' => $newPath]);
    Storage::disk('s3')->assertMissing($oldPath);
    Storage::disk('s3')->assertExists($newPath);

});

test('replacing and deleting an image player report removes s3 objects', function (): void {
    Storage::fake('s3');
    $oldPath = 'students/reports/old.webp';
    $newPath = 'students/reports/new.webp';
    Storage::disk('s3')->put($oldPath, 'old image');
    Storage::disk('s3')->put($newPath, 'new image');
    $report = PlayerReport::factory()->create(['tenant_id' => $this->tenant->id, 'file_path' => $oldPath]);

    app(PlayerReportService::class)->update($this->admin, $report, ['file_path' => $newPath]);
    Storage::disk('s3')->assertMissing($oldPath);

    $report->delete();
    Storage::disk('s3')->assertMissing($newPath);
});

test('deleting a player report deletes its s3 file', function (): void {
    Storage::fake('s3');
    $path = 'students/reports/report.pdf';
    Storage::disk('s3')->put($path, 'report');
    $report = PlayerReport::factory()->create(['tenant_id' => $this->tenant->id, 'file_path' => $path]);

    $report->delete();

    Storage::disk('s3')->assertMissing($path);
});

test('player report images use the webp pipeline and store final metadata', function (): void {
    Storage::fake('s3');
    $student = Student::factory()->create(['tenant_id' => $this->tenant->id]);
    $period = TrainingPeriod::factory()->create(['tenant_id' => $this->tenant->id]);

    $report = app(PlayerReportService::class)->create($this->admin, [
        'student_id' => $student->id,
        'training_period_id' => $period->id,
        'file' => UploadedFile::fake()->image('report.jpg'),
    ]);

    expect($report->file_path)->toStartWith('students/reports/')->toEndWith('.webp')
        ->and($report->original_name)->toBe('report.jpg')
        ->and($report->mime_type)->toBe('image/webp')
        ->and($report->file_size)->toBeGreaterThan(0);

    Storage::disk('s3')->assertExists($report->file_path);
    expect(Storage::disk('s3')->mimeType($report->file_path))->toBe('image/webp');
});

test('player report replacement reads metadata from the s3 object', function (): void {
    Storage::fake('s3');
    $oldPath = 'students/reports/old.webp';
    Storage::disk('s3')->put($oldPath, UploadedFile::fake()->image('old.jpg')->get());
    $report = PlayerReport::factory()->create([
        'tenant_id' => $this->tenant->id,
        'file_path' => $oldPath,
        'mime_type' => null,
        'file_size' => null,
    ]);

    $updated = app(PlayerReportService::class)->update($this->admin, $report, [
        'file_path' => $oldPath,
    ]);

    expect($updated->mime_type)->toBe('image/jpeg')
        ->and($updated->file_size)->toBeGreaterThan(0);
});

test('example', function () {
    $response = $this->get('/');

    $response->assertStatus(200);
});
