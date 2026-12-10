<?php

use App\Models\CalendarEvent;
use App\Models\Role;
use App\Models\Squad;
use App\Models\Tenant;
use App\Models\TrainingPeriod;
use App\Models\TrainingScheduleTemplate;
use App\Models\TrainingSession;
use App\Models\User;
use App\Services\CalendarEventService;
use App\Services\TrainingSessionGenerator;

beforeEach(function (): void {
    $this->seed();
    $this->tenant = Tenant::query()->where('slug', 'development')->firstOrFail();
    $this->admin = User::factory()->create(['tenant_id' => $this->tenant->id]);
    $this->admin->roles()->attach(
        Role::query()->where('tenant_id', $this->tenant->id)->where('code', 'admin')->value('id'),
    );
});

test('creating holiday calendar event cancels scheduled sessions in range', function (): void {
    $squad = Squad::factory()->create(['tenant_id' => $this->tenant->id]);
    $session = TrainingSession::factory()->create([
        'tenant_id' => $this->tenant->id,
        'squad_id' => $squad->id,
        'training_period_id' => null,
        'session_date' => '2026-09-15',
        'status' => TrainingSession::STATUS_SCHEDULED,
    ]);

    $event = app(CalendarEventService::class)->create($this->admin, [
        'title' => 'Libur SSB',
        'type' => CalendarEvent::TYPE_HOLIDAY,
        'start_date' => '2026-09-14',
        'end_date' => '2026-09-16',
        'affects_training' => true,
    ]);

    expect($event->affects_training)->toBeTrue()
        ->and($session->fresh()->status)->toBe(TrainingSession::STATUS_CANCELLED)
        ->and($session->fresh()->notes['id'])->toBe('Dilewati karena Libur SSB')
        ->and($session->fresh()->notes['en'])->toBeString()->not->toBeEmpty();
});

test('holiday calendar event cancels scheduled sessions even when training toggle is off', function (): void {
    $squad = Squad::factory()->create(['tenant_id' => $this->tenant->id]);
    $session = TrainingSession::factory()->create([
        'tenant_id' => $this->tenant->id,
        'squad_id' => $squad->id,
        'training_period_id' => null,
        'session_date' => '2026-09-15',
        'status' => TrainingSession::STATUS_SCHEDULED,
    ]);

    app(CalendarEventService::class)->create($this->admin, [
        'title' => 'Libur SSB',
        'type' => CalendarEvent::TYPE_HOLIDAY,
        'start_date' => '2026-09-15',
        'end_date' => '2026-09-15',
        'affects_training' => false,
    ]);

    expect($session->fresh()->status)->toBe(TrainingSession::STATUS_CANCELLED);
});

test('training-affecting activity cancels scheduled sessions in range', function (): void {
    $squad = Squad::factory()->create(['tenant_id' => $this->tenant->id]);
    $session = TrainingSession::factory()->create([
        'tenant_id' => $this->tenant->id,
        'squad_id' => $squad->id,
        'training_period_id' => null,
        'session_date' => '2026-09-16',
        'status' => TrainingSession::STATUS_SCHEDULED,
    ]);

    app(CalendarEventService::class)->create($this->admin, [
        'title' => 'Kegiatan SSB',
        'type' => CalendarEvent::TYPE_EVENT,
        'start_date' => '2026-09-16',
        'end_date' => '2026-09-16',
        'affects_training' => true,
    ]);

    expect($session->fresh()->status)->toBe(TrainingSession::STATUS_CANCELLED);
});

test('schedule generation excludes Sunday sessions', function (): void {
    $squad = Squad::factory()->create(['tenant_id' => $this->tenant->id]);
    $period = TrainingPeriod::factory()->create([
        'tenant_id' => $this->tenant->id,
        'start_date' => '2026-09-06',
        'end_date' => '2026-09-13',
    ]);
    $template = TrainingScheduleTemplate::factory()->create([
        'tenant_id' => $this->tenant->id,
        'training_period_id' => $period->id,
        'squad_id' => $squad->id,
        'day_of_week' => 7,
        'starts_on' => '2026-09-06',
        'ends_on' => '2026-09-13',
    ]);

    $created = app(TrainingSessionGenerator::class)->generateForTemplate($template);

    expect($created)->toBe(0)
        ->and($template->sessions()->count())->toBe(0);
});

test('schedule generation preserves a custom session on the same date', function (): void {
    $squad = Squad::factory()->create(['tenant_id' => $this->tenant->id]);
    $period = TrainingPeriod::factory()->create([
        'tenant_id' => $this->tenant->id,
        'start_date' => '2026-09-01',
        'end_date' => '2026-09-30',
    ]);
    $customSession = TrainingSession::factory()->create([
        'tenant_id' => $this->tenant->id,
        'training_period_id' => $period->id,
        'squad_id' => $squad->id,
        'session_date' => '2026-09-10',
        'start_time' => '18:18',
        'end_time' => '19:18',
        'training_focus' => 'Custom Kamis',
    ]);
    $template = TrainingScheduleTemplate::factory()->create([
        'tenant_id' => $this->tenant->id,
        'training_period_id' => $period->id,
        'squad_id' => $squad->id,
        'day_of_week' => 4,
        'starts_on' => '2026-09-01',
        'ends_on' => '2026-09-30',
        'start_time' => '18:19',
        'end_time' => '22:19',
    ]);

    $created = app(TrainingSessionGenerator::class)->generateForTemplate($template);

    expect($created)->toBe(3)
        ->and(TrainingSession::query()
            ->where('tenant_id', $this->tenant->id)
            ->where('squad_id', $squad->id)
            ->whereDate('session_date', '2026-09-10')
            ->count())->toBe(1)
        ->and($customSession->fresh()->schedule_template_id)->toBeNull();
});

test('creating non-blocking event leaves scheduled sessions untouched', function (): void {
    $squad = Squad::factory()->create(['tenant_id' => $this->tenant->id]);
    $session = TrainingSession::factory()->create([
        'tenant_id' => $this->tenant->id,
        'squad_id' => $squad->id,
        'training_period_id' => null,
        'session_date' => '2026-09-20',
        'status' => TrainingSession::STATUS_SCHEDULED,
    ]);

    app(CalendarEventService::class)->create($this->admin, [
        'title' => 'Open House',
        'type' => CalendarEvent::TYPE_EVENT,
        'start_date' => '2026-09-20',
        'end_date' => '2026-09-20',
        'affects_training' => false,
    ]);

    expect($session->fresh()->status)->toBe(TrainingSession::STATUS_SCHEDULED);
});
