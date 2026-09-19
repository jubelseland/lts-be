<?php

use App\Models\CoachProfile;
use App\Models\CoachSquadAssignment;
use App\Models\Employee;
use App\Models\Squad;
use Illuminate\Support\Facades\Storage;

test('replacing employee and coach photos deletes the old s3 files', function (): void {
    Storage::fake('s3');
    $oldEmployeePath = 'employees/photos/old-employee.webp';
    $oldCoachPath = 'coaches/photos/old-coach.webp';
    Storage::disk('s3')->put($oldEmployeePath, 'old employee');
    Storage::disk('s3')->put($oldCoachPath, 'old coach');
    $employee = Employee::factory()->create(['photo_path' => $oldEmployeePath]);
    $coach = CoachProfile::factory()->create([
        'tenant_id' => $employee->tenant_id,
        'photo_path' => $oldCoachPath,
    ]);

    $employee->update(['photo_path' => 'employees/photos/new-employee.webp']);
    $coach->update(['photo_path' => 'coaches/photos/new-coach.webp']);

    Storage::disk('s3')->assertMissing($oldEmployeePath);
    Storage::disk('s3')->assertMissing($oldCoachPath);
});

test('deleting employee or coach deletes its photo from s3', function (): void {
    Storage::fake('s3');
    $employeePath = 'employees/photos/employee.webp';
    $coachPath = 'coaches/photos/coach.webp';
    Storage::disk('s3')->put($employeePath, 'employee');
    Storage::disk('s3')->put($coachPath, 'coach');
    $employee = Employee::factory()->create(['photo_path' => $employeePath]);
    $coach = CoachProfile::factory()->create(['photo_path' => $coachPath]);

    $employee->delete();
    $coach->delete();

    Storage::disk('s3')->assertMissing($employeePath);
    Storage::disk('s3')->assertMissing($coachPath);
});

test('employee with a coach profile but no history can be deleted', function (): void {
    $employee = Employee::factory()->create();
    $coachProfile = CoachProfile::factory()->create([
        'employee_id' => $employee->getKey(),
        'tenant_id' => $employee->tenant_id,
    ]);

    expect($employee->hasRelatedRecords())->toBeFalse();

    $employee->delete();

    $this->assertModelMissing($employee);
    $this->assertModelMissing($coachProfile);
});

test('employee with coach history reports that it should be deactivated', function (): void {
    $employee = Employee::factory()->create();
    $coachProfile = CoachProfile::factory()->create([
        'employee_id' => $employee->getKey(),
        'tenant_id' => $employee->tenant_id,
    ]);
    CoachSquadAssignment::factory()->create([
        'tenant_id' => $employee->tenant_id,
        'coach_profile_id' => $coachProfile->getKey(),
        'squad_id' => Squad::factory()->create(['tenant_id' => $employee->tenant_id])->getKey(),
    ]);

    expect($employee->hasRelatedRecords())->toBeTrue()
        ->and($employee->relatedRecordSummary())->toContain('penugasan tim pelatih (1)')
        ->and($employee->deletionRestrictionMessage())->toContain('penugasan tim pelatih (1)')
        ->and(fn (): ?bool => $employee->delete())
        ->toThrow(LogicException::class);
});

test('example', function () {
    $response = $this->get('/');

    $response->assertStatus(200);
});
