<?php

use App\Models\Squad;
use App\Models\Tenant;
use App\Models\TrainingScheduleTemplate;
use App\Models\TrainingSession;
use Illuminate\Support\Carbon;

afterEach(function (): void {
    Carbon::setTestNow();
});

test('scheduled generation creates template sessions for active tenants and can safely rerun', function (): void {
    Carbon::setTestNow('2026-09-07 12:00:00');

    $activeTenant = Tenant::factory()->create(['status' => 'active']);
    $inactiveTenant = Tenant::factory()->create(['status' => 'inactive']);

    foreach ([$activeTenant, $inactiveTenant] as $tenant) {
        $squad = Squad::factory()->create(['tenant_id' => $tenant->id]);

        TrainingScheduleTemplate::factory()->create([
            'tenant_id' => $tenant->id,
            'training_period_id' => null,
            'squad_id' => $squad->id,
            'day_of_week' => 1,
            'starts_on' => '2026-09-07',
            'ends_on' => '2026-09-07',
            'is_active' => true,
        ]);
    }

    $this->artisan('training-sessions:generate')
        ->assertExitCode(0);

    expect(TrainingSession::query()->where('tenant_id', $activeTenant->id)->count())->toBe(1)
        ->and(TrainingSession::query()->where('tenant_id', $inactiveTenant->id)->count())->toBe(0);

    $this->artisan('training-sessions:generate')
        ->assertExitCode(0);

    expect(TrainingSession::query()->where('tenant_id', $activeTenant->id)->count())->toBe(1);
});
