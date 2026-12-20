<?php

use App\Actions\Student\RegisterStudent;
use App\Actions\Student\ReviewStudentRegistration;
use App\Exceptions\ApiException;
use App\Models\Permission;
use App\Models\Role;
use App\Models\Tenant;
use App\Models\User;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;

beforeEach(function (): void {
    $this->seed();
    $this->tenant = Tenant::query()->where('slug', 'development')->firstOrFail();
    $this->admin = User::factory()->create(['tenant_id' => $this->tenant->id]);
    $this->admin->roles()->attach(Role::query()->where('tenant_id', $this->tenant->id)->where('code', 'admin')->value('id'));
});

test('admin student registration reaches an authenticatable accepted student exactly once', function (): void {
    $student = app(RegisterStudent::class)($this->tenant, [
        'name' => 'Phase 12 Student',
        'birth_date' => '2015-05-01',
        'gender' => 'female',
        'address' => 'Phase 12 Address',
        'nik' => '3174010101010001',
        'nisn' => '1234567890',
    ]);

    expect(Schema::hasColumn('students', 'player_number'))->toBeFalse();

    expect($student->user_id)->toBeNull()
        ->and($student->registration_status)->toBe('submitted')
        ->and($student->player_status)->toBe('pending');

    app(ReviewStudentRegistration::class)($student, $this->admin, 'accept');
    $student->refresh();
    $user = User::query()->findOrFail($student->user_id);
    $user->update(['password' => Hash::make('student-password')]);
    expect($student->player_status)->toBe('pending');
    $student->update(['player_status' => 'active']);

    $usersAfterAccept = User::query()->where('id', $user->id)->count();
    app(ReviewStudentRegistration::class)($student->refresh(), $this->admin, 'accept');

    expect(User::query()->whereKey($user->id)->count())->toBe($usersAfterAccept)
        ->and($student->refresh()->user_id)->toBe($user->id)
        ->and($user->refresh()->roles()->where('code', 'siswa')->count())->toBe(1);

    $login = $this->postJson('/api/v1/auth/login', [
        'login' => $student->nisn,
        'password' => 'student-password',
    ])->assertOk();
    expect($login->json('data.user.username'))->toMatch('/^phase_student\d{5}$/');
    $studentToken = $login->json('data.token');

    $this->postJson('/api/v1/auth/login', [
        'login' => $user->username,
        'password' => 'student-password',
    ])->assertOk();

    $this->app['auth']->forgetGuards();
    $this->withToken($studentToken)
        ->getJson('/api/v1/pwa/student/me')
        ->assertOk()
        ->assertJsonPath('data.id', $student->id)
        ->assertJsonPath('data.nik', '3174010101010001')
        ->assertJsonPath('data.nisn', '1234567890')
        ->assertJsonMissingPath('data.player_number');

    $this->app['auth']->forgetGuards();
    $this->actingAs($user, 'web')
        ->get('/app/dashboard')
        ->assertForbidden();
});

test('rejected student never receives an account and foreign tenant admin cannot accept it', function (): void {
    $student = app(RegisterStudent::class)($this->tenant, [
        'name' => 'Rejected Phase 12 Student',
        'birth_date' => '2015-06-01',
        'gender' => 'male',
        'address' => 'Phase 12 Address',
    ]);

    $otherTenant = Tenant::factory()->create();
    $otherAdmin = User::factory()->create(['tenant_id' => $otherTenant->id]);
    $otherRole = Role::factory()->create(['tenant_id' => $otherTenant->id, 'code' => 'admin', 'name' => 'Administrator', 'is_system' => true]);
    $otherRole->permissions()->attach(Permission::query()->where('code', 'student.registration.accept')->value('id'));
    $otherRole->users()->attach($otherAdmin->id);
    expect(fn (): mixed => app(ReviewStudentRegistration::class)($student, $otherAdmin, 'accept'))->toThrow(ApiException::class);
    expect($student->user_id)->toBeNull()->and($student->registration_status)->toBe('submitted');

    app(ReviewStudentRegistration::class)($student, $this->admin, 'reject');

    expect($student->refresh()->user_id)->toBeNull()
        ->and($student->registration_status)->toBe('rejected')
        ->and(User::query()->where('tenant_id', $this->tenant->id)->where('email', 'like', 'student.%@student.local')->exists())->toBeFalse();
});
