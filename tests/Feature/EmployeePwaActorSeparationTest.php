<?php

use App\Models\Tenant;
use App\Models\User;

beforeEach(function (): void {
    $this->seed();
});

test('coach-only actor cannot access employee pwa session filters', function (): void {
    $tenant = Tenant::query()->where('slug', 'development')->firstOrFail();
    $coach = User::factory()->asCoach()->create(['tenant_id' => $tenant->id]);

    $this->withToken($coach->createToken('employee-actor-separation')->plainTextToken)
        ->getJson('/api/v1/pwa/employee/sessions/filters')
        ->assertStatus(422)
        ->assertJsonPath('error_code', 'INVALID_ACTOR_CONTEXT');
});
