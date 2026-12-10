<?php

use Illuminate\Support\Facades\Schedule;

test('schedule list contains all four application schedules', function (): void {
    $this->artisan('schedule:list')
        ->expectsOutputToContain('training-sessions:generate')
        ->expectsOutputToContain('sanctum:prune-expired-preserving-employees')
        ->expectsOutputToContain('squads:promote-automatically')
        ->expectsOutputToContain('AutoCompleteOpenedTrainingSessions')
        ->assertExitCode(0);
});

test('pending BTN payment reconciliation is not scheduled automatically', function (): void {
    $btnReconciliationEvents = collect(Schedule::events())
        ->filter(fn (object $event): bool => str_contains($event->command, 'btn:payments:reconcile-pending'));

    expect($btnReconciliationEvents)->toBeEmpty();
});

test('automatic promotion runs at half past midnight on January first in each supported tenant timezone', function (): void {
    $promotionEvents = collect(Schedule::events())
        ->filter(fn (object $event): bool => str_contains($event->command, 'squads:promote-automatically'))
        ->values();

    expect($promotionEvents)->toHaveCount(3)
        ->and($promotionEvents->pluck('timezone')->all())->toBe(['Asia/Jakarta', 'Asia/Makassar', 'Asia/Jayapura'])
        ->and($promotionEvents->every(fn (object $event): bool => $event->expression === '30 0 1 1 *'))->toBeTrue();
});
