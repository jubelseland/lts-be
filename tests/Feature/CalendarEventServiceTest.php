<?php

use App\Models\CalendarEvent;
use App\Models\Role;
use App\Models\Squad;
use App\Models\Tenant;
use App\Models\TrainingSession;
use App\Models\User;
use App\Services\CalendarEventService;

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
        ->and($session->fresh()->status)->toBe(TrainingSession::STATUS_CANCELLED);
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
