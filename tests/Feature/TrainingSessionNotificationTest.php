<?php

use App\Jobs\AutoCompleteOpenedTrainingSessions;
use App\Livewire\SsbDatabaseNotifications;
use App\Models\CoachSquadAssignment;
use App\Models\Employee;
use App\Models\Notification;
use App\Models\Permission;
use App\Models\Role;
use App\Models\Squad;
use App\Models\StudentLeaveRequest;
use App\Models\Tenant;
use App\Models\TenantSetting;
use App\Models\TrainingSession;
use App\Models\User;
use App\Services\LeaveSubmissionService;
use App\Services\NotificationService;
use App\Services\TrainingSessionService;
use Filament\Facades\Filament;
use Illuminate\Support\Carbon;
use Livewire\Livewire;

beforeEach(function (): void {
    $this->seed();
    $this->tenant = Tenant::query()->where('slug', 'development')->firstOrFail();
    $this->admin = User::factory()->create(['tenant_id' => $this->tenant->id]);
    $this->admin->roles()->attach(Role::query()->where('tenant_id', $this->tenant->id)->where('code', 'admin')->value('id'));
});

afterEach(function (): void {
    Carbon::setTestNow();
});

test('training session lifecycle notifies admin, assigned coach, and rostered student', function (): void {
    $coach = User::factory()->asCoach()->create(['tenant_id' => $this->tenant->id]);
    $student = User::factory()->asStudent()->create(['tenant_id' => $this->tenant->id]);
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
    $session = TrainingSession::factory()->create([
        'tenant_id' => $this->tenant->id,
        'training_period_id' => null,
        'squad_id' => $squad->id,
        'coach_profile_id' => $coach->coachProfile->id,
    ]);

    $service = app(TrainingSessionService::class);
    $service->openAttendance($this->admin, $session);
    $service->closeAttendance($this->admin, $session->refresh());
    $service->complete($this->admin, $session->refresh());

    $notifications = Notification::query()
        ->where('tenant_id', $this->tenant->id)
        ->where('source_id', $session->id)
        ->get();

    expect($notifications->pluck('user_id')->unique())
        ->toContain($this->admin->id, $coach->id, $student->id)
        ->and($notifications->pluck('user_id')->unique())->toHaveCount(4)
        ->and($notifications)->toHaveCount(12)
        ->and($notifications->pluck('data')->pluck('action')->filter()->unique()->sort()->values()->all())
        ->toBe(['attendance_closed', 'attendance_opened', 'completed'])
        ->and($notifications->first()->title_id)->toBeString()
        ->and($notifications->first()->message_id)->toBeString()
        ->and($notifications->first()->message_id)->toContain($squad->name, $coach->employee->full_name)
        ->and($notifications->first()->data)->toMatchArray([
            'team_name' => $squad->name,
            'coach_name' => $coach->employee->full_name,
        ]);

    Filament::setCurrentPanel(Filament::getPanel('ssb'));
    Livewire::actingAs($this->admin)
        ->test(SsbDatabaseNotifications::class)
        ->assertSee('Sesi latihan selesai')
        ->assertSee('Sesi latihan pada');
});

test('leave submission notifies official reviewers with the relevant permission', function (): void {
    $student = User::factory()->asStudent()->create(['tenant_id' => $this->tenant->id]);
    $official = User::factory()->create(['tenant_id' => $this->tenant->id]);
    Employee::factory()->create(['tenant_id' => $this->tenant->id, 'user_id' => $official->id]);
    $role = Role::factory()->create(['tenant_id' => $this->tenant->id, 'code' => 'student_leave_reviewer']);
    $role->permissions()->attach(Permission::query()->whereIn('code', [
        'student_leave.review',
        'student_leave.admin_approve',
        'student_leave.admin_reject',
    ])->pluck('id'));
    $role->users()->attach($official->id);

    $leave = app(LeaveSubmissionService::class)->submitStudent($student, $student->student, [
        'start_date' => now()->addDay()->toDateString(),
        'end_date' => now()->addDays(2)->toDateString(),
        'reason' => 'Izin keluarga',
    ]);

    expect(Notification::query()->where('source_id', $leave->id)->pluck('user_id')->all())
        ->toContain($this->admin->id, $official->id)
        ->and(Notification::query()->where('source_id', $leave->id)->firstOrFail()->data)->toMatchArray([
            'reason' => 'Izin keluarga',
        ])
        ->and($leave)->toBeInstanceOf(StudentLeaveRequest::class);

    Filament::setCurrentPanel(Filament::getPanel('ssb'));
    Livewire::actingAs($this->admin)
        ->test(SsbDatabaseNotifications::class)
        ->assertSee('Catatan: Izin keluarga');
});

test('automatic session completion notifies the admin dashboard', function (): void {
    TenantSetting::factory()->create(['tenant_id' => $this->tenant->id, 'timezone' => 'Asia/Jakarta']);
    Carbon::setTestNow(Carbon::parse('2026-09-14 18:00:00', 'Asia/Jakarta'));
    $session = TrainingSession::factory()->create([
        'tenant_id' => $this->tenant->id,
        'training_period_id' => null,
        'session_date' => '2026-09-14',
        'attendance_opened_at' => Carbon::parse('2026-09-14 17:00:00', 'Asia/Jakarta')->utc(),
    ]);

    (new AutoCompleteOpenedTrainingSessions)->handle(app(NotificationService::class));

    expect(Notification::query()
        ->where('user_id', $this->admin->id)
        ->where('source_id', $session->id)
        ->whereJsonContains('data->action', 'completed')
        ->exists())->toBeTrue();
});
