<?php

use App\Actions\Finance\SettleFinancePayment;
use App\Actions\Leave\ReviewEmployeeLeave;
use App\Actions\Student\RegisterStudent;
use App\Actions\Student\ReviewStudentRegistration;
use App\Models\AgeClass;
use App\Models\AttendanceSetting;
use App\Models\CoachSquadAssignment;
use App\Models\Employee;
use App\Models\EmployeeLeaveRequest;
use App\Models\FinanceBill;
use App\Models\MarketplaceCategory;
use App\Models\MarketplaceProduct;
use App\Models\PaymentMethod;
use App\Models\Permission;
use App\Models\Role;
use App\Models\Squad;
use App\Models\StudentLeaveRequest;
use App\Models\Tenant;
use App\Models\TenantLocation;
use App\Models\TrainingSession;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;

beforeEach(function (): void {
    $this->seed();
    $this->tenant = Tenant::query()->where('slug', 'development')->firstOrFail();
});

test('marketplace order is stock-safe and only its buyer can cancel', function (): void {
    $student = User::factory()->asStudent()->create(['tenant_id' => $this->tenant->id]);
    $category = MarketplaceCategory::factory()->create(['tenant_id' => $this->tenant->id]);
    $product = MarketplaceProduct::factory()->create(['tenant_id' => $this->tenant->id, 'marketplace_category_id' => $category->id, 'stock_quantity' => 2]);
    $token = $student->createToken('phase-9b-workflow')->plainTextToken;

    $order = $this->withToken($token)->postJson('/api/v1/pwa/marketplace/orders', ['items' => [['product_id' => $product->id, 'quantity' => 2]]])->assertCreated()->json('data');
    expect($product->refresh()->stock_quantity)->toBe(0);

    $this->withToken($token)->postJson('/api/v1/pwa/marketplace/orders/' . $order['id'] . '/cancel')->assertOk();
    expect($product->refresh()->stock_quantity)->toBe(2);
});

test('student leave remains pending manual employee review after coach approval', function (): void {
    $coach = User::factory()->asCoach()->create(['tenant_id' => $this->tenant->id]);
    $student = User::factory()->asStudent()->create(['tenant_id' => $this->tenant->id]);
    $squad = Squad::factory()->create(['tenant_id' => $this->tenant->id]);
    CoachSquadAssignment::factory()->create(['tenant_id' => $this->tenant->id, 'coach_profile_id' => $coach->coachProfile->id, 'squad_id' => $squad->id]);
    $squad->memberships()->create(['tenant_id' => $this->tenant->id, 'student_id' => $student->student->id, 'starts_at' => now()->toDateString(), 'status' => 'active', 'source' => 'manual']);
    $leave = StudentLeaveRequest::factory()->create(['tenant_id' => $this->tenant->id, 'student_id' => $student->student->id]);
    $coachToken = $coach->createToken('phase-9b-workflow')->plainTextToken;

    $this->withToken($coachToken)
        ->postJson('/api/v1/pwa/coach/student-leaves/' . $leave->id . '/approve')
        ->assertOk()
        ->assertJsonPath('data.status', 'coach_approved')
        ->assertJsonPath('data.auto_approve_at', null);

    expect($leave->refresh()->status)->toBe('coach_approved')
        ->and($leave->auto_approve_at)->toBeNull();
});

test('leave APIs return S3 URLs and image attachments are stored as webp', function (): void {
    Storage::fake('s3');

    $student = User::factory()->asStudent()->create(['tenant_id' => $this->tenant->id]);
    $student->student->update(['name' => 'Siswa Izin', 'birth_date' => '2012-01-15']);
    $coach = User::factory()->asCoach()->create(['tenant_id' => $this->tenant->id]);
    $squad = Squad::factory()->create(['tenant_id' => $this->tenant->id]);
    CoachSquadAssignment::factory()->create([
        'tenant_id' => $this->tenant->id,
        'coach_profile_id' => $coach->coachProfile->id,
        'squad_id' => $squad->id,
    ]);
    $squad->memberships()->create([
        'tenant_id' => $this->tenant->id,
        'student_id' => $student->student->id,
        'starts_at' => now()->toDateString(),
        'status' => 'active',
        'source' => 'manual',
    ]);
    $studentToken = $student->createToken('student-leave-attachment')->plainTextToken;
    $studentResponse = $this->withToken($studentToken)->post('/api/v1/pwa/student/leaves', [
        'start_date' => '2036-01-10',
        'end_date' => '2036-01-11',
        'reason' => 'Lampiran foto',
        'attachment' => UploadedFile::fake()->image('sick-note.png'),
    ])->assertCreated();

    $studentAttachmentUrl = $studentResponse->json('data.attachment_path');
    $studentLeave = StudentLeaveRequest::query()->findOrFail($studentResponse->json('data.id'));

    expect($studentAttachmentUrl)
        ->toBeString()
        ->toStartWith('http')
        ->not->toBe($studentLeave->attachment_path);
    expect($studentLeave->attachment_path)->toEndWith('.webp');
    Storage::disk('s3')->assertExists($studentLeave->attachment_path);
    expect(Storage::disk('s3')->mimeType($studentLeave->attachment_path))->toBe('image/webp');

    $this->withToken($studentToken)
        ->getJson('/api/v1/pwa/student/leaves')
        ->assertOk()
        ->assertJsonPath('data.0.attachment_path', fn (mixed $url): bool => is_string($url) && str_starts_with($url, 'http'));

    $this->withToken($studentToken)
        ->getJson('/api/v1/pwa/student/leaves/' . $studentLeave->id)
        ->assertOk()
        ->assertJsonPath('data.attachment_path', fn (mixed $url): bool => is_string($url) && str_starts_with($url, 'http'));

    $this->actingAs($coach, 'sanctum')->withHeaders(['X-Active-Actor' => 'coach'])
        ->getJson('/api/v1/pwa/coach/student-leaves')
        ->assertOk()
        ->assertJsonPath('data.0.student.name', 'Siswa Izin')
        ->assertJsonPath('data.0.student.age', Carbon::now()->year - 2012)
        ->assertJsonPath('data.0.attachment_path', fn (mixed $url): bool => is_string($url) && str_starts_with($url, 'http'));

    $this->actingAs($coach, 'sanctum')->withHeaders(['X-Active-Actor' => 'coach'])
        ->getJson('/api/v1/pwa/coach/student-leaves/' . $studentLeave->id)
        ->assertOk()
        ->assertJsonPath('data.student.name', 'Siswa Izin')
        ->assertJsonPath('data.student.age', Carbon::now()->year - 2012)
        ->assertJsonPath('data.attachment_path', fn (mixed $url): bool => is_string($url) && str_starts_with($url, 'http'));

    $this->actingAs($coach, 'sanctum')->withHeaders(['X-Active-Actor' => 'coach'])
        ->postJson('/api/v1/pwa/coach/student-leaves/' . $studentLeave->id . '/approve')
        ->assertOk()
        ->assertJsonPath('data.attachment_path', fn (mixed $url): bool => is_string($url) && str_starts_with($url, 'http'));

    $employeeUser = User::factory()->create(['tenant_id' => $this->tenant->id]);
    $employee = Employee::factory()->create(['tenant_id' => $this->tenant->id, 'user_id' => $employeeUser->id]);
    $role = Role::factory()->create(['tenant_id' => $this->tenant->id, 'code' => 'leave_attachment_operator']);
    $role->permissions()->attach(Permission::query()->whereIn('code', [
        'student_leave.view',
        'student_leave.admin_approve',
        'student_leave.admin_reject',
    ])->pluck('id'));
    $role->users()->attach($employeeUser->id);
    $employeeResponse = $this->actingAs($employeeUser, 'sanctum')->withHeaders(['X-Active-Actor' => 'employee'])->post('/api/v1/pwa/employee/leaves', [
        'start_date' => '2036-02-10',
        'end_date' => '2036-02-11',
        'reason' => 'Lampiran employee',
        'attachment' => UploadedFile::fake()->image('employee-note.png'),
    ])->assertCreated();
    $employeeLeave = EmployeeLeaveRequest::query()->findOrFail($employeeResponse->json('data.id'));

    expect($employeeResponse->json('data.attachment_path'))
        ->toBeString()
        ->toStartWith('http')
        ->not->toBe($employeeLeave->attachment_path);
    expect($employeeLeave->attachment_path)->toEndWith('.webp');
    Storage::disk('s3')->assertExists($employeeLeave->attachment_path);
    expect(Storage::disk('s3')->mimeType($employeeLeave->attachment_path))->toBe('image/webp');

    $this->actingAs($employeeUser, 'sanctum')->withHeaders(['X-Active-Actor' => 'employee'])
        ->getJson('/api/v1/pwa/employee/leaves')
        ->assertOk()
        ->assertJsonPath('data.0.attachment_path', fn (mixed $url): bool => is_string($url) && str_starts_with($url, 'http'));

    $this->actingAs($employeeUser, 'sanctum')->withHeaders(['X-Active-Actor' => 'employee'])
        ->getJson('/api/v1/pwa/employee/leaves/' . $employeeLeave->id)
        ->assertOk()
        ->assertJsonPath('data.attachment_path', fn (mixed $url): bool => is_string($url) && str_starts_with($url, 'http'));

    $this->actingAs($employeeUser, 'sanctum')->withHeaders(['X-Active-Actor' => 'employee'])
        ->getJson('/api/v1/pwa/employee/student-leaves')
        ->assertOk()
        ->assertJsonPath('data.0.student.name', 'Siswa Izin')
        ->assertJsonPath('data.0.student.age', Carbon::now()->year - 2012)
        ->assertJsonPath('data.0.attachment_path', fn (mixed $url): bool => is_string($url) && str_starts_with($url, 'http'));

    $this->actingAs($employeeUser, 'sanctum')->withHeaders(['X-Active-Actor' => 'employee'])
        ->postJson('/api/v1/pwa/employee/student-leaves/' . $studentLeave->id . '/approve')
        ->assertOk()
        ->assertJsonPath('data.attachment_path', fn (mixed $url): bool => is_string($url) && str_starts_with($url, 'http'));
});

test('custom employee uses weekday attendance and cannot use student actor routes', function (): void {
    AttendanceSetting::factory()->create(['tenant_id' => $this->tenant->id, 'require_selfie' => false]);
    $employeeUser = User::factory()->create(['tenant_id' => $this->tenant->id]);
    $employee = Employee::factory()->create(['tenant_id' => $this->tenant->id, 'user_id' => $employeeUser->id]);
    $customRole = Role::factory()->create(['tenant_id' => $this->tenant->id, 'code' => 'operations_staff', 'is_system' => false]);
    $customRole->users()->attach($employeeUser->id);
    $token = $employeeUser->createToken('phase-9b-workflow')->plainTextToken;

    $this->withToken($token)->postJson('/api/v1/pwa/employee/attendance/check-in', ['latitude' => -6.2, 'longitude' => 106.8])->assertOk();
    expect($employee->attendanceEntries()->count())->toBe(1);
    $this->withToken($token)->getJson('/api/v1/pwa/student/me')->assertStatus(403);
});

test('official cannot check in on Sunday', function (): void {
    Carbon::setTestNow(Carbon::parse('2026-09-06 08:00:00', 'Asia/Makassar'));
    AttendanceSetting::factory()->create(['tenant_id' => $this->tenant->id, 'require_selfie' => false]);
    $employeeUser = User::factory()->create(['tenant_id' => $this->tenant->id]);
    Employee::factory()->create(['tenant_id' => $this->tenant->id, 'user_id' => $employeeUser->id]);
    $customRole = Role::factory()->create(['tenant_id' => $this->tenant->id, 'code' => 'sunday_attendance_staff', 'is_system' => false]);
    $customRole->users()->attach($employeeUser->id);

    $this->withToken($employeeUser->createToken('sunday-attendance')->plainTextToken)
        ->postJson('/api/v1/pwa/employee/attendance/check-in', ['latitude' => -6.2, 'longitude' => 106.8])
        ->assertStatus(422)
        ->assertJsonPath('error_code', 'ATTENDANCE_WEEKDAY_ONLY');

    Carbon::setTestNow();
});

test('employee attendance enforces selfie, radius, and one check-in/check-out per day', function (): void {
    Carbon::setTestNow(Carbon::parse('2026-09-09 08:00:00', 'Asia/Makassar'));
    AttendanceSetting::factory()->create([
        'tenant_id' => $this->tenant->id,
        'latitude' => -6.2,
        'longitude' => 106.8,
        'radius_meters' => 100,
        'require_selfie' => true,
    ]);
    $employeeUser = User::factory()->create(['tenant_id' => $this->tenant->id]);
    $employee = Employee::factory()->create(['tenant_id' => $this->tenant->id, 'user_id' => $employeeUser->id]);
    $customRole = Role::factory()->create(['tenant_id' => $this->tenant->id, 'code' => 'attendance_staff', 'is_system' => false]);
    $customRole->users()->attach($employeeUser->id);
    $token = $employeeUser->createToken('attendance-security')->plainTextToken;

    $this->withToken($token)
        ->postJson('/api/v1/pwa/employee/attendance/check-in', ['latitude' => -6.2, 'longitude' => 106.8])
        ->assertStatus(422)
        ->assertJsonPath('error_code', 'SELFIE_REQUIRED');

    $this->withToken($token)
        ->post('/api/v1/pwa/employee/attendance/check-in', [
            'latitude' => -6.3,
            'longitude' => 106.8,
            'selfie' => UploadedFile::fake()->image('selfie.jpg'),
        ])
        ->assertStatus(422)
        ->assertJsonPath('error_code', 'ATTENDANCE_OUTSIDE_RADIUS');

    $this->withToken($token)
        ->post('/api/v1/pwa/employee/attendance/check-in', [
            'latitude' => -6.2,
            'longitude' => 106.8,
            'selfie' => UploadedFile::fake()->image('selfie.jpg'),
        ])
        ->assertOk()
        ->assertJsonPath('data.check_in_radius_snapshot', 100);

    $this->withToken($token)
        ->postJson('/api/v1/pwa/employee/attendance/check-in', ['latitude' => -6.2, 'longitude' => 106.8])
        ->assertStatus(409)
        ->assertJsonPath('error_code', 'ALREADY_CHECKED_IN');

    $this->withToken($token)
        ->post('/api/v1/pwa/employee/attendance/check-out', [
            'latitude' => -6.2,
            'longitude' => 106.8,
            'selfie' => UploadedFile::fake()->image('selfie.jpg'),
        ])
        ->assertOk();

    $this->withToken($token)
        ->postJson('/api/v1/pwa/employee/attendance/check-out', ['latitude' => -6.2, 'longitude' => 106.8])
        ->assertStatus(409)
        ->assertJsonPath('error_code', 'ALREADY_CHECKED_OUT');

    Carbon::setTestNow();
    expect($employee->attendanceEntries()->count())->toBe(1);
});

test('coach attendance enforces selfie, radius, and one check-in/check-out per session', function (): void {
    AttendanceSetting::factory()->create([
        'tenant_id' => $this->tenant->id,
        'latitude' => -6.2,
        'longitude' => 106.8,
        'radius_meters' => 100,
        'require_selfie' => true,
    ]);
    $coach = User::factory()->asCoach()->create(['tenant_id' => $this->tenant->id]);
    $squad = Squad::factory()->create(['tenant_id' => $this->tenant->id]);
    CoachSquadAssignment::factory()->create([
        'tenant_id' => $this->tenant->id,
        'coach_profile_id' => $coach->coachProfile->id,
        'squad_id' => $squad->id,
    ]);
    $session = TrainingSession::factory()->create([
        'tenant_id' => $this->tenant->id,
        'training_period_id' => null,
        'squad_id' => $squad->id,
        'coach_profile_id' => $coach->coachProfile->id,
    ]);
    $token = $coach->createToken('attendance-security')->plainTextToken;

    $this->withToken($token)
        ->postJson('/api/v1/pwa/coach/sessions/' . $session->id . '/check-in', ['latitude' => -6.2, 'longitude' => 106.8])
        ->assertStatus(422)
        ->assertJsonPath('error_code', 'SELFIE_REQUIRED');

    $this->withToken($token)
        ->post('/api/v1/pwa/coach/sessions/' . $session->id . '/check-in', [
            'latitude' => -6.3,
            'longitude' => 106.8,
            'selfie' => UploadedFile::fake()->image('selfie.jpg'),
        ])
        ->assertStatus(422)
        ->assertJsonPath('error_code', 'ATTENDANCE_OUTSIDE_RADIUS');

    $this->withToken($token)
        ->post('/api/v1/pwa/coach/sessions/' . $session->id . '/check-in', [
            'latitude' => -6.2,
            'longitude' => 106.8,
            'selfie' => UploadedFile::fake()->image('selfie.jpg'),
        ])
        ->assertOk();

    $this->withToken($token)
        ->postJson('/api/v1/pwa/coach/sessions/' . $session->id . '/check-in', ['latitude' => -6.2, 'longitude' => 106.8])
        ->assertStatus(409)
        ->assertJsonPath('error_code', 'ALREADY_CHECKED_IN');

    $this->withToken($token)
        ->post('/api/v1/pwa/coach/sessions/' . $session->id . '/check-out', [
            'latitude' => -6.2,
            'longitude' => 106.8,
            'selfie' => UploadedFile::fake()->image('selfie.jpg'),
        ])
        ->assertOk();

    $this->withToken($token)
        ->postJson('/api/v1/pwa/coach/sessions/' . $session->id . '/check-out', ['latitude' => -6.2, 'longitude' => 106.8])
        ->assertStatus(409)
        ->assertJsonPath('error_code', 'ALREADY_CHECKED_OUT');
});

test('coach attendance remains available for a Sunday session', function (): void {
    Carbon::setTestNow(Carbon::parse('2026-09-06 08:00:00', 'Asia/Makassar'));
    AttendanceSetting::factory()->create([
        'tenant_id' => $this->tenant->id,
        'require_selfie' => false,
    ]);
    $coach = User::factory()->asCoach()->create(['tenant_id' => $this->tenant->id]);
    $squad = Squad::factory()->create(['tenant_id' => $this->tenant->id]);
    CoachSquadAssignment::factory()->create([
        'tenant_id' => $this->tenant->id,
        'coach_profile_id' => $coach->coachProfile->id,
        'squad_id' => $squad->id,
    ]);
    $session = TrainingSession::factory()->create([
        'tenant_id' => $this->tenant->id,
        'squad_id' => $squad->id,
        'coach_profile_id' => $coach->coachProfile->id,
        'session_date' => '2026-09-06',
    ]);

    $this->withToken($coach->createToken('sunday-coach-attendance')->plainTextToken)
        ->postJson('/api/v1/pwa/coach/sessions/' . $session->id . '/check-in', ['latitude' => -6.2, 'longitude' => 106.8])
        ->assertOk();

    Carbon::setTestNow();
});

test('employee attendance accepts either of the two configured locations without an active toggle', function (): void {
    AttendanceSetting::factory()->create([
        'tenant_id' => $this->tenant->id,
        'latitude' => -6.2,
        'longitude' => 106.8,
        'radius_meters' => 100,
        'require_selfie' => false,
        'is_active' => false,
    ]);
    TenantLocation::factory()->create([
        'tenant_id' => $this->tenant->id,
        'name' => 'Lapangan Utama',
        'slot' => 1,
        'maps_latitude' => -6.2,
        'maps_longitude' => 106.8,
    ]);
    TenantLocation::factory()->create([
        'tenant_id' => $this->tenant->id,
        'name' => 'Lapangan Cabang',
        'slot' => 2,
        'maps_latitude' => -6.21,
        'maps_longitude' => 106.81,
    ]);
    $employeeUser = User::factory()->create(['tenant_id' => $this->tenant->id]);
    $employee = Employee::factory()->create(['tenant_id' => $this->tenant->id, 'user_id' => $employeeUser->id]);
    $customRole = Role::factory()->create(['tenant_id' => $this->tenant->id, 'code' => 'operations_staff', 'is_system' => false]);
    $customRole->users()->attach($employeeUser->id);
    $token = $employeeUser->createToken('two-location-attendance')->plainTextToken;

    $this->withToken($token)
        ->postJson('/api/v1/pwa/employee/attendance/check-in', ['latitude' => -6.21, 'longitude' => 106.81])
        ->assertOk();

    expect($employee->attendanceEntries()->count())->toBe(1);
});

test('employee attendance accepts the main SSB location, which is location 1', function (): void {
    AttendanceSetting::factory()->create([
        'tenant_id' => $this->tenant->id,
        'latitude' => -6.2,
        'longitude' => 106.8,
        'radius_meters' => 100,
        'require_selfie' => false,
        'is_active' => false,
    ]);
    TenantLocation::factory()->create([
        'tenant_id' => $this->tenant->id,
        'name' => 'Lapangan Utama',
        'slot' => 1,
        'maps_latitude' => -6.2,
        'maps_longitude' => 106.8,
    ]);
    TenantLocation::factory()->create([
        'tenant_id' => $this->tenant->id,
        'name' => 'Lapangan Cabang',
        'slot' => 2,
        'maps_latitude' => -6.5,
        'maps_longitude' => 107.2,
    ]);
    $employeeUser = User::factory()->create(['tenant_id' => $this->tenant->id]);
    $employee = Employee::factory()->create(['tenant_id' => $this->tenant->id, 'user_id' => $employeeUser->id]);
    $customRole = Role::factory()->create(['tenant_id' => $this->tenant->id, 'code' => 'operations_staff', 'is_system' => false]);
    $customRole->users()->attach($employeeUser->id);
    $token = $employeeUser->createToken('main-location-attendance')->plainTextToken;

    $this->withToken($token)
        ->postJson('/api/v1/pwa/employee/attendance/check-in', ['latitude' => -6.2, 'longitude' => 106.8])
        ->assertOk();

    expect($employee->attendanceEntries()->count())->toBe(1);
});

test('employee session filters use age class and squad together', function (): void {
    $employeeUser = User::factory()->create(['tenant_id' => $this->tenant->id]);
    Employee::factory()->create(['tenant_id' => $this->tenant->id, 'user_id' => $employeeUser->id]);
    $role = Role::factory()->create(['tenant_id' => $this->tenant->id, 'code' => 'schedule_viewer', 'is_system' => false]);
    $role->permissions()->attach(Permission::query()->where('code', 'session.view')->value('id'));
    $role->users()->attach($employeeUser->id);
    $ageClass = AgeClass::factory()->create(['tenant_id' => $this->tenant->id, 'code' => 'U14_EMPLOYEE_FILTER', 'age' => 14]);
    $otherAgeClass = AgeClass::factory()->create(['tenant_id' => $this->tenant->id, 'code' => 'U15_EMPLOYEE_FILTER', 'age' => 15]);
    $squad = Squad::factory()->create(['tenant_id' => $this->tenant->id, 'age_class_id' => $ageClass->id]);
    $otherSquad = Squad::factory()->create(['tenant_id' => $this->tenant->id, 'age_class_id' => $otherAgeClass->id]);
    $session = TrainingSession::factory()->create(['tenant_id' => $this->tenant->id, 'squad_id' => $squad->id, 'training_period_id' => null]);
    TrainingSession::factory()->create(['tenant_id' => $this->tenant->id, 'squad_id' => $otherSquad->id, 'training_period_id' => null]);
    $token = $employeeUser->createToken('employee-sessions')->plainTextToken;

    $response = $this->withToken($token)->getJson('/api/v1/pwa/employee/sessions?age_class_id=' . $ageClass->id . '&squad_id=' . $squad->id);

    $response->assertOk();
    expect(collect($response->json('data'))->pluck('id')->all())->toBe([(string) $session->id]);
});

test('admin can review an employee leave request', function (): void {
    $admin = User::factory()->create(['tenant_id' => $this->tenant->id]);
    $admin->roles()->sync([Role::query()->where('tenant_id', $this->tenant->id)->where('code', 'admin')->value('id')]);
    $employeeUser = User::factory()->create(['tenant_id' => $this->tenant->id]);
    Employee::factory()->create(['tenant_id' => $this->tenant->id, 'user_id' => $employeeUser->id]);
    $customRole = Role::factory()->create(['tenant_id' => $this->tenant->id, 'code' => 'finance_staff', 'is_system' => false]);
    $customRole->users()->attach($employeeUser->id);
    $employeeToken = $employeeUser->createToken('phase-9b-workflow')->plainTextToken;
    $leave = $this->withToken($employeeToken)->postJson('/api/v1/pwa/employee/leaves', ['start_date' => now()->addDay()->toDateString(), 'end_date' => now()->addDays(2)->toDateString(), 'reason' => 'Cuti'])->assertCreated()->json('data');
    $record = EmployeeLeaveRequest::query()->findOrFail($leave['id']);
    expect(app(ReviewEmployeeLeave::class)($record, $admin, true)->status)->toBe('approved');
});

test('employee with student leave review permissions can approve and reject student leaves', function (): void {
    $employeeUser = User::factory()->create(['tenant_id' => $this->tenant->id]);
    Employee::factory()->create(['tenant_id' => $this->tenant->id, 'user_id' => $employeeUser->id]);
    $role = Role::factory()->create(['tenant_id' => $this->tenant->id, 'code' => 'student_leave_operator', 'is_system' => false]);
    $role->permissions()->attach(Permission::query()->whereIn('code', [
        'student_leave.view',
        'student_leave.admin_approve',
        'student_leave.admin_reject',
    ])->pluck('id'));
    $role->users()->attach($employeeUser->id);

    $student = User::factory()->asStudent()->create(['tenant_id' => $this->tenant->id]);
    $approve = StudentLeaveRequest::factory()->coachApproved()->create([
        'tenant_id' => $this->tenant->id,
        'student_id' => $student->student->id,
    ]);
    $reject = StudentLeaveRequest::factory()->coachApproved()->create([
        'tenant_id' => $this->tenant->id,
        'student_id' => $student->student->id,
    ]);
    $token = $employeeUser->createToken('student-leave-review')->plainTextToken;

    $this->withToken($token)
        ->getJson('/api/v1/pwa/employee/student-leaves')
        ->assertOk()
        ->assertJsonFragment(['id' => $approve->id]);

    $this->withToken($token)
        ->postJson('/api/v1/pwa/employee/student-leaves/' . $approve->id . '/approve')
        ->assertOk()
        ->assertJsonPath('data.status', 'approved');

    $this->withToken($token)
        ->postJson('/api/v1/pwa/employee/student-leaves/' . $reject->id . '/reject')
        ->assertOk()
        ->assertJsonPath('data.status', 'rejected');
});

test('admin acceptance provisions the canonical student account and role', function (): void {
    $admin = User::factory()->create(['tenant_id' => $this->tenant->id]);
    $admin->roles()->sync([Role::query()->where('tenant_id', $this->tenant->id)->where('code', 'admin')->value('id')]);
    $record = app(RegisterStudent::class)($this->tenant, ['name' => 'Pending Student', 'birth_date' => '2015-01-01', 'gender' => 'female', 'address' => 'Address']);
    $record = app(ReviewStudentRegistration::class)($record, $admin, 'accept');
    expect($record->registration_status)->toBe('accepted')->and($record->user_id)->not->toBeNull();
    expect(User::query()->findOrFail($record->user_id)->hasRole('siswa'))->toBeTrue();
});

test('student finance payment attempt is owned and admin settlement creates payment', function (): void {
    config(['finance.offline_payments_enabled' => true]);

    $admin = User::factory()->create(['tenant_id' => $this->tenant->id]);
    $admin->roles()->sync([Role::query()->where('tenant_id', $this->tenant->id)->where('code', 'admin')->value('id')]);
    $student = User::factory()->asStudent()->create(['tenant_id' => $this->tenant->id]);
    $bill = FinanceBill::factory()->create(['tenant_id' => $this->tenant->id, 'student_id' => $student->student->id, 'amount_due' => 500000, 'original_amount' => 500000]);
    $studentToken = $student->createToken('phase-9b-workflow')->plainTextToken;

    $paymentMethodId = (string) PaymentMethod::query()->where('tenant_id', $this->tenant->id)->where('code', 'transfer')->value('id');
    $attempt = $this->withToken($studentToken)->postJson('/api/v1/pwa/student/bills/' . $bill->id . '/payment-attempts', ['amount' => 300000, 'payment_method_id' => $paymentMethodId])->assertCreated()->json('data');
    app(SettleFinancePayment::class)($admin, $attempt['id']);
    expect($bill->refresh()->status)->toBe('partially_paid')->and($bill->payments()->sum('amount_paid'))->toBe(300000);
});

test('platform authentication is provided by the Filament web panel', function (): void {
    $this->get('/platform')->assertRedirect('/app/login');
    $this->get('/app/login')->assertOk();
});
