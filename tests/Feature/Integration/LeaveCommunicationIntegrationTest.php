<?php

use App\Actions\Announcement\CreateAnnouncement;
use App\Actions\Announcement\PublishAnnouncement;
use App\Actions\Leave\ReviewEmployeeLeave;
use App\Actions\Leave\ReviewStudentLeaveByAdmin;
use App\Actions\Leave\ReviewStudentLeaveByCoach;
use App\Exceptions\ApiException;
use App\Models\AgeClass;
use App\Models\CoachSquadAssignment;
use App\Models\Employee;
use App\Models\EmployeeLeaveRequest;
use App\Models\Notification;
use App\Models\Role;
use App\Models\Squad;
use App\Models\StudentLeaveRequest;
use App\Models\Tenant;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

beforeEach(function (): void {
    $this->seed();
    $this->tenant = Tenant::query()->where('slug', 'development')->firstOrFail();
    $this->admin = User::factory()->create(['tenant_id' => $this->tenant->id]);
    $this->admin->roles()->attach(Role::query()->where('tenant_id', $this->tenant->id)->where('code', 'admin')->value('id'));
});

test('student leave lifecycle is idempotent across manual reviews', function (): void {
    $coach = User::factory()->asCoach()->create(['tenant_id' => $this->tenant->id]);
    $student = User::factory()->asStudent()->create(['tenant_id' => $this->tenant->id]);
    $ageClass = AgeClass::factory()->create(['tenant_id' => $this->tenant->id]);
    $squad = Squad::factory()->create(['tenant_id' => $this->tenant->id, 'age_class_id' => $ageClass->id]);
    CoachSquadAssignment::factory()->create(['tenant_id' => $this->tenant->id, 'coach_profile_id' => $coach->coachProfile->id, 'squad_id' => $squad->id]);
    $squad->memberships()->create(['tenant_id' => $this->tenant->id, 'student_id' => $student->student->id, 'starts_at' => now()->toDateString(), 'status' => 'active', 'source' => 'manual']);

    $reject = StudentLeaveRequest::factory()->create(['tenant_id' => $this->tenant->id, 'student_id' => $student->student->id]);
    $coachRejected = app(ReviewStudentLeaveByCoach::class)($reject, $coach, false);
    expect($coachRejected->status)->toBe('rejected');
    expect(fn (): mixed => app(ReviewStudentLeaveByCoach::class)($reject->refresh(), $coach, false))->toThrow(ApiException::class);

    $adminApprove = StudentLeaveRequest::factory()->create(['tenant_id' => $this->tenant->id, 'student_id' => $student->student->id]);
    app(ReviewStudentLeaveByCoach::class)($adminApprove, $coach, true);
    $approved = app(ReviewStudentLeaveByAdmin::class)($adminApprove->refresh(), $this->admin, true);
    expect($approved->status)->toBe('approved')->and($approved->approval_source)->toBe('admin');
    expect(fn (): mixed => app(ReviewStudentLeaveByAdmin::class)($adminApprove->refresh(), $this->admin, true))->toThrow(ApiException::class);

});

test('admin can approve a submitted student leave directly with review notes', function (): void {
    $student = User::factory()->asStudent()->create(['tenant_id' => $this->tenant->id]);
    $leave = StudentLeaveRequest::factory()->create([
        'tenant_id' => $this->tenant->id,
        'student_id' => $student->student->id,
        'status' => 'submitted',
    ]);

    $reviewed = app(ReviewStudentLeaveByAdmin::class)($leave, $this->admin, true, 'Disetujui admin.');

    expect($reviewed->status)->toBe('approved')
        ->and($reviewed->approval_source)->toBe('admin')
        ->and($reviewed->admin_review_notes)->toBe('Disetujui admin.')
        ->and($reviewed->admin_reviewed_by)->toBe($this->admin->id);
});

test('student on a leave request cannot be changed', function (): void {
    $student = User::factory()->asStudent()->create(['tenant_id' => $this->tenant->id]);
    $anotherStudent = User::factory()->asStudent()->create(['tenant_id' => $this->tenant->id]);
    $leave = StudentLeaveRequest::factory()->create([
        'tenant_id' => $this->tenant->id,
        'student_id' => $student->student->id,
    ]);

    expect(fn (): bool => $leave->update(['student_id' => $anotherStudent->student->id]))
        ->toThrow(ValidationException::class);

    expect($leave->refresh()->student_id)->toBe($student->student->id);
});

test('employee leave remains a separate lifecycle from student leave', function (): void {
    $employeeUser = User::factory()->create(['tenant_id' => $this->tenant->id]);
    $employee = Employee::factory()->create(['tenant_id' => $this->tenant->id, 'user_id' => $employeeUser->id]);
    Role::factory()->create(['tenant_id' => $this->tenant->id, 'code' => 'operations_staff'])->users()->attach($employeeUser->id);
    $employeeToken = $employeeUser->createToken('phase-12-leave')->plainTextToken;

    $leave = $this->withToken($employeeToken)
        ->postJson('/api/v1/pwa/employee/leaves', ['start_date' => now()->addDay()->toDateString(), 'end_date' => now()->addDays(2)->toDateString(), 'reason' => 'Phase 12'])
        ->assertCreated()
        ->json('data');
    $record = EmployeeLeaveRequest::query()->findOrFail($leave['id']);
    expect(app(ReviewEmployeeLeave::class)($record, $this->admin, true)->status)->toBe('approved');

    expect(EmployeeLeaveRequest::query()->whereKey($leave['id'])->count())->toBe(1)
        ->and(EmployeeLeaveRequest::query()->whereKey($leave['id'])->value('employee_id'))->toBe($employee->id)
        ->and(StudentLeaveRequest::query()->where('tenant_id', $this->tenant->id)->count())->toBe(0);
});

test('announcement target resolution is tenant-scoped and publish retry does not duplicate notifications', function (): void {
    $student = User::factory()->asStudent()->create(['tenant_id' => $this->tenant->id]);
    $coach = User::factory()->asCoach()->create(['tenant_id' => $this->tenant->id]);
    $employeeUser = User::factory()->create(['tenant_id' => $this->tenant->id]);
    $employee = Employee::factory()->create(['tenant_id' => $this->tenant->id, 'user_id' => $employeeUser->id]);
    $customRole = Role::factory()->create(['tenant_id' => $this->tenant->id, 'code' => 'announcement_staff']);
    $customRole->users()->attach($employeeUser->id);
    $ageClass = AgeClass::factory()->create(['tenant_id' => $this->tenant->id]);
    $squad = Squad::factory()->create(['tenant_id' => $this->tenant->id, 'age_class_id' => $ageClass->id]);
    $squad->memberships()->create(['tenant_id' => $this->tenant->id, 'student_id' => $student->student->id, 'starts_at' => now()->toDateString(), 'status' => 'active', 'source' => 'manual']);
    $all = app(CreateAnnouncement::class)($this->admin, ['title_id' => 'Semua', 'content_id' => 'Isi', 'targets' => [['target_type' => 'all']]]);
    app(PublishAnnouncement::class)($all, $this->admin);
    $firstCount = Notification::query()->where('source_id', $all->id)->count();
    app(PublishAnnouncement::class)($all->refresh(), $this->admin);
    expect($firstCount)->toBe(User::query()->where('tenant_id', $this->tenant->id)->count())->and(Notification::query()->where('source_id', $all->id)->count())->toBe($firstCount);

    $studentRoleId = Role::query()->where('tenant_id', $this->tenant->id)->where('code', 'siswa')->value('id');
    $targets = [
        ['target_type' => 'role', 'target_id' => $studentRoleId, 'expected' => DB::table('user_roles')->where('role_id', $studentRoleId)->pluck('user_id')->all()],
        ['target_type' => 'age_class', 'target_id' => $ageClass->id, 'expected' => $student->id],
        ['target_type' => 'squad', 'target_id' => $squad->id, 'expected' => $student->id],
        ['target_type' => 'student', 'target_id' => $student->student->id, 'expected' => $student->id],
        ['target_type' => 'employee', 'target_id' => $employee->id, 'expected' => $employeeUser->id],
    ];

    foreach ($targets as $index => $target) {
        $announcement = app(CreateAnnouncement::class)($this->admin, [
            'title_id' => 'Target ' . $index,
            'content_id' => 'Isi',
            'targets' => [['target_type' => $target['target_type'], 'target_id' => $target['target_id']]],
        ]);
        app(PublishAnnouncement::class)($announcement, $this->admin);
        $actualRecipients = Notification::query()->where('source_id', $announcement->id)->pluck('user_id')->sort()->values()->all();
        $expectedRecipients = collect((array) $target['expected'])->sort()->values()->all();
        expect($actualRecipients)->toBe($expectedRecipients, 'target=' . $target['target_type']);
    }

    expect(fn (): mixed => app(CreateAnnouncement::class)($this->admin, ['title_id' => 'Invalid', 'content_id' => 'Isi', 'targets' => [['target_type' => 'student', 'target_id' => User::factory()->asStudent()->create(['tenant_id' => Tenant::factory()->create()->id])->student->id]]]))->toThrow(ApiException::class);
});

test('announcement supports multiple and all targets for teams students and officials', function (): void {
    $studentOne = User::factory()->asStudent()->create(['tenant_id' => $this->tenant->id]);
    $studentTwo = User::factory()->asStudent()->create(['tenant_id' => $this->tenant->id]);
    $employeeOne = User::factory()->create(['tenant_id' => $this->tenant->id]);
    $employeeTwo = User::factory()->create(['tenant_id' => $this->tenant->id]);
    $employeeProfileOne = Employee::factory()->create(['tenant_id' => $this->tenant->id, 'user_id' => $employeeOne->id]);
    $employeeProfileTwo = Employee::factory()->create(['tenant_id' => $this->tenant->id, 'user_id' => $employeeTwo->id]);
    $ageClass = AgeClass::factory()->create(['tenant_id' => $this->tenant->id]);
    $firstSquad = Squad::factory()->create(['tenant_id' => $this->tenant->id, 'age_class_id' => $ageClass->id]);
    $secondSquad = Squad::factory()->create(['tenant_id' => $this->tenant->id, 'age_class_id' => $ageClass->id]);

    $firstSquad->memberships()->create([
        'tenant_id' => $this->tenant->id,
        'student_id' => $studentOne->student->id,
        'starts_at' => now()->toDateString(),
        'status' => 'active',
        'source' => 'manual',
    ]);
    $secondSquad->memberships()->create([
        'tenant_id' => $this->tenant->id,
        'student_id' => $studentTwo->student->id,
        'starts_at' => now()->toDateString(),
        'status' => 'active',
        'source' => 'manual',
    ]);

    $announcement = app(CreateAnnouncement::class)($this->admin, [
        'title_id' => 'Target Multi',
        'content_id' => 'Isi',
        'targets' => [
            ['target_type' => 'squad', 'target_id' => [$firstSquad->id, $secondSquad->id]],
            ['target_type' => 'student', 'target_id' => ['__all__']],
            ['target_type' => 'employee', 'target_id' => [$employeeProfileOne->id, $employeeProfileTwo->id]],
        ],
    ]);

    expect($announcement->targets()->where('target_type', 'squad')->pluck('target_id')->sort()->values()->all())
        ->toBe(collect([$firstSquad->id, $secondSquad->id])->sort()->values()->all())
        ->and($announcement->targets()->where('target_type', 'student')->pluck('target_id')->all())
        ->toBe([null])
        ->and($announcement->targets()->where('target_type', 'employee')->pluck('target_id')->sort()->values()->all())
        ->toBe(collect([$employeeProfileOne->id, $employeeProfileTwo->id])->sort()->values()->all());

    app(PublishAnnouncement::class)($announcement, $this->admin);

    $expectedRecipients = User::query()
        ->where('tenant_id', $this->tenant->id)
        ->where(function ($query) use ($employeeOne, $employeeTwo): void {
            $query->whereHas('student')
                ->orWhereKey([$employeeOne->id, $employeeTwo->id]);
        })
        ->pluck('id')
        ->sort()
        ->values()
        ->all();

    expect(Notification::query()->where('source_id', $announcement->id)->pluck('user_id')->sort()->values()->all())
        ->toBe($expectedRecipients);
});

test('announcement image attachments use the private s3 webp pipeline', function (): void {
    Storage::fake('s3');

    $announcement = app(CreateAnnouncement::class)($this->admin, [
        'title_id' => 'Dengan Gambar',
        'content_id' => 'Isi',
        'attachment_path' => UploadedFile::fake()->image('announcement.png'),
    ]);

    expect($announcement->attachment_path)
        ->toStartWith('announcements/attachments/')
        ->toEndWith('.webp');

    Storage::disk('s3')->assertExists($announcement->attachment_path);
    expect(Storage::disk('s3')->mimeType($announcement->attachment_path))->toBe('image/webp');
});

test('announcement attachments reject documents', function (): void {
    Storage::fake('s3');

    expect(fn (): mixed => app(CreateAnnouncement::class)($this->admin, [
        'title_id' => 'Dengan Dokumen',
        'content_id' => 'Isi',
        'attachment_path' => UploadedFile::fake()->create('announcement.pdf', 10, 'application/pdf'),
    ]))->toThrow(ApiException::class);
});
