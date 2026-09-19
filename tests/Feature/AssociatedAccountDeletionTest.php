<?php

use App\Models\CoachProfile;
use App\Models\Employee;
use App\Models\Notification;
use App\Models\Squad;
use App\Models\Student;
use App\Models\StudentSquadMembership;
use App\Models\User;

test('deleting a student also deletes its associated user account', function (): void {
    $user = User::factory()->create();
    $student = Student::factory()->create([
        'tenant_id' => $user->tenant_id,
        'user_id' => $user->getKey(),
    ]);
    $notification = Notification::factory()->create([
        'tenant_id' => $user->tenant_id,
        'user_id' => $user->getKey(),
    ]);

    $student->delete();

    $this->assertModelMissing($student);
    $this->assertModelMissing($user);
    $this->assertModelMissing($notification);
});

test('deleting an employee also deletes its associated user account', function (): void {
    $user = User::factory()->create();
    $employee = Employee::factory()->create([
        'tenant_id' => $user->tenant_id,
        'user_id' => $user->getKey(),
    ]);
    $coachProfile = CoachProfile::factory()->create([
        'tenant_id' => $employee->tenant_id,
        'employee_id' => $employee->getKey(),
    ]);
    $notification = Notification::factory()->create([
        'tenant_id' => $user->tenant_id,
        'user_id' => $user->getKey(),
    ]);

    $employee->delete();

    $this->assertModelMissing($employee);
    $this->assertModelMissing($coachProfile);
    $this->assertModelMissing($user);
    $this->assertModelMissing($notification);
});

test('student with squad history cannot be deleted', function (): void {
    $student = Student::factory()->create();
    $squad = Squad::factory()->create(['tenant_id' => $student->tenant_id]);
    StudentSquadMembership::factory()->create([
        'tenant_id' => $student->tenant_id,
        'student_id' => $student->getKey(),
        'squad_id' => $squad->getKey(),
    ]);

    expect($student->hasRelatedRecords())->toBeTrue()
        ->and($student->relatedRecordSummary())->toBe('keanggotaan tim (1)')
        ->and($student->deletionRestrictionMessage())->toContain('keanggotaan tim (1)')
        ->and(fn (): ?bool => $student->delete())
        ->toThrow(LogicException::class);

    $this->assertModelExists($student);
});
