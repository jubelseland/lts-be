<?php

use App\Models\AgeClass;
use App\Models\CoachProfile;
use App\Models\Employee;
use App\Models\Role;
use App\Models\Squad;
use App\Models\Tenant;
use App\Models\TrainingPeriod;
use App\Models\TrainingScheduleTemplate;
use App\Models\User;
use App\Services\TrainingSessionGenerator;
use Illuminate\Support\Carbon;

beforeEach(function (): void {
    $this->seed();
    $this->tenant = Tenant::query()->where('slug', 'development')->firstOrFail();
});

test('multi actor users must select an active actor for actor-scoped endpoints', function (): void {
    $user = User::factory()->asStudent()->create(['tenant_id' => $this->tenant->id]);
    $employee = Employee::factory()->create(['tenant_id' => $this->tenant->id, 'user_id' => $user->id]);
    CoachProfile::factory()->create(['tenant_id' => $this->tenant->id, 'employee_id' => $employee->id]);
    $user->roles()->attach(Role::query()->where('tenant_id', $this->tenant->id)->where('code', 'pelatih')->value('id'));
    $token = $user->createToken('phase-11')->plainTextToken;

    $this->withToken($token)
        ->getJson('/api/v1/pwa/student/me')
        ->assertStatus(422)
        ->assertJsonPath('error_code', 'ACTIVE_ACTOR_REQUIRED');

    $this->withToken($token)
        ->getJson('/api/v1/pwa/student/me?active_actor=student')
        ->assertOk();

    $this->withToken($token)
        ->getJson('/api/v1/pwa/employee/me?active_actor=coach')
        ->assertOk();
});

test('platform authentication is available through the Filament web panel', function (): void {
    $this->get('/platform')->assertRedirect('/app/login');
    $this->get('/app/login')->assertOk();
});

test('schedule generation covers the complete template and training period range', function (): void {
    $start = Carbon::parse('2026-09-01');
    $end = Carbon::parse('2026-10-31');
    $period = TrainingPeriod::factory()->create([
        'tenant_id' => $this->tenant->id,
        'start_date' => $start->toDateString(),
        'end_date' => $end->toDateString(),
    ]);
    $ageClass = AgeClass::factory()->create(['tenant_id' => $this->tenant->id]);
    $squad = Squad::factory()->create(['tenant_id' => $this->tenant->id, 'age_class_id' => $ageClass->id]);
    $template = TrainingScheduleTemplate::factory()->create([
        'tenant_id' => $this->tenant->id,
        'training_period_id' => $period->id,
        'squad_id' => $squad->id,
        'day_of_week' => $start->dayOfWeekIso,
        'starts_on' => $start->toDateString(),
        'ends_on' => $end->toDateString(),
    ]);

    $created = app(TrainingSessionGenerator::class)->generateForTemplate($template);

    expect($created)->toBe(9)
        ->and($template->sessions()->count())->toBe(9)
        ->and(Carbon::parse($template->sessions()->max('session_date'))->toDateString())->toBe('2026-10-27');
});
